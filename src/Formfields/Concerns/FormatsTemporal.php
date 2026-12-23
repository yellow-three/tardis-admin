<?php

declare(strict_types=1);

namespace Tardis\Formfields\Concerns;

use Carbon\Carbon;
use DateTimeInterface;

/**
 * Shared display formatting for the date, datetime and time fields: stored
 * Carbon instances and Eloquent's ISO strings both become a readable value in
 * the application timezone.
 */
trait FormatsTemporal
{
    protected function formatTemporal(mixed $value, string $format, bool $toAppTimezone = false): mixed
    {
        if ($value === null || $value === '') {
            return $value;
        }

        try {
            $date = $value instanceof DateTimeInterface
                ? Carbon::instance($value)
                : Carbon::parse((string) $value);

            if ($toAppTimezone) {
                $date = $date->setTimezone((string) config('app.timezone', 'UTC'));
            }

            return $date->format($format);
        } catch (\Exception) {
            return $value;
        }
    }
}
