<?php

declare(strict_types=1);

namespace Tardis\Bread;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Tardis\Auth\BreadAuthorization;
use Tardis\Support\Like;

/**
 * Builds the browse listing of a BREAD: search, sorting, page size and
 * soft-delete visibility. Every column that reaches the query comes from the
 * definition's own field list, never straight from the request.
 */
class BreadQuery
{
    public const PER_PAGE_OPTIONS = [10, 15, 25, 50, 100];

    public const TRASHED = ['without', 'with', 'only'];

    /** Comparison operators a named filter may use. */
    public const OPERATORS = ['=', '!=', '>', '>=', '<', '<=', 'like'];

    /** Field types backed by a relationship rather than a column. */
    public const RELATION_TYPES = ['has_one', 'belongs_to_many', 'has_many'];

    /** Field types that have no column of their own. */
    protected const NO_COLUMN = ['has_one', 'belongs_to_many', 'has_many'];

    /**
     * Does a listing cell show this field through its relation (eager loaded)
     * rather than its column? A belongs_to is a column, shown through the
     * relation when the definition names one.
     *
     * @param  array<string, mixed>  $field
     */
    public static function showsRelation(array $field): bool
    {
        $type = $field['type'] ?? '';

        return in_array($type, self::RELATION_TYPES, true)
            || ($type === 'belongs_to' && ! empty($field['relation']));
    }

    public function __construct(protected BreadDefinition $bread) {}

    /**
     * Columns the search box looks in: fields flagged `searchable`, else the
     * legacy `search_key`.
     *
     * @return array<int, string>
     */
    public function searchable(): array
    {
        $names = [];

        $layout = $this->bread->layout['list'] ?? $this->bread->layout['browse'] ?? [];
        if (! empty($layout) && is_array($layout)) {
            foreach ($layout as $key => $config) {
                if (is_string($key) && is_array($config) && ! empty($config['searchable'])) {
                    $field = $this->bread->getField($key);
                    if ($this->hasVisibleColumn($field)) {
                        $names[] = (string) $key;
                    }
                } elseif (is_array($config) && isset($config['name']) && ! empty($config['searchable'])) {
                    $field = $this->bread->getField($config['name']);
                    if ($this->hasVisibleColumn($field)) {
                        $names[] = (string) $config['name'];
                    }
                }
            }
        }

        if ($names === []) {
            foreach ($this->bread->fields as $field) {
                if (! empty($field['searchable']) && $this->hasVisibleColumn($field)) {
                    $names[] = (string) $field['name'];
                }
            }
        }

        $searchKey = $this->bread->searchKey;
        if ($names === [] && $searchKey) {
            $field = $this->bread->getField($searchKey);
            // A legacy key need not name a field at all; then it stays usable.
            if ($field === null || $this->fieldVisible($field)) {
                $names[] = $searchKey;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Columns a header click may sort by: visible fields with a column, unless
     * the definition says `orderable: false`.
     *
     * @return array<int, string>
     */

    /**
     * The columns the browse listing shows: the layout's column order and
     * per-column settings (visible, sortable, searchable), with fields added
     * to the definition later following their own browse flag.
     *
     * @return array<int, array<string, mixed>>
     */
    public function browseColumns(): array
    {
        $layout = $this->listLayout();
        $displayFields = $this->displayFields();
        $result = [];
        $seen = [];
        $isMap = false;

        foreach ($layout as $key => $value) {
            if (is_string($key)) {
                $isMap = true;
                break;
            }
        }

        if ($layout !== []) {
            foreach ($layout as $key => $config) {
                if (is_string($key)) {
                    $field = $displayFields[$key] ?? $this->bread->getField($key);

                    // A named entry without a field is a column of its own
                    // (an accessor); any other unknown key is a stale one.
                    if ($field === null && ! (is_array($config) && isset($config['name']))) {
                        continue;
                    }

                    $name = (string) ($field['name'] ?? $key);
                    $seen[$name] = true;
                    $entry = is_array($config) ? array_merge($field ?? [], $config) : (array) $field;

                    if (! $this->fieldVisible($entry) || ! $this->columnVisible($entry, $field)) {
                        continue;
                    }

                    $result[] = $entry;
                } elseif (is_string($config)) {
                    $field = $displayFields[$config] ?? $this->bread->getField($config);

                    if ($field === null || ! $this->fieldVisible($field)) {
                        continue;
                    }

                    $name = (string) ($field['name'] ?? $config);
                    if (! isset($seen[$name])) {
                        $seen[$name] = true;
                        $result[] = $field;
                    }
                } elseif (is_array($config) && isset($config['name'])) {
                    $name = (string) $config['name'];
                    $field = $displayFields[$name] ?? $this->bread->getField($name);
                    $entry = $field !== null ? array_merge($field, $config) : $config;

                    if (isset($seen[$name])) {
                        continue;
                    }

                    $seen[$name] = true;

                    if ($this->fieldVisible($entry) && $this->columnVisible($entry, $field)) {
                        $result[] = $entry;
                    }
                }
            }

            if ($isMap) {
                foreach ($this->bread->fields as $field) {
                    if (! is_array($field)) {
                        continue;
                    }

                    $name = (string) ($field['name'] ?? '');
                    if ($name === '' || isset($seen[$name])) {
                        continue;
                    }

                    $display = $displayFields[$name] ?? $field;

                    if (($display['browse'] ?? true) && $this->fieldVisible($display)) {
                        $seen[$name] = true;
                        $result[] = $display;
                    }
                }
            }

            // A layout that names no field at all (positions saved by an older
            // builder) says nothing about the columns: show the fields.
            if ($seen !== []) {
                return $this->orderColumns($result);
            }
        }

        foreach ($this->bread->fields as $field) {
            if (! is_array($field)) {
                continue;
            }

            $name = (string) ($field['name'] ?? '');
            $display = $displayFields[$name] ?? $field;

            if (($display['browse'] ?? true) && $this->fieldVisible($display)) {
                $result[] = $display;
            }
        }

        return $this->orderColumns($result);
    }

    /**
     * Fields as the runtime sees them (model option lists and label
     * resolution applied), keyed by field name.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function displayFields(): array
    {
        $fields = [];

        foreach ((array) ($this->bread->toDisplayArray()['fields'] ?? []) as $field) {
            if (is_array($field) && isset($field['name'])) {
                $fields[(string) $field['name']] = $field;
            }
        }

        return $fields;
    }

    /** @return array<int|string, mixed> */
    protected function listLayout(): array
    {
        $layout = $this->bread->layout['list'] ?? [];

        if ((! is_array($layout) || $layout === []) && isset($this->bread->layout['browse']) && is_array($this->bread->layout['browse'])) {
            $layout = $this->bread->layout['browse'];
        }

        return is_array($layout) ? $layout : [];
    }

    /**
     * A map entry's visible flag, falling back to the field's own browse flag.
     *
     * @param  array<string, mixed>  $entry
     * @param  array<string, mixed>|null  $field
     */
    protected function columnVisible(array $entry, ?array $field): bool
    {
        if (array_key_exists('visible', $entry)) {
            return $entry['visible'] !== false;
        }

        return $field === null ? true : (bool) ($field['browse'] ?? true);
    }

    /**
     * Apply layout.field_order to a column list; unknown names are ignored
     * and columns missing from the order are appended in their original order.
     *
     * @param  array<int, array<string, mixed>>  $columns
     * @return array<int, array<string, mixed>>
     */
    protected function orderColumns(array $columns): array
    {
        $order = $this->bread->layout['field_order'] ?? [];

        return BreadDefinition::orderFieldsByLayout($columns, is_array($order) ? $order : []);
    }

    public function orderable(): array
    {
        $names = [];

        $layout = $this->bread->layout['list'] ?? $this->bread->layout['browse'] ?? [];
        if (! empty($layout) && is_array($layout)) {
            foreach ($layout as $key => $config) {
                if (is_string($key) && is_array($config)) {
                    $orderable = $config['orderable'] ?? ($config['sortable'] ?? true);
                    if ($orderable) {
                        $field = $this->bread->getField($key);
                        if ($this->hasVisibleColumn($field)) {
                            $names[] = (string) $key;
                        }
                    }
                } elseif (is_array($config) && isset($config['name'])) {
                    $orderable = $config['orderable'] ?? ($config['sortable'] ?? true);
                    if ($orderable) {
                        $field = $this->bread->getField($config['name']);
                        if ($this->hasVisibleColumn($field)) {
                            $names[] = (string) $config['name'];
                        }
                    }
                }
            }
        }

        if ($names === []) {
            foreach ($this->bread->fields as $field) {
                if (($field['browse'] ?? true) && ($field['orderable'] ?? true) && $this->hasVisibleColumn($field)) {
                    $names[] = (string) $field['name'];
                }
            }
        }

        return $names;
    }

    public function supportsTrashed(): bool
    {
        return $this->bread->softDelete
            && BreadDefinition::isModelClass($this->bread->model)
            && in_array(SoftDeletes::class, class_uses_recursive($this->bread->model), true);
    }

    /**
     * Named filters declared in the layout, keyed by name. Each filter targets
     * either a column (with an operator and value) or a model scope.
     *
     * @return array<string, array{key: string, label: string, color: ?string, icon: ?string, column: ?string, operator: string, value: mixed, scope: ?string}>
     */
    public function namedFilters(): array
    {
        $filters = [];

        foreach ($this->filterOptions() as $key => $config) {
            if (! is_array($config)) {
                continue;
            }

            $name = (string) ($config['key'] ?? (is_string($key) ? $key : ($config['name'] ?? '')));
            if ($name === '') {
                continue;
            }

            $column = isset($config['column']) && $config['column'] !== '' ? (string) $config['column'] : null;
            $scope = isset($config['scope']) && $config['scope'] !== '' ? (string) $config['scope'] : null;

            // A filter is only actionable when it targets a column or a scope.
            if ($column === null && $scope === null) {
                continue;
            }

            $filters[$name] = [
                'key' => $name,
                'label' => (string) ($config['label'] ?? ucfirst(str_replace(['_', '-'], ' ', $name))),
                'color' => isset($config['color']) ? (string) $config['color'] : null,
                'icon' => isset($config['icon']) ? (string) $config['icon'] : null,
                'column' => $column,
                'operator' => $this->normalizeOperator((string) ($config['operator'] ?? '=')),
                'value' => $config['value'] ?? null,
                'scope' => $scope,
            ];
        }

        return $filters;
    }

    /**
     * Relations that visible columns read through, for eager loading.
     *
     * @return array<int, string>
     */
    public function eagerLoads(): array
    {
        $relations = [];

        foreach ($this->browseColumns() as $field) {
            if (! self::showsRelation($field)) {
                continue;
            }

            $relation = (string) ($field['relation'] ?? $field['name'] ?? '');
            if ($relation === '' || ! $this->hasRelation($relation)) {
                continue;
            }

            $relations[] = $relation;
        }

        return array_values(array_unique($relations));
    }

    public function listing(string $search = '', ?string $sort = null, string $direction = 'asc', int $perPage = 15, string $trashed = 'without', array $columnSearch = [], array $activeFilters = []): BreadListing
    {
        // Timed against the host's own query log state: a host (or Debugbar,
        // Telescope) that logs queries keeps logging, and queries that ran
        // before this listing are not counted against it.
        $connection = DB::connection();
        $wasLogging = $connection->logging();
        $offset = count($connection->getQueryLog());
        $connection->enableQueryLog();

        try {
            $start = hrtime(true);
            $rows = $this->build($search, $sort, $direction, $trashed, $columnSearch, $activeFilters)
                ->paginate(in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 15);
            $ms = round((hrtime(true) - $start) / 1_000_000, 2);
            $queries = array_slice($connection->getQueryLog(), $offset);
        } finally {
            if (! $wasLogging) {
                $connection->disableQueryLog();
            }
        }

        return new BreadListing($rows, $ms, $this->warnings($queries));
    }

    public function build(string $search = '', ?string $sort = null, string $direction = 'asc', string $trashed = 'without', array $columnSearch = [], array $activeFilters = []): Builder
    {
        $query = $this->bread->query();

        // supportsTrashed() checks the model uses SoftDeletes, whose scope
        // adds these builder macros.
        if ($this->supportsTrashed()) {
            match ($trashed) {
                'with' => $query->withTrashed(), // @phpstan-ignore method.notFound
                'only' => $query->onlyTrashed(), // @phpstan-ignore method.notFound
                default => null,
            };
        }

        $eager = $this->eagerLoads();
        if ($eager !== []) {
            $query->with($eager);
        }

        $columns = $this->searchable();

        if ($search !== '' && $columns !== []) {
            // `!` is the escape character: unlike a backslash it means the same in every database.
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $grammar = $query->getQuery()->getGrammar();
            $base = $query->getQuery();

            $query->where(function (Builder $inner) use ($columns, $term, $grammar, $base) {
                foreach ($columns as $column) {
                    $inner->orWhereRaw(Like::clause($base, $grammar->wrap($column))." ? escape '!'", [$term]);
                }
            });
        }

        $this->applyColumnSearch($query, $columnSearch);
        $this->applyNamedFilters($query, $activeFilters);

        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        if ($sort !== null && in_array($sort, $this->orderable(), true)) {
            $query->orderBy($sort, $direction);
            $this->orderByKey($query, $direction);
        } elseif ($this->bread->orderColumn) {
            $query->orderBy($this->bread->orderColumn, $this->bread->orderDirection === 'desc' ? 'desc' : 'asc');
            $this->orderByKey($query, $this->bread->orderDirection === 'desc' ? 'desc' : 'asc');
        } else {
            $this->orderByKey($query, 'asc');
        }

        return $query;
    }

    /**
     * Inline per-column search. The allowlist comes from searchable(), so only
     * declared, visible search columns are honoured: a forged column name and
     * a field hidden by its ability can never reach SQL.
     *
     * @param  array<string, mixed>  $columnSearch
     */
    /**
     * Rows that tie on the sort column come back in no fixed order, so
     * paging could show a row twice and skip another. The key breaks the tie.
     */
    protected function orderByKey(Builder $query, string $direction): void
    {
        $key = $query->getModel()->getQualifiedKeyName();

        if (! in_array($key, array_column($query->getQuery()->orders ?? [], 'column'), true)) {
            $query->orderBy($key, $direction);
        }
    }

    protected function applyColumnSearch(Builder $query, array $columnSearch): void
    {
        $allowed = $this->searchable();
        if ($allowed === []) {
            return;
        }

        $grammar = $query->getQuery()->getGrammar();

        foreach ($columnSearch as $column => $term) {
            $column = (string) $column;
            $term = is_string($term) ? trim($term) : '';

            if ($term === '' || ! in_array($column, $allowed, true)) {
                continue;
            }

            $escaped = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

            $query->whereRaw(Like::clause($query->getQuery(), $grammar->wrap($column))." ? escape '!'", [$escaped]);
        }
    }

    /**
     * Named filters: a column comparison or a model scope. Unknown filters and
     * columns the definition does not expose are silently ignored.
     *
     * @param  array<string|int, mixed>  $active  either {name: true} or a list of names
     */
    protected function applyNamedFilters(Builder $query, array $active): void
    {
        $defined = $this->namedFilters();
        $keys = [];

        foreach ($active as $key => $value) {
            if (is_int($key)) {
                $keys[] = (string) $value;
            } elseif ($value) {
                $keys[] = (string) $key;
            }
        }

        foreach (array_unique($keys) as $key) {
            $filter = $defined[$key] ?? null;
            if ($filter === null) {
                continue;
            }

            if ($filter['scope'] !== null && $this->hasScope($filter['scope'])) {
                $query->scopes([$filter['scope']]);

                continue;
            }

            // The same visibility gate as search and sort: a filter on an
            // ability-hidden field must not expose its values through counts
            // or the rows it lets through.
            if ($filter['column'] !== null && $this->hasVisibleColumn($this->bread->getField($filter['column']))) {
                $query->where($filter['column'], $filter['operator'], $filter['value']);
            }
        }
    }

    /** @return array<int|string, mixed> */
    protected function filterOptions(): array
    {
        $layout = $this->bread->layout;

        $filters = $layout['options']['filters']
            ?? $layout['list']['options']['filters']
            ?? $layout['browse']['options']['filters']
            ?? [];

        return is_array($filters) ? $filters : [];
    }

    protected function normalizeOperator(string $operator): string
    {
        $operator = strtolower(trim($operator));

        return in_array($operator, self::OPERATORS, true) ? $operator : '=';
    }

    protected function hasRelation(string $relation): bool
    {
        return $this->bread->model !== ''
            && BreadDefinition::isModelClass($this->bread->model)
            && method_exists($this->bread->model, $relation);
    }

    protected function hasScope(string $scope): bool
    {
        return $this->bread->model !== ''
            && BreadDefinition::isModelClass($this->bread->model)
            && method_exists($this->bread->model, 'scope'.ucfirst($scope));
    }

    /**
     * A search or sort target must be both a real column and one this user may
     * see: otherwise an ability-hidden value could be probed by searching or
     * ordering, even though the field itself never renders.
     *
     * @param  array<string, mixed>|null  $field
     */
    protected function hasVisibleColumn(?array $field): bool
    {
        return $field !== null && $this->hasColumn($field) && $this->fieldVisible($field);
    }

    /** @param  array<string, mixed>  $field */
    protected function fieldVisible(array $field): bool
    {
        return app(BreadAuthorization::class)->allowsField($field);
    }

    protected function hasColumn(array $field): bool
    {
        return ! empty($field['name']) && ! in_array($field['type'] ?? 'text', self::NO_COLUMN, true);
    }

    /**
     * @param  array<int, array<string, mixed>>  $queries
     * @return array<int, string>
     */
    protected function warnings(array $queries): array
    {
        $warnings = [];

        foreach ($queries as $entry) {
            if (($entry['time'] ?? 0) > 200) {
                $warnings[] = __('tardis::bread.slow_query', ['ms' => $entry['time'], 'sql' => substr($entry['query'] ?? '', 0, 120)]);
            }
        }

        if (count($queries) > 15) {
            $warnings[] = __('tardis::bread.high_query_count', ['count' => count($queries)]);
        }

        return $warnings;
    }
}
