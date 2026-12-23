<?php

declare(strict_types=1);

namespace Tardis\Bread;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Tardis\Support\SchemaState;

/**
 * Decides whether a BREAD's order column may be used by the manual reorder
 * page. Sorting by the column is always allowed; only writes that renumber
 * rows are guarded, because rewriting the primary key or a foreign key would
 * corrupt the data.
 */
final class ReorderColumn
{
    /** Position-like column names make:bread prefers when the table has one. */
    private const PREFERRED = ['position', 'sort_order', 'sort', 'order', 'ordering', 'display_order', 'rank', 'weight'];

    /** Timestamp columns that are never positions, even on a model that turns timestamps off. */
    private const TIMESTAMPS = ['created_at', 'updated_at', 'deleted_at'];

    public static function usable(BreadDefinition $definition): bool
    {
        $column = $definition->orderColumn;

        if (! is_string($column) || trim($column) === '' || ! BreadDefinition::isModelClass($definition->model)) {
            return false;
        }

        try {
            $model = new $definition->model;
        } catch (\Throwable) {
            return false;
        }

        if ($column === $model->getKeyName()) {
            return false;
        }

        $forbidden = array_filter([
            $model->getCreatedAtColumn(),
            $model->getUpdatedAtColumn(),
            method_exists($model, 'getDeletedAtColumn') ? $model->getDeletedAtColumn() : null,
            ...self::TIMESTAMPS,
        ], fn ($value) => is_string($value) && $value !== '');

        if (in_array($column, $forbidden, true)) {
            return false;
        }

        if (self::isBelongsToColumn($definition, $model, $column)) {
            return false;
        }

        $type = app(SchemaState::class)->columnType($model->getTable(), $column, $model->getConnectionName());

        return $type !== null && self::isNumericType($type);
    }

    /**
     * Pick the default order column for a freshly generated definition: a real
     * position-like numeric column when present, otherwise null (the listing
     * falls back to the model key sort).
     *
     * @param  list<array{name: string, type?: string, type_name?: string}>  $columns
     */
    public static function defaultOrderColumn(array $columns, string $keyName = 'id'): ?string
    {
        foreach ($columns as $column) {
            $name = (string) ($column['name'] ?? '');
            $type = strtolower((string) ($column['type_name'] ?? $column['type'] ?? ''));

            if ($name === '' || $name === $keyName || ! in_array($name, self::PREFERRED, true)) {
                continue;
            }

            if (self::isNumericType($type)) {
                return $name;
            }
        }

        return null;
    }

    /** Whether a belongs_to field writes the column, directly or through its relation's foreign key. */
    private static function isBelongsToColumn(BreadDefinition $definition, object $model, string $column): bool
    {
        foreach ($definition->fields as $field) {
            if (! is_array($field) || ($field['type'] ?? null) !== 'belongs_to') {
                continue;
            }

            if (($field['name'] ?? null) === $column) {
                return true;
            }

            $relation = $field['relation'] ?? $field['name'] ?? null;

            if (! is_string($relation) || $relation === '' || ! method_exists($model, $relation)) {
                continue;
            }

            // A relation method that needs arguments (or is not a BelongsTo)
            // cannot tell which column it writes; anything else it throws is a
            // real error and must not be hidden.
            if ((new \ReflectionMethod($model, $relation))->getNumberOfRequiredParameters() > 0) {
                continue;
            }

            $related = $model->{$relation}();

            if ($related instanceof BelongsTo && $related->getForeignKeyName() === $column) {
                return true;
            }
        }

        return false;
    }

    private static function isNumericType(string $type): bool
    {
        return (bool) preg_match('/int|decimal|numeric|float|double|real/', strtolower($type));
    }
}
