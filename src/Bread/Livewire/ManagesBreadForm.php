<?php

declare(strict_types=1);

namespace Tardis\Bread\Livewire;

use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Computed;
use Tardis\Formfields\Formfield;
use Tardis\Formfields\FormfieldManager;
use Tardis\Formfields\Types\HasManyField;
use Tardis\Formfields\Types\HasOneField;
use Tardis\Support\Translation;

/**
 * State and behaviour shared by the BREAD create and edit forms: translatable
 * tabs, relation search and mapping a stored record back into form values.
 */
trait ManagesBreadForm
{
    /** Field types whose control searches the related records. */
    private const SEARCHABLE_RELATIONS = ['belongs_to', 'has_one', 'belongs_to_many'];

    /** Field types a copy leaves empty: secrets, uploads and records owned by the original. */
    protected const NOT_COPIED = ['password', 'file', 'image', 'multiple_images', 'has_one', 'has_many'];

    public array $form = [];

    public array $relationSearch = [];

    public array $relationResults = [];

    /**
     * The locale a translatable field's control is showing. One locale for the
     * whole page, so switching tabs reveals another language's inputs without
     * discarding what has already been typed into the current one.
     */
    public string $activeLocale = '';

    /**
     * Fill the form from a stored record: relationship keys, has_one current
     * key, has_many rows, translations and each field's edit() hook. A copy
     * (the duplicate action) starts without the record's columns and leaves
     * passwords, uploads and owned relations at their create-time values.
     */
    protected function fillFormFromRecord(Model $record, bool $copy = false): void
    {
        if (! $copy) {
            // Livewire sends public properties to the browser, so only the key and
            // the columns this form edits are kept; anything else on the row stays
            // on the server.
            $this->form = array_intersect_key($record->toArray(), array_flip(array_filter(array_column($this->fields, 'name'))));
        }

        $fieldObjects = collect($this->formfields)->keyBy(fn (Formfield $field) => $field->name);

        foreach ($this->fields as $field) {
            $name = $field['name'] ?? null;
            $type = $field['type'] ?? null;

            if (! $name) {
                continue;
            }

            if ($copy) {
                if (in_array($type, self::NOT_COPIED, true)) {
                    continue;
                }
            } elseif (! $type) {
                continue;
            }

            if ($type === 'password') {
                // Never prefill a password; blank means "keep the current one".
                $this->form[$name] = '';
            } elseif ($type === 'belongs_to_many' && ! empty($field['relation'])) {
                $this->form[$name] = $record->{$field['relation']}()->get()->modelKeys();
            } elseif ($type === 'has_one' && $fieldObjects->get($name) instanceof HasOneField) {
                $this->form[$name] = $fieldObjects->get($name)->currentKey($record);
            } elseif ($type === 'has_many' && $fieldObjects->get($name) instanceof HasManyField) {
                $this->form[$name] = $fieldObjects->get($name)->rows($record);
            } elseif (! empty($field['translatable'])) {
                $this->form[$name] = Translation::normalize(
                    $record->{$name} ?? null,
                    Translation::locales($field['locales'] ?? null),
                );
            } elseif ($fieldObjects->has($name)) {
                // The stored value, shaped for the form control by the field.
                $this->form[$name] = $fieldObjects->get($name)->edit($record->{$name} ?? null);
            }
        }
    }

    /**
     * Every locale any translatable field on this page declares, in order.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function translatableLocales(): array
    {
        $locales = [];

        foreach ($this->fields as $field) {
            if (empty($field['translatable'])) {
                continue;
            }

            foreach (Translation::locales($field['locales'] ?? null) as $locale) {
                $locales[$locale] = true;
            }
        }

        return array_keys($locales);
    }

    /**
     * Only a locale one of these fields actually declares is accepted, so a
     * crafted request cannot leave the page rendering a locale nothing has.
     */
    public function setActiveLocale(string $locale): void
    {
        if (in_array($locale, $this->translatableLocales, true)) {
            $this->activeLocale = $locale;
        }
    }

    /** Open the translatable tabs on the panel locale when a field declares it. */
    protected function initActiveLocale(): void
    {
        $locales = $this->translatableLocales;
        $current = (string) app()->getLocale();

        $this->activeLocale = in_array($current, $locales, true) ? $current : ($locales[0] ?? '');
    }

    public function initRelationSearch(): void
    {
        foreach ($this->fields as $field) {
            $name = $field['name'] ?? null;

            if (! $name || ! in_array($field['type'] ?? null, self::SEARCHABLE_RELATIONS, true)) {
                continue;
            }

            $this->relationSearch[$name] = '';
            $this->searchRelationOptions($name);
        }
    }

    public function updated($name, $value): void
    {
        if (str_starts_with((string) $name, 'relationSearch.')) {
            $this->searchRelationOptions(substr((string) $name, strlen('relationSearch.')));
        }
    }

    public function searchRelationOptions(string $fieldName): void
    {
        $field = collect($this->fields)->first(fn (array $field) => ($field['name'] ?? null) === $fieldName);

        if (! $field || ! in_array($field['type'] ?? null, self::SEARCHABLE_RELATIONS, true)) {
            return;
        }

        $relationField = app(FormfieldManager::class)->fields([$field])[0] ?? null;

        if (! $relationField instanceof Formfield || ! method_exists($relationField, 'searchOptions')) {
            return;
        }

        $selected = $this->form[$fieldName] ?? [];

        $this->relationResults[$fieldName] = $relationField->searchOptions(
            (string) ($this->relationSearch[$fieldName] ?? ''),
            is_array($selected) ? $selected : [$selected],
        );
    }

    /**
     * The field objects behind the form; each one renders its own control.
     *
     * @return array<int, Formfield>
     */
    #[Computed]
    public function formfields(): array
    {
        return app(FormfieldManager::class)->fields($this->fields);
    }
}
