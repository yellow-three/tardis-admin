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
    public function __construct(protected FormfieldManager $formfields) {}

    /**
     * @param  array<int, array<string, mixed>>  $fieldDefinitions  the fields shown on the form
     * @param  array<string, mixed>  $form
     *
     * @throws MissingColumnsException
     */
    public function create(string $slug, string $modelClass, array $fieldDefinitions, array $form): Model
    {
        [$data, $relations] = $this->prepare($modelClass, $fieldDefinitions, $form, 'create');
        $data = $this->withOwner($slug, $data, creating: true);
        $data = $this->dropNullDefaults($modelClass, $fieldDefinitions, $data);

        // The parent row is inserted before the relations are written, so a
        // relation that dies mid-loop would otherwise leave a committed record
        // with half its relations. Only the database writes are wrapped:
        // uploads were already moved to disk while the values were transformed.
        $created = DB::transaction(function () use ($modelClass, $data, $relations) {
            $model = $modelClass::create($data);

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
        [$data, $relations] = $this->prepare($record::class, $fieldDefinitions, $form, 'update', $record);
        $data = $this->withOwner($slug, $data, creating: false);

        DB::transaction(function () use ($record, $data, $relations) {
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
     * @return array{0: array<string, mixed>, 1: array<int, array{0: Formfield, 1: mixed}>}
     */
    protected function prepare(string $modelClass, array $fieldDefinitions, array $form, string $context = 'create', ?Model $existing = null): array
    {
        $fields = $this->formfields->fields($fieldDefinitions);
        $model = $existing ?? new $modelClass;
        $casts = method_exists($model, 'getCasts') ? $model->getCasts() : [];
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
            $data[$field->name] = $context === 'update' && $existing !== null
                ? $field->update($value, $existing->getAttribute($field->name))
                : $field->store($value);
        }

        // A field left blank must not be written as NULL when the table refuses
        // nulls: the statement would die on SQLSTATE 23000 and the user would
        // not be told which field was at fault.
        $missing = array_values(array_filter(
            $this->requiredColumns($modelClass, $fields, $context),
            fn (string $column) => ! array_key_exists($column, $data) || $data[$column] === null || $data[$column] === '',
        ));

        if ($missing !== []) {
            throw new MissingColumnsException($missing);
        }

        return [$data, $relations];
    }

    /**
     * Columns the table declares NOT NULL and the form covers.
     *
     * On create, a NOT NULL column with a DB default is omitted when blank
     * (dropNullDefaults) so the default applies; on update such a column must
     * not receive null.
     *
     * @param  array<int, Formfield>  $fields
     * @return array<int, string>
     */
    protected function requiredColumns(string $modelClass, array $fields, string $context = 'create'): array
    {
        $schema = $this->schemaColumns($modelClass);

        if ($schema === []) {
            return [];
        }

        $inDefinition = array_map(fn (Formfield $field) => $field->name, $fields);
        $required = [];

        foreach ($schema as $column) {
            $name = (string) ($column['name'] ?? '');

            if ($name === '' || ! in_array($name, $inDefinition, true)) {
                continue;
            }

            if (($column['nullable'] ?? true)) {
                continue;
            }

            $hasDefault = array_key_exists('default', $column) && $column['default'] !== null;

            // On create a DB default can satisfy a NOT NULL column when the
            // value is omitted; on update a null would violate the constraint.
            if ($hasDefault && $context !== 'update') {
                continue;
            }

            // If schema doesn't report defaults, be conservative only for no-default case.
            if (! array_key_exists('default', $column) && $context !== 'update') {
                continue;
            }

            $required[] = $name;
        }

        return $required;
    }

    /**
     * On create, omit a null value for a NOT NULL column that has a database
     * default so the DB default applies.
     *
     * @param  array<int, array<string, mixed>>  $fieldDefinitions
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function dropNullDefaults(string $modelClass, array $fieldDefinitions, array $data): array
    {
        $schema = $this->schemaColumns($modelClass);

        if ($schema === []) {
            return $data;
        }

        $inDefinition = array_column($fieldDefinitions, 'name');

        foreach ($schema as $column) {
            $name = (string) ($column['name'] ?? '');

            if ($name === '' || ! in_array($name, $inDefinition, true)) {
                continue;
            }

            $hasDefault = array_key_exists('default', $column) && $column['default'] !== null;
            $notNull = ! ($column['nullable'] ?? true);

            if ($notNull && $hasDefault && array_key_exists($name, $data) && $data[$name] === null) {
                unset($data[$name]);
            }
        }

        return $data;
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
