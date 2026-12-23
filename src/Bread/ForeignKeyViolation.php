<?php

declare(strict_types=1);

namespace Tardis\Bread;

use Illuminate\Database\QueryException;

/**
 * Tells a foreign key (RESTRICT) refusal apart from other integrity errors
 * such as a NOT NULL violation, which has the same SQLSTATE on SQLite/MySQL,
 * and turns it into the user-facing RecordInUseException in one place.
 */
final class ForeignKeyViolation
{
    /**
     * Run a delete; a RESTRICT foreign key refusal becomes a RecordInUseException
     * and every other error is rethrown unchanged.
     *
     * @template T
     *
     * @param  callable(): T  $delete
     * @return T
     */
    public static function guard(callable $delete): mixed
    {
        try {
            return $delete();
        } catch (\Throwable $e) {
            if ($e instanceof QueryException && self::is($e)) {
                throw RecordInUseException::make();
            }

            throw $e;
        }
    }

    public static function is(QueryException $e): bool
    {
        $sqlState = (string) $e->getCode();
        $driverCode = $e->errorInfo[1] ?? null;

        // PostgreSQL: 23503 foreign key violation, 23001 restrict violation.
        if (in_array($sqlState, ['23503', '23001'], true)) {
            return true;
        }

        // MySQL/MariaDB: 1451 parent row referenced, 1452 child row missing.
        if (in_array($driverCode, [1451, 1452], true)) {
            return true;
        }

        if ($sqlState !== '23000') {
            return false;
        }

        return stripos($e->getMessage(), 'foreign key') !== false;
    }
}
