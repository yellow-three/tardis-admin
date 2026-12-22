<?php

declare(strict_types=1);

namespace Tardis\Bread;

use Illuminate\Database\QueryException;

/**
 * Tells a foreign key (RESTRICT) refusal apart from other integrity errors
 * such as a NOT NULL violation, which has the same SQLSTATE on SQLite/MySQL.
 */
final class ForeignKeyViolation
{
    public static function is(QueryException $e): bool
    {
        $sqlState = (string) $e->getCode();
        $driverCode = $e->errorInfo[1] ?? null;

        if ($sqlState === '23503') {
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
