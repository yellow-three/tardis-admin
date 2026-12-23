<?php

declare(strict_types=1);

namespace Tardis\Bread\Builder;

use Tardis\Formfields\FormfieldManager;

/** The field types the builder offers, grouped for its type select. */
final class FieldTypeGroups
{
    /**
     * Field type groups for the step 2 type select, including every type
     * registered in FormfieldManager and any current field type not in a
     * standard group (under "Other"), so opening and saving never changes a
     * type silently.
     *
     * @param  array<string, array<string, mixed>>  $fieldConfig
     * @return array<string, list<string>>
     */
    public static function for(array $fieldConfig): array
    {
        $groups = [
            __('tardis::builder.groups.text') => ['text', 'textarea', 'rich_text', 'markdown', 'code_editor', 'slug', 'password', 'color', 'hidden'],
            __('tardis::builder.groups.numbers') => ['number', 'slider', 'coordinates'],
            __('tardis::builder.groups.choice') => ['select', 'select_multiple', 'radio', 'checkbox', 'toggle', 'tags'],
            __('tardis::builder.groups.date_time') => ['date', 'datetime', 'time'],
            __('tardis::builder.groups.file') => ['file', 'image', 'media_picker'],
            __('tardis::builder.groups.structured') => ['repeater', 'simple_array'],
            __('tardis::builder.groups.relations') => ['belongs_to', 'has_one', 'belongs_to_many', 'has_many'],
        ];

        $known = [];

        foreach ($groups as $types) {
            foreach ($types as $type) {
                $known[$type] = true;
            }
        }

        $extra = [];

        foreach (array_keys(app(FormfieldManager::class)->types()) as $type) {
            if (! isset($known[$type]) && ! in_array($type, $extra, true)) {
                $extra[] = $type;
            }
        }

        foreach ($fieldConfig as $field) {
            $type = $field['type'] ?? null;

            if (is_string($type) && $type !== '' && ! isset($known[$type]) && ! in_array($type, $extra, true)) {
                $extra[] = $type;
            }
        }

        if ($extra !== []) {
            $groups[__('tardis::builder.groups.other')] = $extra;
        }

        return $groups;
    }
}
