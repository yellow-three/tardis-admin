<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use Tardis\Formfields\Formfield;

class ColorField extends Formfield
{
    public static function supportsTranslation(): bool
    {
        return false;
    }

    public function type(): string
    {
        return 'color';
    }

    public function initializesCreateValue(): bool
    {
        return true;
    }

    public function render(): string
    {
        return 'tardis::formfields.color';
    }
}
