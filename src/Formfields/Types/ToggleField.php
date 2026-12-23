<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use Tardis\Formfields\Concerns\DisplaysBoolean;
use Tardis\Formfields\Formfield;

class ToggleField extends Formfield
{
    use DisplaysBoolean;

    public function transform(mixed $value): mixed
    {
        return (bool) $value;
    }

    public static function supportsTranslation(): bool
    {
        return false;
    }

    public function type(): string
    {
        return 'toggle';
    }

    public function render(): string
    {
        return 'tardis::formfields.toggle';
    }

    public function browse(mixed $value): mixed
    {
        return $this->yesNo($value);
    }

    public function read(mixed $value): mixed
    {
        return $this->browse($value);
    }
}
