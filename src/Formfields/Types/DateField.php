<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use DateTimeInterface;
use Tardis\Formfields\Concerns\ParsesDates;
use Tardis\Formfields\Formfield;

class DateField extends Formfield
{
    use ParsesDates;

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

    public function browse(mixed $value): mixed
    {
        return $this->formatTemporal($value, static fn (DateTimeInterface $date): string => $date->format('Y-m-d'));
    }

    public function read(mixed $value): mixed
    {
        return $this->browse($value);
    }

    public function add(mixed $value): mixed
    {
        return $this->edit($value);
    }

    public function edit(mixed $value): mixed
    {
        return $this->browse($value);
    }
}
