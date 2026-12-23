<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use Tardis\Formfields\Concerns\DisplaysBoolean;
use Tardis\Formfields\Formfield;

class CheckboxField extends Formfield
{
    use DisplaysBoolean;

    protected array $configurable = ['options'];

    public array $options = [];

    public function options(array $options = []): self
    {
        $this->options = $options;

        return $this;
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

        $label = function (mixed $item): mixed {
            if ($item === null || $item === '' || (! is_string($item) && ! is_int($item))) {
                return $item;
            }

            if (array_key_exists($item, $this->options)) {
                return $this->options[$item];
            }

            foreach ($this->options as $key => $optionLabel) {
                if ((string) $key === (string) $item) {
                    return $optionLabel;
                }
            }

            return $item;
        };

        return is_array($value) ? array_map($label, $value) : $label($value);
    }

    public function read(mixed $value): mixed
    {
        return $this->browse($value);
    }
}
