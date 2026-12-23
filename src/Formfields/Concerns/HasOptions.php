<?php

declare(strict_types=1);

namespace Tardis\Formfields\Concerns;

use Tardis\Bread\FieldOptions;

/**
 * The shared behaviour of the fields whose value is one of a fixed list of
 * choices (select, select_multiple, radio): a plain `options` array, and a
 * display value that becomes the label of its option.
 */
trait HasOptions
{
    use LabelsOptions;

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
     * A stored value is shown as the label of its option. An unknown value
     * stays as it is: the cell never hides a value because its option was
     * removed.
     */
    public function browse(mixed $value): mixed
    {
        return $this->optionLabels($value);
    }

    public function read(mixed $value): mixed
    {
        return $this->browse($value);
    }
}
