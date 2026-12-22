<?php

declare(strict_types=1);

namespace Tardis\Import\Voyager;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Tardis\Bread\Sources\JsonBreadSource;

/**
 * A Voyager data_type with its data_rows as a Tardis BREAD definition.
 */
final class BreadMapper
{
    /** @var list<string> problems found by the last map() call */
    public array $problems = [];

    /** @var list<string> model changes the mapped fields need, such as casts */
    public array $notes = [];

    public function __construct(private readonly FieldMapper $fields = new FieldMapper) {}

    /**
     * @param  array<string, mixed>  $type  a data_types row (details decoded)
     * @param  list<array<string, mixed>>  $rows  its data_rows rows (details decoded)
     * @return array<string, mixed>|null null when the data type cannot become a BREAD
     */
    public function map(array $type, array $rows): ?array
    {
        $this->problems = [];
        $this->notes = [];
        $slug = (string) ($type['slug'] ?? '');
        $details = is_array($type['details'] ?? null) ? $type['details'] : [];

        if (! JsonBreadSource::isValidSlug($slug)) {
            $this->problems[] = "Slug [{$slug}] is not a valid BREAD slug.";

            return null;
        }

        usort($rows, fn (array $a, array $b) => (int) ($a['order'] ?? 0) <=> (int) ($b['order'] ?? 0));

        $fields = [];

        foreach ($rows as $row) {
            $field = $this->fields->map($row);

            if ($field === null) {
                $this->problems[] = "Field [{$row['field']}]: {$this->fields->problem}";

                continue;
            }

            if (in_array($field['type'], ['has_one', 'has_many', 'belongs_to_many'], true)) {
                $this->problems[] = "Field [{$field['name']}]: check that the model has a [{$field['relation']}] relation method; Voyager does not record its name.";
            }

            if ($this->fields->note !== null) {
                $this->notes[] = $this->fields->note;
            }

            // A relationship row replaces the plain foreign key row Voyager
            // usually keeps next to it.
            $fields[$field['name']] = $field;
        }

        $model = ltrim((string) ($type['model_name'] ?? ''), '\\');
        $orderColumn = $details['order_column'] ?? null;

        if (is_string($orderColumn) && $orderColumn !== '' && $this->isUnsafeOrderColumn($orderColumn, $model, $fields)) {
            $orderColumn = null;
        }

        return array_filter([
            'slug' => $slug,
            'model' => $model,
            'name' => (string) ($type['display_name_singular'] ?? '') ?: $slug,
            'name_plural' => (string) ($type['display_name_plural'] ?? '') ?: $slug,
            'description' => $type['description'] ?? null,
            'fields' => array_values($fields),
            'search_key' => $details['default_search_key'] ?? null,
            'order_column' => $orderColumn,
            'order_display_column' => $details['order_display_column'] ?? null,
            'order_direction' => in_array($details['order_direction'] ?? null, ['asc', 'desc'], true) ? $details['order_direction'] : 'asc',
            'scope' => $details['scope'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');
    }

    /**
     * Voyager lets a data type order by its primary key or a belongs_to
     * foreign key; the Tardis order page renumbers that column, so importing
     * such a setting would rewrite keys. Leave ordering off instead.
     *
     * @param  array<string, array<string, mixed>>  $fields
     */
    private function isUnsafeOrderColumn(string $column, string $model, array $fields): bool
    {
        $keyName = class_exists($model) ? (new $model)->getKeyName() : 'id';

        if ($column === $keyName || $column === 'id') {
            return true;
        }

        foreach ($fields as $field) {
            if (($field['type'] ?? null) !== 'belongs_to') {
                continue;
            }

            if (($field['name'] ?? null) === $column) {
                return true;
            }

            $relation = $field['relation'] ?? null;

            if (class_exists($model) && is_string($relation) && $relation !== '' && method_exists($model, $relation)) {
                try {
                    $related = (new $model)->{$relation}();
                } catch (\Throwable) {
                    $related = null;
                }

                if ($related instanceof BelongsTo && $related->getForeignKeyName() === $column) {
                    return true;
                }
            }
        }

        return false;
    }
}
