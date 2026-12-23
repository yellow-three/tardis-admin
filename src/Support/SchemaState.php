<?php

declare(strict_types=1);

namespace Tardis\Support;

use Illuminate\Support\Facades\Schema;

/**
 * The tables that exist in a connection, read once per request.
 *
 * Panels probe several Tardis tables on every request (role tables, 2FA,
 * notifications); this answers those probes from a single table listing
 * instead of one information_schema query each. It is scoped to the request,
 * so a worker sees a fresh listing, and it forgets itself when migrations run.
 */
class SchemaState
{
    /** @var array<string, list<string>> */
    protected array $tables = [];

    /** @var array<string, array<string, string>> connection|table => [column => type] */
    protected array $columns = [];

    /** The declared type of a column, or null when the table or column does not exist. */
    public function columnType(string $table, string $column, ?string $connection = null): ?string
    {
        $key = ($connection ?? (string) config('database.default')).'|'.$table;

        if (! array_key_exists($key, $this->columns)) {
            try {
                $schema = Schema::connection($connection);
                $types = [];

                foreach ($schema->getColumns($table) as $definition) {
                    $name = (string) ($definition['name'] ?? '');
                    $types[$name] = strtolower((string) ($definition['type_name'] ?? $definition['type'] ?? ''));
                }

                $this->columns[$key] = $types;
            } catch (\Throwable) {
                return null;
            }
        }

        return $this->columns[$key][$column] ?? null;
    }

    public function hasTable(string $table, ?string $connection = null): bool
    {
        $key = $connection ?? (string) config('database.default');

        if (! array_key_exists($key, $this->tables)) {
            $schema = Schema::connection($connection);

            // Without a schema MySQL lists the tables of every database the
            // user can see, so another application's table would count as ours.
            $this->tables[$key] = array_values($schema->getTableListing($schema->getCurrentSchemaListing(), schemaQualified: false));
        }

        $prefix = Schema::connection($connection)->getConnection()->getTablePrefix();

        return in_array($prefix.$table, $this->tables[$key], true);
    }

    /** Forget the cached listing (after migrations, or for tests that create tables). */
    public function forget(?string $connection = null): void
    {
        if ($connection === null) {
            $this->tables = [];
            $this->columns = [];

            return;
        }

        unset($this->tables[$connection]);

        foreach (array_keys($this->columns) as $key) {
            if (str_starts_with((string) $key, $connection.'|')) {
                unset($this->columns[$key]);
            }
        }
    }
}
