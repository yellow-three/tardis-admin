<?php

declare(strict_types=1);

namespace Tardis\Formfields\Concerns;

use Tardis\Support\Translation;

/**
 * Rows of declared sub-fields, shared by the types edited as a list of rows:
 * repeater (stored as JSON) and has_many (stored as related records).
 */
trait HasSubfields
{
    /** @var array<int, mixed> Declared sub-fields (definitions or bare names). */
    public array $fields = [];

    /**
     * A blank row in the shape the form expects, for the "add row" control.
     *
     * @return array<string, string>
     */
    public function blankRow(): array
    {
        return array_fill_keys(array_column($this->subfields(), 'name'), '');
    }

    /**
     * The sub-definitions as a renderable list.
     *
     * @return array<int, array{name: string, type: string, label: string, options: array}>
     */
    public function subfields(): array
    {
        $subfields = [];

        foreach ($this->fields as $definition) {
            if (is_string($definition)) {
                $definition = ['name' => $definition, 'type' => 'text'];
            }

            if (! is_array($definition) || empty($definition['name'])) {
                continue;
            }

            $type = (string) ($definition['type'] ?? 'text');

            $subfields[] = [
                'name' => (string) $definition['name'],
                'type' => in_array($type, ['text', 'number', 'textarea', 'select'], true) ? $type : 'text',
                'label' => $this->subfieldLabel($definition),
                'options' => (array) ($definition['options'] ?? []),
            ];
        }

        return $subfields;
    }

    /** @param  array<string, mixed>  $definition */
    private function subfieldLabel(array $definition): string
    {
        $label = $definition['label'] ?? null;

        if (is_array($label)) {
            return Translation::label($label);
        }

        return (string) ($label ?? ucfirst(str_replace(['_', '-'], ' ', (string) $definition['name'])));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function rowHasValue(array $row): bool
    {
        foreach ($row as $item) {
            if ($item === null) {
                continue;
            }

            if (is_array($item) ? $item !== [] : $item !== '') {
                return true;
            }
        }

        return false;
    }
}
