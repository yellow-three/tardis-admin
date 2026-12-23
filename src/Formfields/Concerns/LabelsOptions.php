<?php

declare(strict_types=1);

namespace Tardis\Formfields\Concerns;

/**
 * Turns stored choice values into the labels of the field's `$options`.
 */
trait LabelsOptions
{
    protected function optionLabels(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->optionLabel($item), $value);
        }

        return $this->optionLabel($value);
    }

    protected function optionLabel(mixed $value): mixed
    {
        if ($value === null || $value === '' || (! is_string($value) && ! is_int($value))) {
            return $value;
        }

        if (array_key_exists($value, $this->options)) {
            return $this->options[$value];
        }

        // "1" and 1 are the same option to HTML; compare them as text.
        foreach ($this->options as $key => $label) {
            if ((string) $key === (string) $value) {
                return $label;
            }
        }

        return $value;
    }
}
