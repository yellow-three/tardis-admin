<?php

declare(strict_types=1);

namespace Tardis\Bread;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tardis\Formfields\FormfieldManager;

class ModelReflector
{
    /** Columns tried, in order, as the search/label column. */
    public const LABEL_COLUMNS = ['name', 'title', 'label', 'email', 'slug'];

    public static function analyze(string $modelClass): array
    {
        if (! class_exists($modelClass)) {
            return [];
        }

        $model = new $modelClass;

        return [
            'table' => $model->getTable(),
            'fillable' => $model->getFillable(),
            'dates' => $model->getDates(),
            'casts' => $model->getCasts(),
            'accessors' => self::getAccessors($model),
            'scopes' => self::getScopes($model),
            'relationships' => self::getRelationships($model),
            'softDelete' => self::hasSoftDeletes($model),
            'timestamps' => $model->timestamps,
        ];
    }

    public static function getFields(string $modelClass): array
    {
        $analysis = self::analyze($modelClass);
        $fields = [];
        $schema = self::schemaColumns($modelClass, $analysis['table'] ?? null);

        foreach ($analysis['fillable'] as $field) {
            $column = $schema[$field] ?? null;
            $guessed = self::guessField($field, $analysis['casts'], $column);
            $type = app(FormfieldManager::class)->normalize($guessed['type']);

            $fields[$field] = [
                'name' => $field,
                'type' => $type,
                'label' => Str::headline($field),
                'required' => self::isRequired($column, $type),
                'browse' => true,
                'read' => true,
                'edit' => true,
                'add' => true,
                'validation' => [],
            ];

            if ($guessed['options'] !== []) {
                $fields[$field]['options'] = $guessed['options'];
            }
        }

        return $fields;
    }

    /**
     * Pick a sensible default search column for a table/model.
     *
     * @param  list<string>|null  $columns
     */
    public static function defaultSearchKey(?array $columns = null): string
    {
        foreach (self::LABEL_COLUMNS as $column) {
            if ($columns !== null && in_array($column, $columns, true)) {
                return $column;
            }
        }

        return 'id';
    }

    /**
     * @return array{type: string, options: array<string, string>}
     */
    public static function guessField(string $field, array $casts, ?array $column = null): array
    {
        $castType = self::typeFromCast($field, $casts);
        $columnType = $column ? self::typeFromColumn($column) : ['type' => null, 'options' => []];
        $nameType = self::typeFromName($field);

        if ($castType['type'] !== null) {
            // Cast is authoritative, but keep enum/select options from schema if cast didn't provide.
            if ($castType['options'] === [] && $columnType['options'] !== [] && $castType['type'] === 'select') {
                $castType['options'] = $columnType['options'];
            }

            return $castType;
        }

        // Strong name hints win over a plain string column.
        $strongNameHints = ['password', 'image', 'slug'];
        if (in_array($nameType, $strongNameHints, true)
            && ($columnType['type'] === null || $columnType['type'] === 'text')) {
            return ['type' => $nameType, 'options' => []];
        }

        if ($columnType['type'] !== null) {
            // Name hint can refine a generic string column.
            if ($columnType['type'] === 'text' && $nameType !== 'text') {
                return ['type' => $nameType, 'options' => []];
            }

            return $columnType;
        }

        return ['type' => $nameType, 'options' => []];
    }

    /**
     * @return array{type: ?string, options: array<string, string>}
     */
    protected static function typeFromCast(string $field, array $casts): array
    {
        if (! array_key_exists($field, $casts)) {
            return ['type' => null, 'options' => []];
        }

        $cast = $casts[$field];

        if (is_string($cast) && class_exists($cast) && is_subclass_of($cast, \BackedEnum::class)) {
            $options = [];
            foreach ($cast::cases() as $case) {
                $options[(string) $case->value] = Str::headline($case->name);
            }

            return ['type' => 'select', 'options' => $options];
        }

        $castString = strtolower(trim((string) $cast));
        $base = trim((string) strtok($castString, ':'));

        // encrypted:array, encrypted:collection, encrypted:object, encrypted:json
        if ($base === 'encrypted') {
            $inner = trim((string) substr($castString, strlen('encrypted:')));
            $base = $inner !== '' ? $inner : 'text';
        }

        return ['type' => match ($base) {
            'bool', 'boolean' => 'toggle',
            'int', 'integer', 'real', 'float', 'double', 'decimal' => 'number',
            'date', 'immutable_date' => 'date',
            'datetime', 'immutable_datetime', 'custom_datetime', 'timestamp' => 'datetime',
            'array', 'json', 'collection', 'object', 'asarrayobject', 'ascollection' => 'simple_array',
            default => null,
        }, 'options' => []];
    }

    /**
     * @param  array<string, mixed>  $column
     * @return array{type: ?string, options: array<string, string>}
     */
    protected static function typeFromColumn(array $column): array
    {
        $type = strtolower((string) ($column['type_name'] ?? $column['type'] ?? ''));
        $full = strtolower((string) ($column['type'] ?? ''));

        if (str_contains($full, 'tinyint(1)') || $type === 'boolean' || $type === 'bool') {
            return ['type' => 'toggle', 'options' => []];
        }

        if (str_starts_with($full, 'enum(') || $type === 'enum') {
            $options = [];
            if (preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $full, $matches)) {
                foreach ($matches[1] as $value) {
                    $value = stripcslashes($value);
                    $options[$value] = Str::headline(str_replace(['_', '-'], ' ', $value));
                }
            }

            return ['type' => 'select', 'options' => $options];
        }

        // Some drivers expose enum values differently; fall back to parsing the raw type string.
        if (str_contains($full, 'enum') && preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $full, $matches)) {
            $options = [];
            foreach ($matches[1] as $value) {
                $value = stripcslashes($value);
                $options[$value] = Str::headline(str_replace(['_', '-'], ' ', $value));
            }
            if ($options !== []) {
                return ['type' => 'select', 'options' => $options];
            }
        }

        $mapped = match (true) {
            in_array($type, ['int', 'integer', 'tinyint', 'smallint', 'mediumint', 'bigint', 'decimal', 'numeric', 'float', 'double', 'real'], true) => 'number',
            $type === 'json' || $type === 'jsonb' => 'simple_array',
            $type === 'date' => 'date',
            in_array($type, ['datetime', 'datetimetz', 'timestamp', 'timestamptz'], true) => 'datetime',
            $type === 'time' || $type === 'timetz' => 'time',
            in_array($type, ['text', 'longtext', 'mediumtext', 'tinytext'], true) => 'textarea',
            in_array($type, ['varchar', 'char', 'string', 'character varying', 'character'], true) => 'text',
            default => null,
        };

        // MySQL reports integer types as type_name 'int'/'bigint' etc; PostgreSQL uses 'int4','int8'...
        if ($mapped === null && preg_match('/^(int|bigint|smallint|mediumint|float|double|decimal|numeric)/', $type)) {
            $mapped = 'number';
        }

        return ['type' => $mapped, 'options' => []];
    }

    protected static function typeFromName(string $field): string
    {
        if (Str::contains($field, ['_at', '_time'])) {
            return 'datetime';
        }

        if (Str::contains($field, ['_date'])) {
            return 'date';
        }

        if ($field === 'slug' || str_ends_with($field, '_slug')) {
            return 'slug';
        }

        if (Str::contains($field, ['password', 'secret'])) {
            return 'password';
        }

        if (Str::contains($field, ['image', 'avatar', 'photo', 'picture'])) {
            return 'image';
        }

        if (Str::contains($field, ['url', 'link'])) {
            return 'text';
        }

        if (Str::contains($field, ['email'])) {
            return 'text';
        }

        if (Str::contains($field, ['description', 'body', 'content', 'text', 'note'])) {
            return 'textarea';
        }

        if (Str::contains($field, ['is_', 'has_', 'enable'])) {
            return 'toggle';
        }

        return 'text';
    }

    /**
     * @param  array<string, mixed>|null  $column
     */
    protected static function isRequired(?array $column, string $type): bool
    {
        if ($column === null) {
            return false;
        }

        $nullable = (bool) ($column['nullable'] ?? true);
        $hasDefault = array_key_exists('default', $column) && $column['default'] !== null;
        $autoIncrement = (bool) ($column['auto_increment'] ?? false);

        if ($type === 'toggle') {
            return false;
        }

        return ! $nullable && ! $hasDefault && ! $autoIncrement;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function schemaColumns(string $modelClass, ?string $table): array
    {
        if (! class_exists($modelClass) || ! is_string($table) || $table === '') {
            return [];
        }

        try {
            $model = new $modelClass;
            $connection = $model->getConnectionName();
            $schema = Schema::connection($connection);

            if (! $schema->hasTable($table)) {
                return [];
            }

            $columns = $schema->getColumns($table);
        } catch (\Illuminate\Database\QueryException) {
            return [];
        }

        $result = [];
        foreach ($columns as $column) {
            $name = (string) ($column['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $result[$name] = $column;
        }

        return $result;
    }

    protected static function getAccessors(Model $model): array
    {
        $accessors = [];

        foreach (class_parents($model) as $parent) {
            $methods = get_class_methods($parent);
            foreach ($methods as $method) {
                if (str_starts_with($method, 'get') && str_ends_with($method, 'Attribute')) {
                    $name = lcfirst(substr($method, 3, -9));
                    $accessors[] = $name;
                }
            }
        }

        $methods = get_class_methods($model);
        foreach ($methods as $method) {
            if (str_starts_with($method, 'get') && str_ends_with($method, 'Attribute')) {
                $name = lcfirst(substr($method, 3, -9));
                if (! in_array($name, $accessors)) {
                    $accessors[] = $name;
                }
            }
        }

        return $accessors;
    }

    protected static function getScopes(Model $model): array
    {
        $scopes = [];
        $methods = get_class_methods($model);

        foreach ($methods as $method) {
            if (str_starts_with($method, 'scope') && strlen($method) > 5) {
                $scopes[] = lcfirst(substr($method, 5));
            }
        }

        return $scopes;
    }

    public static function getRelationships(Model $model): array
    {
        $relationships = [];
        $methods = get_class_methods($model);

        $relationTypes = ['hasMany', 'belongsTo', 'belongsToMany', 'hasOne', 'morphMany', 'morphTo', 'hasManyThrough'];

        // Eloquent's base Model method names. Relationship detection must
        // never invoke these, even if the user's model overrides them:
        // Model::unsetConnectionResolver() (static, 0 args) would null the
        // global connection resolver mid-request, and save()/push()/delete()
        // would mutate or destroy the fresh instance being introspected.
        $modelMethodNames = self::baseModelMethodNames();

        foreach ($methods as $method) {
            $return = null;
            try {
                $reflection = new \ReflectionMethod($model, $method);

                if ($reflection->getNumberOfParameters() !== 0) {
                    continue;
                }
                if ($reflection->isStatic()) {
                    continue;
                }
                if (isset($modelMethodNames[$method])) {
                    continue;
                }
                $declaring = $reflection->getDeclaringClass()->getName();

                if ($declaring === Model::class || (str_starts_with($declaring, 'Illuminate\\') && ! str_contains($declaring, '@anonymous'))) {
                    continue;
                }
                if (! self::looksLikeRelation($reflection)) {
                    continue;
                }

                $return = $reflection->invoke($model);
            } catch (\Throwable) {
                continue;
            }

            if ($return instanceof Relation) {
                $type = class_basename($return);
                $related = $return->getRelated();

                $relationships[$method] = [
                    'type' => lcfirst($type),
                    'model' => get_class($related),
                    'foreign_key' => $return instanceof BelongsTo
                        ? $return->getForeignKeyName()
                        : null,
                ];
            }
        }

        return $relationships;
    }

    /**
     * Whether calling this method can only produce a relation.
     *
     * A declared Relation return type is authoritative. Without one, only a
     * method whose own source returns an Eloquent relation call is invoked:
     * calling arbitrary zero-argument public methods would run side effects
     * such as a bulk update or delete during relation discovery.
     */
    protected static function looksLikeRelation(\ReflectionMethod $method): bool
    {
        $type = $method->getReturnType();

        if ($type !== null) {
            $types = $type instanceof \ReflectionUnionType || $type instanceof \ReflectionIntersectionType
                ? $type->getTypes()
                : [$type];

            foreach ($types as $candidate) {
                if ($candidate instanceof \ReflectionNamedType
                    && ! $candidate->isBuiltin()
                    && is_a($candidate->getName(), Relation::class, true)) {
                    return true;
                }
            }

            return false;
        }

        $file = $method->getFileName();

        if (! is_string($file) || ! is_readable($file)) {
            return false;
        }

        $lines = file($file);

        if ($lines === false) {
            return false;
        }

        $source = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

        return preg_match(
            '/return\s+[^;]*->\s*(?:hasMany|hasOne|belongsTo|belongsToMany|hasManyThrough|hasOneThrough|morphMany|morphOne|morphTo|morphToMany|morphedByMany)\s*\(/s',
            $source,
        ) === 1;
    }

    /**
     * Public method names declared by Eloquent's base Model (including trait
     * methods). Used to protect relationship detection from ever invoking
     * framework methods that mutate state or the global connection resolver.
     */
    protected static function baseModelMethodNames(): array
    {
        static $names = null;

        if ($names === null) {
            $names = array_flip(get_class_methods(Model::class));
        }

        return $names;
    }

    protected static function hasSoftDeletes(Model $model): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($model));
    }

    /**
     * Backwards-compatible wrapper.
     */
    protected static function guessFieldType(string $field, array $casts): string
    {
        return self::guessField($field, $casts)['type'];
    }
}
