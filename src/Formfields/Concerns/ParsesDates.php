<?php

declare(strict_types=1);

namespace Tardis\Formfields\Concerns;

use DateTimeInterface;
use Illuminate\Support\Carbon;

trait ParsesDates
{
    /**
     * Format a date/time value for a form control. A value that cannot be
     * parsed is returned untouched so the control shows what was stored.
     */
    protected function formatTemporal(mixed $value, callable $formatter): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $formatter($value);
        }

        if (! is_string($value) || trim($value) === '') {
            return $value;
        }

        try {
            return $formatter(Carbon::parse($value));
        } catch (\Throwable) {
            return $value;
        }
    }
}
