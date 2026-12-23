<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use Tardis\Formfields\Concerns\FormatsTemporal;
use Tardis\Formfields\Formfield;

class DateField extends Formfield
{
    use FormatsTemporal;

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
        return $this->formatTemporal($value, 'Y-m-d');
    }

    public function read(mixed $value): mixed
    {
        return $this->browse($value);
    }
}
