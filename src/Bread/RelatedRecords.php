<?php

declare(strict_types=1);

namespace Tardis\Bread;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Tardis\Auth\BreadAuthorization;
use WeakMap;

/**
 * Shared read-side gate for related records.
 *
 * A relation label (in a listing cell or an export) is data from another BREAD:
 * it must obey that BREAD's scope, owner restriction and browse ability, just
 * like the picker's options do. Otherwise a hidden related row leaks through a
 * parent that is itself visible.
 */
final class RelatedRecords
{
    /**
     * The query the user may draw related records from.
     *
     * A model without a BREAD has no definition to defer to and is listed in
     * full; null means nothing may be shown.
     */
    public static function scopedQuery(?string $model): ?Builder
    {
        if (! BreadDefinition::isModelClass($model)) {
            return null;
        }

        $bread = self::breadFor($model);

        if ($bread === null) {
            return $model::query();
        }

        if (! app(BreadAuthorization::class)->allows('browse', $bread->permissionKey())) {
            return null;
        }

        return $bread->query();
    }

    /**
     * The related records of $row this user is allowed to see.
     *
     * Keys come from the parent's relation so only records actually attached to
     * $row are considered; the values are then read through the related BREAD's
     * restricted query rather than the raw relation.
     *
     * @return Collection<int, Model>
     */
    public static function visible(Model $row, string $relation, ?string $model = null): Collection
    {
        $map = self::visibleForRows([$row], $relation, $model);

        return $map[$row] ?? collect();
    }

    /**
     * Resolve visible related records for many rows at once.
     *
     * Runs the related BREAD's restricted query once for the whole batch (per
     * relation, or per related model class for a morphTo) instead of once per
     * row. A class without a BREAD keeps its loaded records and runs no extra
     * query. The relation is loaded for the whole batch first, so a caller
     * without eager loading never lazy-loads per row.
     *
     * @param  iterable<int, Model>  $rows
     * @return WeakMap<Model, Collection<int, Model>>
     */
    public static function visibleForRows(iterable $rows, string $relation, ?string $model = null): WeakMap
    {
        $rows = collect($rows)->values();
        /** @var WeakMap<Model, Collection<int, Model>> $map */
        $map = new WeakMap;

        /** @var Collection<int, Model> $empty */
        $empty = collect();

        foreach ($rows as $row) {
            $map[$row] = clone $empty;
        }

        if ($rows->isEmpty() || $relation === '') {
            return $map;
        }

        $first = $rows->first();

        if (! method_exists($first, $relation)) {
            return $map;
        }

        $probe = $first->{$relation}();

        if (! $probe instanceof Relation) {
            return $map;
        }

        // Load the relation for the whole batch first, so the per-row reads
        // below never lazy-load.
        EloquentCollection::make($rows)->loadMissing($relation);

        $isMorphTo = $probe instanceof MorphTo;
        $defaultClass = $model !== null && $model !== '' ? $model : get_class($probe->getRelated());

        foreach (self::groupsByClass($rows, $relation, $isMorphTo, $defaultClass) as $class => $entries) {
            self::resolveClass($map, (string) $class, $entries);
        }

        return $map;
    }

    /**
     * Group the loaded records of every row by their related model class.
     *
     * A morphTo takes each record's own class; other relations share one class.
     *
     * @param  Collection<int, Model>  $rows
     * @return array<string, array<int, array{0: Model, 1: Collection<int, Model>}>>
     */
    private static function groupsByClass(Collection $rows, string $relation, bool $isMorphTo, string $defaultClass): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $records = self::loaded($row, $relation);

            if ($records->isEmpty()) {
                continue;
            }

            $byClass = $isMorphTo
                ? $records->groupBy(fn (Model $record) => get_class($record))
                : collect([$defaultClass => $records]);

            foreach ($byClass as $class => $classRecords) {
                $groups[(string) $class][] = [$row, $classRecords];
            }
        }

        return $groups;
    }

    /**
     * Resolve one class's records for every row in the batch with one query.
     *
     * A class without a BREAD has nothing to defer to and keeps its loaded
     * records; otherwise the allowed records are matched in relation order.
     *
     * @param  WeakMap<Model, Collection<int, Model>>  $map
     * @param  array<int, array{0: Model, 1: Collection<int, Model>}>  $entries
     */
    private static function resolveClass(WeakMap $map, string $class, array $entries): void
    {
        if (self::breadFor($class) === null) {
            foreach ($entries as [$row, $records]) {
                $map[$row] = $records;
            }

            return;
        }

        $allowed = self::allowedKeys($class, $entries);

        foreach ($entries as [$row, $records]) {
            $items = [];

            foreach ($records as $record) {
                $id = $record->getKey();

                if ($id !== null && isset($allowed[$id])) {
                    $items[] = $allowed[$id];
                }
            }

            $map[$row] = collect($items);
        }
    }

    /**
     * The records of one class this user may see, keyed by their key.
     *
     * @param  array<int, array{0: Model, 1: Collection<int, Model>}>  $entries
     * @return array<int|string, Model>
     */
    private static function allowedKeys(string $class, array $entries): array
    {
        $query = self::scopedQuery($class);

        if ($query === null) {
            return [];
        }

        $keys = [];
        $sample = null;

        foreach ($entries as [$row, $records]) {
            foreach ($records as $record) {
                $sample ??= $record;
                $id = $record->getKey();

                if ($id !== null) {
                    $keys[$id] = $id;
                }
            }
        }

        if ($keys === [] || ! $sample instanceof Model) {
            return [];
        }

        $key = $sample->getKeyName();

        return $query
            ->whereIn($sample->qualifyColumn($key), array_values($keys))
            ->get()
            ->keyBy($key)
            ->all();
    }

    private static function breadFor(string $model): ?BreadDefinition
    {
        $needle = ltrim($model, '\\');

        return app(BreadManager::class)
            ->all()
            ->first(fn (BreadDefinition $definition) => ltrim($definition->model, '\\') === $needle);
    }

    /**
     * The relation as a collection (eager-loaded when the list asked for it).
     * A to-one relation is a single model or null.
     *
     * @return Collection<int, Model>
     */
    private static function loaded(Model $row, string $relation): Collection
    {
        $value = $row->{$relation};

        if ($value instanceof Collection) {
            return $value;
        }

        return collect($value instanceof Model ? [$value] : []);
    }
}
