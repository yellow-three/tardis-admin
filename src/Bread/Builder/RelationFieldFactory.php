<?php

declare(strict_types=1);

namespace Tardis\Bread\Builder;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tardis\Bread\BreadDefinition;
use Tardis\Bread\ModelReflector;

/**
 * Turns a relationship the builder detected on a model (ModelReflector) into
 * the field definition that puts it on the form.
 */
final class RelationFieldFactory
{
    /** Eloquent relation (as detected) => Tardis field type. */
    private const TYPES = [
        'belongsTo' => 'belongs_to',
        'hasOne' => 'has_one',
        'belongsToMany' => 'belongs_to_many',
        'hasMany' => 'has_many',
    ];

    /** Field type of a related record's column => input of the row editor. */
    private const ROW_TYPES = [
        'text' => 'text',
        'email' => 'text',
        'url' => 'text',
        'slug' => 'text',
        'number' => 'number',
        'textarea' => 'textarea',
        'select' => 'select',
    ];

    /** Columns tried, in order, as the label of a related record. */
    public const LABEL_COLUMNS = ['name', 'title', 'label', 'email', 'slug', 'author', 'subject', 'code'];

    public static function supports(string $relationType): bool
    {
        return isset(self::TYPES[$relationType]);
    }

    /**
     * @param  array<string, mixed>  $detected  ['type' => 'belongsTo', 'model' => ..., 'foreign_key' => ...]
     * @param  array<string, array<string, mixed>>  $fields  the builder's field config, keyed by name
     * @return array<string, mixed>|null
     */
    public static function fromDetected(string $relation, array $detected, array $fields): ?array
    {
        $type = self::TYPES[$detected['type'] ?? ''] ?? null;
        $model = (string) ($detected['model'] ?? '');

        if ($type === null || ! BreadDefinition::isModelClass($model)) {
            return null;
        }

        $name = $type === 'belongs_to' ? (string) ($detected['foreign_key'] ?? '') : $relation;

        if ($name === '') {
            return null;
        }

        $existing = $fields[$name] ?? [];
        $listed = in_array($type, ['belongs_to', 'belongs_to_many'], true);

        $existingLabel = $existing['label'] ?? null;
        $automatic = Str::headline($name);
        $label = is_string($existingLabel) && $existingLabel !== '' && $existingLabel !== $automatic
            ? $existingLabel
            : Str::headline($relation);

        return [
            'name' => $name,
            'type' => $type,
            'label' => $label,
            'required' => $existing['required'] ?? false,
            'browse' => $existing['browse'] ?? $listed,
            'read' => $existing['read'] ?? true,
            'edit' => $existing['edit'] ?? true,
            'add' => $existing['add'] ?? true,
            'validation' => $existing['validation'] ?? [],
            'relation' => $relation,
            'model' => $model,
            'label_column' => $existing['label_column'] ?? self::labelColumn($model),
            ...($type === 'has_many' ? [
                'fields' => ($existing['fields'] ?? []) ?: self::childFields($model, (string) ($detected['foreign_key'] ?? '')),
            ] : []),
        ];
    }

    /**
     * The columns of a related record a row on the form can edit: fillable,
     * not hidden, of a type the row editor has an input for. The link to the
     * parent is filled in on save, and a bare id of another record is only
     * offered when the table cannot do without it.
     *
     * @param  class-string<Model>  $model
     * @return list<array<string, mixed>>
     */
    private static function childFields(string $model, string $foreignKey): array
    {
        $hidden = (new $model)->getHidden();
        $columns = ModelReflector::schemaColumns($model, (new $model)->getTable());
        $fields = [];

        foreach (ModelReflector::getFields($model) as $name => $field) {
            $type = self::ROW_TYPES[$field['type']] ?? null;

            if ($type === null || $name === $foreignKey || ($columns !== [] && ! isset($columns[$name])) || in_array($name, $hidden, true)
                || (str_ends_with((string) $name, '_id') && ! $field['required'])) {
                continue;
            }

            $fields[] = array_filter([
                'name' => $name,
                'type' => $type,
                'label' => $field['label'],
                'required' => $field['required'],
                'options' => $field['options'] ?? [],
            ]);
        }

        return $fields;
    }

    /**
     * Whether a has_many field is on the form without the columns of its rows,
     * as one saved before the builder listed them.
     *
     * @param  array<string, array<string, mixed>>  $fields
     */
    public static function lacksChildFields(string $relation, array $fields): bool
    {
        $field = $fields[$relation] ?? [];

        return ($field['type'] ?? null) === 'has_many' && empty($field['fields']);
    }

    /**
     * @param  array<string, mixed>  $detected
     * @param  array<string, array<string, mixed>>  $fields
     */
    public static function isOnForm(string $relation, array $detected, array $fields): bool
    {
        $type = self::TYPES[$detected['type'] ?? ''] ?? null;

        if ($type === null) {
            return false;
        }

        foreach ($fields as $field) {
            if (($field['type'] ?? null) === $type && ($field['relation'] ?? null) === $relation) {
                return true;
            }
        }

        return false;
    }

    /**
     * The first readable column of the related table, else its key.
     *
     * @param  class-string<Model>  $model
     */
    public static function labelColumn(string $model): string
    {
        $instance = new $model;

        try {
            $columns = Schema::connection($instance->getConnectionName())->getColumnListing($instance->getTable());
        } catch (\Throwable) {
            $columns = [];
        }

        foreach (self::LABEL_COLUMNS as $column) {
            if (in_array($column, $columns, true)) {
                return $column;
            }
        }

        return $instance->getKeyName();
    }
}
