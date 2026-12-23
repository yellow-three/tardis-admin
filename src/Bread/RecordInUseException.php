<?php

declare(strict_types=1);

namespace Tardis\Bread;

use RuntimeException;

/**
 * A delete was refused because other records still reference this one through
 * a RESTRICT foreign key. The message is already translated for the user.
 */
class RecordInUseException extends RuntimeException
{
    public static function make(): self
    {
        return new self(__('tardis::bread.delete_in_use'));
    }
}
