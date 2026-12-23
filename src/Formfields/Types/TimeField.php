<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use Tardis\Formfields\Concerns\FormatsTemporal;
use Tardis\Formfields\Formfield;

class TimeField extends Formfield
{
    use FormatsTemporal;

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

    public function browse(mixed $value): mixed
    {
        return $this->formatTemporal($value, 'H:i');
    }

    public function read(mixed $value): mixed
    {
        return $this->browse($value);
    }
}
