<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Tardis\Formfields\Formfield;

class DateTimeField extends Formfield
{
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
        if (! $this->withTime) {
            return $this->formatDate($value);
        }

        if ($value instanceof DateTimeInterface) {
            return $this->formatDateTime($value);
        }

        if (! is_string($value) || trim($value) === '') {
            return $value;
        }

        try {
            $parsed = Carbon::parse($value);
        } catch (\Throwable) {
            return $value;
        }

        return $this->formatDateTime($parsed);
    }

    protected function formatDate(mixed $value): mixed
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

    protected function formatDateTime(DateTimeInterface $value): string
    {
        $format = ((int) $value->format('s') === 0) ? 'Y-m-d\TH:i' : 'Y-m-d\TH:i:s';

        return $value->format($format);
    }

    protected function extraViewData(): array
    {
        return [
            'withTime' => $this->withTime,
        ];
    }
}
