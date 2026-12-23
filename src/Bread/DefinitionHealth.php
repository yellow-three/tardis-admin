<?php

declare(strict_types=1);

namespace Tardis\Bread;

use Illuminate\Support\Facades\Schema;
use Tardis\Formfields\Formfield;
use Tardis\Formfields\FormfieldManager;

/**
 * Does a BREAD definition still match its table? A field whose column was
 * dropped or renamed breaks the list (an unknown column in the query) or
 * silently writes nothing, so tardis:doctor and the builder point it out.
 */
final class DefinitionHealth
{
    /** Field types that read a relation, not a column of their own. */
    private const NO_COLUMN = ['has_one', 'has_many', 'belongs_to_many'];

    /**
     * Fields, and the order and search keys, that name a column the table
     * does not have. A field with an "accessor", or one the forms never write
     * (add and edit false, like a model accessor), is left out.
     *
     * @param  array<string, mixed>|BreadDefinition  $definition
     * @param  list<string>|null  $columns  the table's columns; read from the model when null
     * @return list<string>
     */
    public static function missingColumns(array|BreadDefinition $definition, ?array $columns = null): array
    {
        $data = $definition instanceof BreadDefinition ? $definition->toArray() : $definition;
        $columns ??= self::columns((string) ($data['model'] ?? ''));

        if ($columns === null) {
            return [];
        }

        $wanted = [];

        foreach ((array) ($data['fields'] ?? []) as $field) {
            $name = (string) ($field['name'] ?? '');
            $writes = (bool) ($field['add'] ?? true) || (bool) ($field['edit'] ?? true);

            if ($name === '' || in_array($field['type'] ?? '', self::NO_COLUMN, true) || ! empty($field['accessor']) || ! $writes) {
                continue;
            }

            $wanted[] = $name;
        }

        foreach (['order_column', 'search_key', 'order_display_column'] as $key) {
            if (! empty($data[$key]) && is_string($data[$key])) {
                $wanted[] = $data[$key];
            }
        }

        return array_values(array_unique(array_diff($wanted, $columns)));
    }

    /**
     * Fields marked translatable whose type cannot hold a locale map. The key
     * is ignored at runtime (BreadDefinition::toDisplayArray() drops it, the
     * field behaves as plain), so nothing breaks — this reports the leftover
     * so the administrator can remove it from the definition.
     *
     * @param  array<string, mixed>|BreadDefinition  $definition
     * @return list<string> the offending field names
     */
    public static function unsupportedTranslatableFields(array|BreadDefinition $definition): array
    {
        $data = $definition instanceof BreadDefinition ? $definition->toArray() : $definition;

        $offending = [];

        foreach ((array) ($data['fields'] ?? []) as $field) {
            if (! is_array($field) || empty($field['translatable'])) {
                continue;
            }

            $class = app(FormfieldManager::class)->resolveType((string) ($field['type'] ?? ''));

            if (is_string($class) && is_a($class, Formfield::class, true) && ! $class::supportsTranslation()) {
                $offending[] = (string) ($field['name'] ?? '');
            }
        }

        return array_values(array_filter($offending, fn (string $name): bool => $name !== ''));
    }

    /**
     * Fields whose validation contains a bare rule that needs a parameter
     * (max, unique without table, etc.). These would crash validation at runtime.
     *
     * @param  array<string, mixed>|BreadDefinition  $definition
     * @return list<string>
     */
    public static function invalidValidationRules(array|BreadDefinition $definition): array
    {
        $data = $definition instanceof BreadDefinition ? $definition->toArray() : $definition;
        $bad = [];

        foreach ((array) ($data['fields'] ?? []) as $field) {
            if (! is_array($field)) {
                continue;
            }

            self::collectInvalidRules($bad, $field, ['validation', 'validation_add', 'validation_edit', 'element_validation'], (string) ($field['name'] ?? ''));

            foreach (($field['fields'] ?? []) as $subfield) {
                if (! is_array($subfield)) {
                    continue;
                }

                self::collectInvalidRules($bad, $subfield, ['validation', 'validation_add', 'validation_edit'], (string) ($subfield['name'] ?? ($field['name'] ?? '')));
            }
        }

        return array_values(array_unique($bad));
    }

    /**
     * @param  list<string>  $bad
     * @param  array<string, mixed>  $source
     * @param  list<string>  $keys
     */
    private static function collectInvalidRules(array &$bad, array $source, array $keys, string $name): void
    {
        foreach ($keys as $key) {
            foreach (FieldValidationRules::splitRules($source[$key] ?? []) as $rule) {
                $parsed = FieldValidationRules::parseRule($rule);

                if (self::isInvalidRule($parsed)) {
                    $bad[] = $name.': '.$parsed['name'];
                }
            }
        }
    }

    /**
     * @param  array{name: string, has_parameter: bool, parameters: string|null}  $parsed
     */
    private static function isInvalidRule(array $parsed): bool
    {
        if ($parsed['name'] === 'unique') {
            return ! $parsed['has_parameter'];
        }

        return ! $parsed['has_parameter'] && in_array($parsed['name'], FieldValidationRules::RULES_REQUIRING_PARAMETER, true);
    }

    /**
     * The columns of a model's table, or null when there is no model or no
     * table to compare with.
     *
     * @return list<string>|null
     */
    public static function columns(string $model): ?array
    {
        if (! BreadDefinition::isModelClass($model)) {
            return null;
        }

        $instance = new $model;
        $schema = Schema::connection($instance->getConnectionName());

        if (! $schema->hasTable($instance->getTable())) {
            return null;
        }

        return $schema->getColumnListing($instance->getTable());
    }
}
