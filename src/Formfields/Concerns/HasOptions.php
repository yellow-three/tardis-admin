<?php

declare(strict_types=1);

namespace Tardis\Formfields\Concerns;

use Tardis\Bread\FieldOptions;

/**
 * The shared behaviour of the fields whose value is one of a fixed list of
 * choices (select, select_multiple, radio): a plain `options` array, and a
 * display value that becomes its label when the options came from the BREAD
 * model's {field}List() method.
 */
trait HasOptions
{
    /** @var array<int|string, mixed> */
    public array $options = [];

    /** Whether the options were resolved from the BREAD model. */
    public bool $optionsFromModel = false;

    /**
     * Get the options, or set them when an argument is given.
     *
     * @param  array<int|string, mixed>  $options
     * @return array<int|string, mixed>|static
     */
    public function options(array $options = []): array|static
    {
        if (func_num_args() === 0) {
            return $this->options;
        }

        $this->options = $options;

        return $this;
    }

    public function configure(array $definition): void
    {
        parent::configure($definition);

        $this->optionsFromModel = FieldOptions::fromModel($definition);
    }

    /**
     * A stored value is shown as the label of its option when the list came
     * from the model. An unknown value stays as it is: the cell never hides a
     * value because the method stopped returning it.
     */
    public function browse(mixed $value): mixed
    {
        return $this->optionLabels($value);
    }

    public function read(mixed $value): mixed
    {
        return $this->browse($value);
    }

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
