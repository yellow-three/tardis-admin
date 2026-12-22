<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Tardis\Formfields\Formfield;

class DateField extends Formfield
{
    public static function supportsTranslation(): bool
    {
        return false;
    }

    public function type(): string
    {
        return 'date';
    }

    public function render(): string
    {
        return 'tardis::formfields.date';
    }

    public function add(mixed $value): mixed
    {
        return $this->edit($value);
    }

    public function edit(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (! is_string($value) || trim($value) === '') {
            return $value;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return $value;
        }
    }
}
