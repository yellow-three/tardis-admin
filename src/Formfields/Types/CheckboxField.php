<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use Tardis\Formfields\Concerns\DisplaysBoolean;
use Tardis\Formfields\Concerns\LabelsOptions;
use Tardis\Formfields\Formfield;

class CheckboxField extends Formfield
{
    use DisplaysBoolean;
    use LabelsOptions;

    protected array $configurable = ['options'];

    public array $options = [];

    public function options(array $options = []): self
    {
        $this->options = $options;

        return $this;
    }

    public function add(mixed $value): mixed
    {
        if ($this->options !== []) {
            return $this->normalizeOptionsValue($value);
        }

        return $value;
    }

    public function edit(mixed $value): mixed
    {
        if ($this->options !== []) {
            return $this->normalizeOptionsValue($value);
        }

        return $value;
    }

    public function store(mixed $value): mixed
    {
        if ($this->options !== []) {
            $values = $this->normalizeOptionsValue($value);

            return $values === [] ? null : $values;
        }

        return $this->transform($value);
    }

    /**
     * @return array<int, string>
     */
    protected function normalizeOptionsValue(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_map('strval', array_filter($value, fn ($item) => $item !== null && $item !== '' && ! is_bool($item))));
        }

        if ($value === null || $value === '' || is_bool($value)) {
            return [];
        }

        return [(string) $value];
    }

    public static function supportsTranslation(): bool
    {
        return false;
    }

    public function type(): string
    {
        return 'checkbox';
    }

    public function render(): string
    {
        return 'tardis::formfields.checkbox';
    }

    protected function extraViewData(): array
    {
        return [
            'options' => $this->options,
        ];
    }

    public function browse(mixed $value): mixed
    {
        if ($this->options === []) {
            return $this->yesNo($value);
        }

        return $this->optionLabels($value);
    }

    public function read(mixed $value): mixed
    {
        return $this->browse($value);
    }
}
