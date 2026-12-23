<?php

declare(strict_types=1);

namespace Tardis\Formfields\Concerns;

/**
 * Translated Yes/No display for boolean-backed fields.
 */
trait DisplaysBoolean
{
    protected function yesNo(mixed $value): string
    {
        $truthy = is_array($value)
            ? $value !== []
            : filter_var($value, FILTER_VALIDATE_BOOLEAN);

        return $truthy ? __('tardis::bread.yes') : __('tardis::bread.no');
    }
}
