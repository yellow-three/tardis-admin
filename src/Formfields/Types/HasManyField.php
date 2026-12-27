<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Tardis\Bread\MissingColumnsException;
use Tardis\Formfields\Concerns\HasSubfields;
use Tardis\Formfields\Formfield;

/**
 * The records whose foreign key points at this record, edited as rows on its
 * form. Only the columns declared under `fields` are shown and written; a row
 * taken off the form deletes its record when the form is saved.
 */
class HasManyField extends Formfield
{
    use HasSubfields;

    protected array $configurable = ['relation', 'model', 'fields'];

    public ?string $relation = null;

    public ?string $model = null;

    public function isRelation(): bool
    {
        return true;
    }

    /** An empty list, so the form control has something to add rows to. */
    public function add(mixed $value): mixed
    {
        return $this->fields === [] ? $value : (is_array($value) ? $value : []);
    }

    /**
     * The stored children as form rows: the key and the declared columns, as
     * the rows are sent to the browser. Null when no column is declared: the
     * form then has no control for the children and must not write them.
     *
     * @return list<array<string, mixed>>|null
     */
    public function rows(Model $model): ?array
    {
        if ($this->fields === [] || ! $this->relation || ! $model->exists) {
            return null;
        }

        $relation = $model->{$this->relation}();
        $key = $relation->getRelated()->getKeyName();
        $columns = [$key, ...array_diff($this->declaredChildKeys() ?? [], [$key])];

        return $relation->get()
            ->map(function (Model $child) use ($columns): array {
                $values = $child->toArray();

                return array_combine($columns, array_map(fn (string $column) => $values[$column] ?? null, $columns));
            })
            ->values()
            ->all();
    }

    /**
     * The field names a child row may write. A definition that declares none
     * keeps the historical behaviour of writing the whole submitted row.
     *
     * @return list<string>|null
     */
    private function declaredChildKeys(): ?array
    {
        if ($this->fields === []) {
            return null;
        }

        $names = [];

        foreach ($this->fields as $field) {
            if (is_string($field)) {
                $names[] = $field;

                continue;
            }

            if (is_array($field) && ! empty($field['name'])) {
                $names[] = (string) $field['name'];
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function writableRow(array $row): array
    {
        $allowed = $this->declaredChildKeys();

        if ($allowed === null) {
            return $row;
        }

        $row = array_intersect_key($row, array_flip($allowed));

        // An emptied number or choice arrives as '', which such a column refuses.
        foreach ($this->subfields() as $subfield) {
            if (in_array($subfield['type'], ['number', 'select'], true) && ($row[$subfield['name']] ?? null) === '') {
                $row[$subfield['name']] = null;
            }
        }

        return $row;
    }

    /**
     * The declared columns the child table refuses NULL for, and whether the
     * database fills in a default for them.
     *
     * @return array<string, bool>
     */
    private function requiredColumns(Model $model): array
    {
        $child = $model->{$this->relation}()->getRelated();
        $declared = $this->declaredChildKeys() ?? [];
        $required = [];

        foreach (Schema::connection($child->getConnectionName())->getColumns($child->getTable()) as $column) {
            if (! $column['nullable'] && in_array($column['name'], $declared, true)) {
                $required[$column['name']] = $column['default'] !== null;
            }
        }

        return $required;
    }

    /**
     * A new row without its empty columns that have a database default.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, bool>  $required
     * @return array<string, mixed>
     *
     * @throws MissingColumnsException
     */
    private function withDefaults(array $data, array $required): array
    {
        foreach ($required as $column => $hasDefault) {
            if ($hasDefault && ($data[$column] ?? null) === null) {
                unset($data[$column]);
            } elseif (! $hasDefault && in_array($data[$column] ?? null, [null, ''], true)) {
                throw $this->missing($column);
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, bool>  $required
     *
     * @throws MissingColumnsException
     */
    private function refuseNulls(array $data, array $required): void
    {
        foreach (array_keys($required) as $column) {
            if (array_key_exists($column, $data) && $data[$column] === null) {
                throw $this->missing($column);
            }
        }
    }

    /** Thrown inside the saver's transaction, so nothing of the record is written. */
    private function missing(string $column): MissingColumnsException
    {
        $labels = array_column($this->subfields(), 'label', 'name');

        return new MissingColumnsException([$this->resolvedLabel().': '.($labels[$column] ?? $column)]);
    }

    public function stored(mixed $value, Model $model): void
    {
        if (! $this->relation || ! $model->exists || ! is_array($value) || $value === []) {
            return;
        }

        $required = $this->requiredColumns($model);

        foreach ($value as $row) {
            $data = $this->writableRow((array) $row);

            if ($this->rowHasValue($data)) {
                $model->{$this->relation}()->create($this->withDefaults($data, $required));
            }
        }
    }

    public function updated(mixed $value, Model $model): void
    {
        if (! $this->relation || ! $model->exists || ! is_array($value)) {
            return;
        }

        $keyName = $model->{$this->relation}()->getRelated()->getKeyName();
        $existing = $model->{$this->relation}()->get()->keyBy($keyName);
        $required = $this->requiredColumns($model);
        $keep = [];

        foreach ($value as $row) {
            $row = (array) $row;
            $id = is_scalar($row[$keyName] ?? null) ? (string) $row[$keyName] : null;
            // The key identifies the row; it is never written.
            $data = $this->writableRow($row);
            unset($data[$keyName]);

            if ($id !== null && $existing->has($id)) {
                // A hidden column never reached the form, so its empty input
                // says nothing about the stored value.
                $data = array_filter(
                    $data,
                    fn (mixed $item, string $column): bool => ! in_array($column, $existing[$id]->getHidden(), true) || ($item !== null && $item !== ''),
                    ARRAY_FILTER_USE_BOTH,
                );
                $this->refuseNulls($data, $required);
                $existing[$id]->update($data);
                $keep[] = $id;
            } elseif ($this->rowHasValue($data)) {
                $keep[] = (string) $model->{$this->relation}()->create($this->withDefaults($data, $required))->getKey();
            }
        }

        $existing->each(function (Model $related) use ($keep) {
            if (! in_array((string) $related->getKey(), $keep, true)) {
                $related->delete();
            }
        });
    }

    public function relation(string $relation): self
    {
        $this->relation = $relation;

        return $this;
    }

    public function model(string $model): self
    {
        $this->model = $model;

        return $this;
    }

    public static function supportsTranslation(): bool
    {
        return false;
    }

    public function type(): string
    {
        return 'has_many';
    }

    public function render(): string
    {
        return 'tardis::formfields.has-many';
    }

    protected function extraViewData(): array
    {
        return [
            'relation' => $this->relation,
            'relatedModel' => $this->model,
            'subfields' => $this->subfields(),
            'blankRow' => $this->blankRow(),
            'rowKey' => $this->model && is_subclass_of($this->model, Model::class) ? (new $this->model)->getKeyName() : 'id',
        ];
    }
}
