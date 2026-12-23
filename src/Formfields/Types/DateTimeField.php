<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use Tardis\Formfields\Concerns\FormatsTemporal;
use Tardis\Formfields\Formfield;

class DateTimeField extends Formfield
{
    use FormatsTemporal;

    protected array $configurable = ['with_time' => 'withTime'];

    public bool $withTime = true;

    public function withTime(bool $withTime = true): self
    {
        $this->withTime = $withTime;

        return $this;
    }

    public static function supportsTranslation(): bool
    {
        return false;
    }

    public function type(): string
    {
        return 'datetime';
    }

    public function render(): string
    {
        return 'tardis::formfields.datetime';
    }

    protected function extraViewData(): array
    {
        return [
            'withTime' => $this->withTime,
        ];
    }

    public function browse(mixed $value): mixed
    {
        return $this->formatTemporal($value, $this->withTime ? 'Y-m-d H:i' : 'Y-m-d', true);
    }

    public function read(mixed $value): mixed
    {
        return $this->browse($value);
    }
}
