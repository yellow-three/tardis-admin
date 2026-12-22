<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Tardis\Formfields\Formfield;

class TimeField extends Formfield
{
    public static function supportsTranslation(): bool
    {
        return false;
    }

    public function type(): string
    {
        return 'time';
    }

    public function render(): string
    {
        return 'tardis::formfields.time';
    }

    public function add(mixed $value): mixed
    {
        return $this->edit($value);
    }

    public function edit(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return ((int) $value->format('s') === 0) ? $value->format('H:i') : $value->format('H:i:s');
        }

        if (! is_string($value) || trim($value) === '') {
            return $value;
        }

        try {
            $parsed = Carbon::parse($value);
        } catch (\Throwable) {
            return $value;
        }

        return ((int) $parsed->format('s') === 0) ? $parsed->format('H:i') : $parsed->format('H:i:s');
    }
}
