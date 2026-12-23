<?php

declare(strict_types=1);

namespace Tardis\Bread\Export;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tardis\Bread\BreadQuery;
use Tardis\Bread\RelatedRecords;
use Tardis\Formfields\Formfield;
use Tardis\Support\Translation;
use WeakMap;

/**
 * Writes a BREAD listing as CSV: the columns the list shows, the rows the
 * current search, filters and sort select, the values as the list shows them.
 *
 * Rows are read in chunks and streamed, so a large table never sits in memory.
 * Password fields and the model's hidden attributes are never written. A cell
 * that a spreadsheet would read as a formula (=, +, -, @, tab, return) is
 * prefixed with a quote, so opening the file cannot run anything.
 */
final class CsvExporter
{
    private const CHUNK = 500;

    /**
     * @param  list<array<string, mixed>>  $fields  the listing's columns
     * @param  array<string, Formfield>  $formfields  keyed by field name
     */
    public function __construct(
        private readonly array $fields,
        private readonly array $formfields = [],
    ) {}

    public function download(Builder $query, string $filename): StreamedResponse
    {
        $columns = $this->columns($query->getModel());

        return response()->streamDownload(function () use ($query, $columns) {
            $out = fopen('php://output', 'wb');

            // Excel reads a UTF-8 file as its local code page without the BOM.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn (array $field) => self::safe($this->label($field)), $columns), escape: '');

            foreach ($this->rows($query, $columns) as $values) {
                fputcsv($out, array_map(self::safe(...), $values), escape: '');
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The listing's columns minus anything secret.
     *
     * @return list<array<string, mixed>>
     */
    public function columns(Model $model): array
    {
        $hidden = $model->getHidden();

        return array_values(array_filter($this->fields, function (array $field) use ($hidden) {
            $name = (string) ($field['name'] ?? '');

            return $name !== ''
                && ($field['type'] ?? '') !== 'password'
                && ! in_array($name, $hidden, true)
                && ! in_array((string) ($field['accessor'] ?? ''), $hidden, true);
        }));
    }

    /**
     * The cell value for one row and field.
     *
     * When the caller resolved the relation labels for a batch (the chunk
     * loop does), they are passed in $relationMaps; otherwise the row's
     * related records are looked up one row at a time.
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, WeakMap<Model, Collection<int, Model>>>  $relationMaps
     */
    public function cell(Model $row, array $field, array $relationMaps = []): string
    {
        $name = (string) ($field['name'] ?? '');

        if (BreadQuery::showsRelation($field)) {
            $relation = (string) ($field['relation'] ?? $field['name'] ?? '');

            if ($relation === '' || ! method_exists($row, $relation)) {
                return '';
            }

            $model = isset($field['model']) ? (string) $field['model'] : null;
            $map = $relationMaps[self::relationKey($relation, $model)] ?? null;

            if ($map !== null) {
                $related = $map[$row] ?? collect();
            } else {
                $related = RelatedRecords::visible($row, $relation, $model);
            }

            $labelColumn = (string) ($field['label_column'] ?? 'name');

            return $related->map(fn ($item) => (string) (data_get($item, $labelColumn) ?? data_get($item, 'name') ?? data_get($item, 'id') ?? ''))
                ->filter(fn (string $label) => $label !== '')
                ->implode('; ');
        }

        $value = data_get($row, $field['accessor'] ?? $name);

        if (! empty($field['translatable'])) {
            return (string) Translation::value($value, $field['locales'] ?? null);
        }

        // Choice labels are accepted back by CsvImporter; booleans, dates and
        // times keep their stored value so the file imports unchanged.
        $rawTypes = ['toggle', 'checkbox', 'date', 'datetime', 'time'];

        if (isset($this->formfields[$name]) && ! in_array($field['type'] ?? '', $rawTypes, true)) {
            $value = $this->formfields[$name]->browse($value);
        }

        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value), $value instanceof \Stringable => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }

    /**
     * A cell a spreadsheet would treat as a formula gets a leading quote
     * (OWASP "CSV injection").
     */
    public static function safe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    /** @param  array<string, mixed>  $field */
    public function label(array $field): string
    {
        $label = $field['label'] ?? $field['display_name'] ?? null;

        return is_string($label) && $label !== '' ? $label : Str::headline((string) ($field['name'] ?? ''));
    }

    /**
     * The rows of the query as cell rows: one array of cell values per row.
     *
     * The query is read in chunks of 500 and the relation labels are resolved
     * once per chunk, so the memory stays bounded by a chunk.
     *
     * @param  list<array<string, mixed>>  $columns
     * @return \Generator<int, list<string>, mixed, void>
     */
    public function rows(Builder $query, array $columns): \Generator
    {
        foreach ($query->lazy(self::CHUNK)->chunk(self::CHUNK) as $chunk) {
            $rows = $chunk->all();
            $relationMaps = $this->relationMaps($columns, $rows);

            foreach ($rows as $row) {
                yield array_map(fn (array $field) => $this->cell($row, $field, $relationMaps), $columns);
            }
        }
    }

    /**
     * Resolve relation labels once per batch, keyed by relation and model.
     *
     * @param  list<array<string, mixed>>  $columns
     * @param  list<Model>  $rows
     * @return array<string, WeakMap<Model, Collection<int, Model>>>
     */
    private function relationMaps(array $columns, array $rows): array
    {
        $maps = [];

        foreach ($columns as $field) {
            if (! BreadQuery::showsRelation($field)) {
                continue;
            }

            $relation = (string) ($field['relation'] ?? $field['name'] ?? '');

            if ($relation === '') {
                continue;
            }

            $model = isset($field['model']) ? (string) $field['model'] : null;
            $cacheKey = self::relationKey($relation, $model);

            if (isset($maps[$cacheKey])) {
                continue;
            }

            $maps[$cacheKey] = RelatedRecords::visibleForRows($rows, $relation, $model);
        }

        return $maps;
    }

    /** The cache key a relation and its optional model share across the batch. */
    private static function relationKey(string $relation, ?string $model): string
    {
        return $relation.'|'.($model ?? '');
    }
}
