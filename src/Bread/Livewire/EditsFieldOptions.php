<?php

declare(strict_types=1);

namespace Tardis\Bread\Livewire;

/**
 * The BREAD builder's field options drawer: choice options, validation rules
 * and the remaining field settings, edited as text and written back into the
 * component's $fieldConfig.
 */
trait EditsFieldOptions
{
    /** Field definition keys the drawer and field table already control. */
    protected const DRAWER_CONTROLLED_KEYS = [
        'name', 'type', 'label', 'required', 'browse', 'read', 'edit', 'add',
        'validation', 'help', 'placeholder', 'default', 'strip_tags',
        'display_length', 'options', 'searchable',
    ];

    /** Field types whose options are edited as value:Label lines. */
    protected const OPTION_TYPES = ['select', 'radio', 'select_multiple', 'checkbox'];

    /**
     * Field name whose options are shown in the slide-in drawer.
     */
    public ?string $drawerField = null;

    /** Options textarea content for the open drawer (value:Label lines). */
    public string $optionsText = '';

    /** Validation rules textarea content for the open drawer (one rule per line). */
    public string $rulesText = '';

    /** JSON object textarea content for the remaining field definition keys. */
    public string $moreSettingsJson = '{}';

    public function openFieldOptions(string $key): void
    {
        if (! isset($this->fieldConfig[$key])) {
            return;
        }

        $this->drawerField = $key;
        $field = (array) $this->fieldConfig[$key];

        $this->optionsText = $this->serializeOptions((array) ($field['options'] ?? []));
        $this->rulesText = implode("\n", array_map('strval', (array) ($field['validation'] ?? [])));
        $this->moreSettingsJson = $this->encodeMoreSettings($field);

        $this->resetErrorBag(['optionsText', 'rulesText', 'moreSettingsJson']);
        $this->dispatch('toggle-slide-in', open: true);
    }

    public function updatedOptionsText(): void
    {
        $key = $this->drawerField;

        if ($key === null || ! isset($this->fieldConfig[$key])) {
            return;
        }

        if (! in_array($this->fieldConfig[$key]['type'] ?? null, self::OPTION_TYPES, true)) {
            return;
        }

        $this->fieldConfig[$key]['options'] = $this->parseOptionsText($this->optionsText);
    }

    public function updatedRulesText(): void
    {
        $key = $this->drawerField;

        if ($key === null || ! isset($this->fieldConfig[$key])) {
            return;
        }

        $rules = [];

        foreach (preg_split('/\r\n|\r|\n/', $this->rulesText) ?: [] as $line) {
            $line = trim($line);

            if ($line !== '') {
                $rules[] = $line;
            }
        }

        $this->fieldConfig[$key]['validation'] = $rules;
    }

    public function updatedMoreSettingsJson(): void
    {
        $key = $this->drawerField;

        if ($key === null || ! isset($this->fieldConfig[$key])) {
            return;
        }

        $json = trim($this->moreSettingsJson);

        if ($json === '') {
            $json = '{}';
        }

        try {
            $decoded = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $this->addError('moreSettingsJson', __('tardis::builder.invalid_json_object'));

            return;
        }

        if (! $decoded instanceof \stdClass) {
            $this->addError('moreSettingsJson', __('tardis::builder.invalid_json_object'));

            return;
        }

        $extras = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        unset($extras['name'], $extras['type']);

        $this->resetErrorBag('moreSettingsJson');
        $this->fieldConfig[$key] = $this->mergeMoreSettings((array) $this->fieldConfig[$key], (array) $extras);
    }

    public function hasValidationRule(string $key, string $rule): bool
    {
        $rules = array_map('strval', (array) ($this->fieldConfig[$key]['validation'] ?? []));

        if ($rule === 'max') {
            foreach ($rules as $existing) {
                if ($existing === 'max' || str_starts_with($existing, 'max:')) {
                    return true;
                }
            }

            return false;
        }

        return in_array($rule, $rules, true);
    }

    public function toggleValidationRule(string $key, string $rule): void
    {
        if (! isset($this->fieldConfig[$key])) {
            return;
        }

        $rules = array_values(array_map('strval', (array) ($this->fieldConfig[$key]['validation'] ?? [])));

        if ($rule === 'max') {
            $hasMax = false;
            foreach ($rules as $existing) {
                if ($existing === 'max' || str_starts_with($existing, 'max:')) {
                    $hasMax = true;
                    break;
                }
            }

            if ($hasMax) {
                $rules = array_values(array_filter(
                    $rules,
                    fn (string $existing) => $existing !== 'max' && ! str_starts_with($existing, 'max:')
                ));
            } else {
                $rules[] = 'max:255';
            }
        } elseif (in_array($rule, $rules, true)) {
            $rules = array_values(array_filter($rules, fn (string $existing) => $existing !== $rule));
        } else {
            $rules[] = $rule;
        }

        $this->fieldConfig[$key]['validation'] = $rules;

        if ($this->drawerField === $key) {
            $this->rulesText = implode("\n", $rules);
        }
    }

    /**
     * @param  array<int|string, mixed>  $options
     */
    protected function serializeOptions(array $options): string
    {
        $lines = [];

        foreach ($options as $value => $label) {
            $value = (string) $value;
            $label = is_scalar($label) ? (string) $label : (string) json_encode($label, JSON_UNESCAPED_UNICODE);

            $lines[] = ($value === $label || $value === '') ? $label : $value.':'.$label;
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function parseOptionsText(string $text): array
    {
        $options = [];

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $position = strpos($line, ':');

            if ($position === false) {
                $options[$line] = $line;

                continue;
            }

            $value = trim(substr($line, 0, $position));
            $label = trim(substr($line, $position + 1));

            if ($value === '') {
                $value = $label;
            }

            if ($label === '') {
                $label = $value;
            }

            // A locale map is shown as JSON; keep it a map when it comes back.
            $decoded = str_starts_with($label, '{') ? json_decode($label, true) : null;

            $options[$value] = is_array($decoded) ? $decoded : $label;
        }

        return $options;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    protected function encodeMoreSettings(array $field): string
    {
        $extras = [];

        foreach ($field as $key => $value) {
            if (! in_array((string) $key, self::DRAWER_CONTROLLED_KEYS, true)) {
                $extras[$key] = $value;
            }
        }

        return (string) json_encode((object) $extras, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Merge the JSON extras back into the field, keeping existing key order
     * and refusing to change name or type.
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $extras
     * @return array<string, mixed>
     */
    protected function mergeMoreSettings(array $field, array $extras): array
    {
        unset($extras['name'], $extras['type']);

        $result = [];

        foreach ($field as $key => $value) {
            if (in_array((string) $key, self::DRAWER_CONTROLLED_KEYS, true)) {
                $result[$key] = $value;
            } elseif (array_key_exists($key, $extras)) {
                $result[$key] = $extras[$key];
            }
        }

        foreach ($extras as $key => $value) {
            if (! array_key_exists($key, $result) && ! in_array((string) $key, self::DRAWER_CONTROLLED_KEYS, true)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}
