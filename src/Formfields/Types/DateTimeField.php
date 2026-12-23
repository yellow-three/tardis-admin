<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Tardis\Formfields\Concerns\ParsesDates;
use Tardis\Formfields\Formfield;

class DateTimeField extends Formfield
{
    use ParsesDates;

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

    public function add(mixed $value): mixed
    {
        return $this->edit($value);
    }

    public function edit(mixed $value): mixed
    {
        return $this->formatTemporal($value, fn (DateTimeInterface $date): string => $this->formatValue($date));
    }

    protected function formatValue(DateTimeInterface $value): string
    {
        if (! $this->withTime) {
            return $value->format('Y-m-d');
        }

        return ((int) $value->format('s') === 0)
            ? $value->format('Y-m-d\TH:i')
            : $value->format('Y-m-d\TH:i:s');
    }

    protected function extraViewData(): array
    {
        return [
            'withTime' => $this->withTime,
        ];
    }

    public function browse(mixed $value): mixed
    {
        return $this->formatTemporal($value, fn (DateTimeInterface $date): string => Carbon::instance($date)
            ->setTimezone((string) config('app.timezone', 'UTC'))
            ->format($this->withTime ? 'Y-m-d H:i' : 'Y-m-d'));
    }

    public function read(mixed $value): mixed
    {
        return $this->browse($value);
    }
}
