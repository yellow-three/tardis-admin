<?php

declare(strict_types=1);

namespace Tardis\Bread;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Builds the related-record labels a listing or detail cell shows. Both
 * screens share it so a relation obeys the related BREAD's scope, owner
 * restriction and the user's browse ability in exactly one place.
 */
final class RelationCell
{
    /**
     * @param  array<string, mixed>  $field
     * @param  Collection<int, Model>|null  $related  the row's visible related records when the caller resolved them for the whole page
     * @return array{items: array<int, array{label: string, url: ?string}>, more: int}
     */
    public static function make(Model $row, array $field, ?Collection $related = null): array
    {
        $relation = (string) ($field['relation'] ?? $field['name'] ?? '');

        if ($relation === '' || ! method_exists($row, $relation)) {
            return ['items' => [], 'more' => 0];
        }

        $related ??= RelatedRecords::visible(
            $row,
            $relation,
            isset($field['model']) ? (string) $field['model'] : null
        );

        $limit = max(1, (int) ($field['display_limit'] ?? $field['limit'] ?? 3));
        $labelColumn = (string) ($field['label_column'] ?? 'name');
        $linkTo = isset($field['link_to']) && $field['link_to'] !== '' ? (string) $field['link_to'] : null;
        $prefix = trim((string) config('tardis.admin.prefix', 'admin'), '/');

        $items = $related->take($limit)->map(function (mixed $item) use ($labelColumn, $linkTo, $prefix): array {
            $label = data_get($item, $labelColumn);

            if ($label === null || $label === '') {
                $label = data_get($item, 'name') ?? data_get($item, 'id') ?? '';
            }

            return [
                'label' => (string) $label,
                'url' => $linkTo !== null && is_object($item) && method_exists($item, 'getKey')
                    ? url($prefix.'/'.$linkTo.'/'.$item->getKey())
                    : null,
            ];
        })->all();

        return [
            'items' => $items,
            'more' => max(0, $related->count() - $limit),
        ];
    }
}
