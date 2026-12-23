<?php

declare(strict_types=1);

namespace Tardis\Bread;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Tardis\Events\BreadRecordCreated;
use Tardis\Events\BreadRecordUpdated;
use Tardis\Formfields\Formfield;
use Tardis\Formfields\FormfieldManager;
use Tardis\Support\PanelUser;
use Throwable;

/**
 * Turns a submitted form into a stored record. The create and edit pages used
 * to carry two copies of this; both now go through here.
 */
class BreadSaver
{
    /** Readable UTF-8 JSON for text columns Tardis encodes itself. */
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    public function __construct(protected FormfieldManager $formfields) {}

    /**
     * @param  array<int, array<string, mixed>>  $fieldDefinitions  the fields shown on the form
     * @param  array<string, mixed>  $form
     *
     * @throws MissingColumnsException
     */
    public function create(string $slug, string $modelClass, array $fieldDefinitions, array $form): Model
    {
        $schema = $this->schemaColumns($modelClass);
        [$data, $relations] = $this->prepare($modelClass, $fieldDefinitions, $form, 'create', null, $schema);
        $data = $this->withOwner($slug, $data, creating: true);
        $data = $this->dropNullDefaults($fieldDefinitions, $data, $schema);

        // The parent row is inserted before the relations are written, so a
        // relation that dies mid-loop would otherwise leave a committed record
        // with half its relations. Only the database writes are wrapped:
        // uploads were already moved to disk while the values were transformed.
        $created = DB::transaction(function () use ($modelClass, $data, $relations) {
            $model = new $modelClass;
            $this->prepareJsonCasts($model, $data);
            $model->fill($data);
            $model->save();

            foreach ($relations as [$field, $value]) {
                $field->stored($value, $model);
            }

            return $model;
        });

        BreadRecordCreated::dispatch($slug, $created, $data);

        return $created;
    }

    /**
     * @param  array<int, array<string, mixed>>  $fieldDefinitions
     * @param  array<string, mixed>  $form
     * @return array<string, mixed> the attributes that changed
     *
     * @throws MissingColumnsException
     */
    public function update(string $slug, Model $record, array $fieldDefinitions, array $form): array
    {
        $schema = $this->schemaColumns($record::class);
        [$data, $relations] = $this->prepare($record::class, $fieldDefinitions, $form, 'update', $record, $schema);
        $data = $this->withOwner($slug, $data, creating: false);

        DB::transaction(function () use ($record, $data, $relations) {
            $this->prepareJsonCasts($record, $data);
            $record->update($data);

            foreach ($relations as [$field, $value]) {
                $field->updated($value, $record);
            }
        });

        $changes = $record->getChanges();

        if ($changes !== []) {
            BreadRecordUpdated::dispatch($slug, $record, array_intersect_key($record->getPrevious(), $changes), $changes);
        }

        return $changes;
    }

    /**
     * The owner column of a BREAD with one: a new record belongs to whoever
     * creates it unless someone allowed to manage every record set it; a user
     * limited to their own records can neither give a record away nor take one.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function withOwner(string $slug, array $data, bool $creating): array
    {
        $definition = app(BreadManager::class)->find($slug);
        $column = $definition?->ownerColumn;

        if ($definition === null || $column === null) {
            return $data;
        }

        $restricted = $definition->restrictedOwner();

        // A user without an id cannot own a record, so they cannot write one.
        if ($restricted === BreadDefinition::OWNER_UNAVAILABLE) {
            abort(403);
        }

        if ($restricted !== null) {
            if ($creating) {
                $data[$column] = $restricted;
            } else {
                unset($data[$column]);
            }

            return $data;
        }

        $user = PanelUser::current();

        if ($creating && blank($data[$column] ?? null) && $user instanceof Model) {
            $data[$column] = $user->getKey();
        }

        return $data;
    }

    /**
     * @param  array<int, array<string, mixed>>  $fieldDefinitions
     * @param  array<string, mixed>  $form
     * @param  array<int, array<string, mixed>>|null  $schema
     * @return array{0: array<string, mixed>, 1: array<int, array{0: Formfield, 1: mixed}>}
     */
    protected function prepare(string $modelClass, array $fieldDefinitions, array $form, string $context = 'create', ?Model $existing = null, ?array $schema = null): array
    {
        $fields = $this->formfields->fields($fieldDefinitions);
        $model = $existing ?? new $modelClass;
        $casts = method_exists($model, 'getCasts') ? $model->getCasts() : [];
        $schema ??= $this->schemaColumns($modelClass);
        [$data, $relations] = $this->transformValues($fields, $form, $context, $existing, $casts, $model);

        // A field left blank must not be written as NULL when the table refuses
        // nulls: the statement would die on SQLSTATE 23000 and the user would
        // not be told which field was at fault.
        $columns = array_column($schema, null, 'name');
        $missing = array_values(array_filter(
            $this->requiredColumns($fields, $context, $schema),
            fn (string $column) => $this->isMissingValue($column, $data, $context, $columns),
        ));

        if ($missing !== []) {
            throw new MissingColumnsException($missing);
        }

        return [$data, $relations];
    }

    /**
     * @param  array<int, Formfield>  $fields
     * @param  array<string, mixed>  $form
     * @param  array<string, mixed>  $casts
     * @param  Model  $model  the record, or an empty instance on create
     * @return array{0: array<string, mixed>, 1: array<int, array{0: Formfield, 1: mixed}>}
     */
    protected function transformValues(array $fields, array $form, string $context, ?Model $existing, array $casts, Model $model): array
    {
        $data = [];
        $relations = [];

        foreach ($fields as $field) {
            $value = $form[$field->name] ?? $field->default;

            if ($field->skipWhenBlank() && blank($value)) {
                continue;
            }

            if ($field->isRelation()) {
                $relations[] = [$field, $value];

                continue;
            }

            $field->modelCast = $casts[$field->name] ?? null;

            // The write lifecycle: create runs store(), update runs update()
            // with the value being replaced, so a type can react to a change
            // (re-hash a rotated password, re-encode a replaced file path).
            $value = $context === 'update' && $existing !== null
                ? $field->update($value, $existing->getAttribute($field->name))
                : $field->store($value);

            // A text column with no JSON cast would otherwise hand an array to
            // the query binding; encode it here with readable UTF-8. A mutator
            // owns the column's encoding and must receive the array unchanged.
            if (is_array($value)
                && ! $model->hasCast($field->name)
                && ! $model->hasSetMutator($field->name)
                && ! $model->hasAttributeSetMutator($field->name)
            ) {
                $value = json_encode($value, self::JSON_FLAGS) ?: null;
            }

            $data[$field->name] = $value;
        }

        return [$data, $relations];
    }

    /**
     * Use Eloquent's json:unicode cast for plain array/json columns so the
     * stored JSON keeps Turkish characters searchable while Laravel's own
     * decoded comparison keeps untouched saves clean. json:unicode is left
     * alone; other casts are untouched.
     *
     * @param  array<string, mixed>  $data
     */
    protected function prepareJsonCasts(Model $model, array $data): void
    {
        foreach ($data as $column => $value) {
            if (is_array($value) && $model->hasCast($column, ['array', 'json'])) {
                $model->mergeCasts([$column => 'json:unicode']);
            }
        }
    }

    /**
     * Columns the table declares NOT NULL and the form covers.
     *
     * @param  array<int, Formfield>  $fields
     * @param  array<int, array<string, mixed>>  $schema
     * @return array<int, string>
     */
    protected function requiredColumns(array $fields, string $context, array $schema): array
    {
        $inDefinition = array_map(fn (Formfield $field) => $field->name, $fields);
        $required = [];

        foreach ($schema as $column) {
            $name = (string) ($column['name'] ?? '');

            if ($name === '' || ! in_array($name, $inDefinition, true) || ($column['nullable'] ?? true)) {
                continue;
            }

            // On create a NOT NULL column with a DB default is satisfied by
            // omitting the value (dropNullDefaults); on update it is checked.
            if ($context !== 'update' && $this->hasDefault($column)) {
                continue;
            }

            $required[] = $name;
        }

        return $required;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, array<string, mixed>>  $columns
     */
    protected function isMissingValue(string $column, array $data, string $context, array $columns): bool
    {
        $definition = $columns[$column] ?? [];
        $hasDefault = $this->hasDefault($definition);

        if (! array_key_exists($column, $data)) {
            return ! ($hasDefault && $context === 'update');
        }

        $value = $data[$column];

        if ($hasDefault && $context === 'update') {
            return $value === null || ($value === '' && ! $this->isTextColumn($definition));
        }

        return $value === null || $value === '';
    }

    /**
     * On create, omit a blank value for a NOT NULL column that has a database
     * default so the DB default applies. A text column may keep ''.
     *
     * @param  array<int, array<string, mixed>>  $fieldDefinitions
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $schema
     * @return array<string, mixed>
     */
    protected function dropNullDefaults(array $fieldDefinitions, array $data, array $schema): array
    {
        $columns = array_column($schema, null, 'name');

        foreach (array_column($fieldDefinitions, 'name') as $name) {
            $name = (string) $name;
            $column = $columns[$name] ?? null;

            if ($column === null || ! array_key_exists($name, $data)) {
                continue;
            }

            if (($column['nullable'] ?? true) || ! $this->hasDefault($column)) {
                continue;
            }

            $value = $data[$name];

            if ($value === null || ($value === '' && ! $this->isTextColumn($column))) {
                unset($data[$name]);
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $column
     */
    protected function hasDefault(array $column): bool
    {
        return array_key_exists('default', $column) && $column['default'] !== null;
    }

    /**
     * @param  array<string, mixed>  $column
     */
    protected function isTextColumn(array $column): bool
    {
        $type = strtolower((string) ($column['type_name'] ?? $column['type'] ?? ''));
        $type = (string) preg_replace('/\(.*$/', '', $type);

        return str_contains($type, 'char')
            || str_contains($type, 'text')
            || str_contains($type, 'clob')
            || in_array($type, ['enum', 'set', 'citext', 'string'], true);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function schemaColumns(string $modelClass): array
    {
        try {
            $model = new $modelClass;

            return $model->getConnection()->getSchemaBuilder()->getColumns($model->getTable());
        } catch (Throwable) {
            return [];
        }
    }
}
