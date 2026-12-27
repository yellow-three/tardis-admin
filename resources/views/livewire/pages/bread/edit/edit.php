<?php

use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Tardis\Auth\BreadAuthorization;
use Tardis\Bread\BreadDefinition;
use Tardis\Bread\BreadLayoutResolver;
use Tardis\Bread\BreadSaver;
use Tardis\Bread\FieldValidationRules;
use Tardis\Bread\Livewire\ManagesBreadForm;
use Tardis\Bread\Livewire\ReadsBreadDefinition;
use Tardis\Bread\MissingColumnsException;
use Tardis\Formfields\Types\HasManyField;

new #[Title('tardis::shell.titles.edit')] #[Layout('tardis::layouts.admin')] class extends Component
{
    use ManagesBreadForm;
    use ReadsBreadDefinition;
    use WithFileUploads;

    #[Locked]
    public string $slug = '';

    #[Locked]
    public int|string $id = 0;

    #[Locked]
    public array $record = [];

    /**
     * A fingerprint of the record as it was when the form opened. Saving
     * compares it with the record now, so a change someone else made in the
     * meantime is not silently overwritten.
     */
    #[Locked]
    public string $version = '';

    /** Set after the conflict warning: the next save overwrites on purpose. */
    public bool $overwrite = false;

    /**
     * Runs on every request, not only on mount: Livewire keeps component state
     * between requests, so a permission removed while the page is open has to
     * stop the next one. mount() still authorises the first render, where the
     * slug is not known yet.
     */
    public function boot(): void
    {
        if ($this->slug !== '') {
            app(BreadAuthorization::class)->authorize('edit', $this->slug);
        }
    }

    /** @return array<string, mixed> read from the slug on every request */
    #[Computed]
    public function bread(): array
    {
        return $this->breadArray();
    }

    public function render()
    {
        return $this->view()->layoutData([
            'title' => __('tardis::bread.edit_record', ['name' => $this->definition()->resolvedName()]),
        ]);
    }

    public function mount(string $slug, int|string $id): void
    {
        $this->slug = $slug;
        $this->id = $id;
        $this->definition(); // a missing definition is a 404 before anything else
        $modelClass = $this->bread['model'] ?? null;

        if (! BreadDefinition::isModelClass($modelClass)) {
            abort(404);
        }

        app(BreadAuthorization::class)->authorize('edit', $this->slug);

        $record = $this->definition()->query()->findOrFail($id);
        $this->version = $this->fingerprint($record);
        // Livewire sends public properties to the browser, so only the key and
        // the columns this form edits are kept; anything else on the row stays
        // on the server.
        $this->record = [$record->getKeyName() => $record->getKey()];
        $this->fillFormFromRecord($record);
        $this->initActiveLocale();
        $this->initRelationSearch();
    }

    #[Computed]
    public function layoutFields(): array
    {
        return $this->viewLayoutFields('edit') ?? $this->fields;
    }

    #[Computed]
    public function fields(): array
    {
        if (empty($this->bread)) {
            return [];
        }

        $fields = array_values(array_filter($this->bread['fields'] ?? [], fn (array $field) => (bool) ($field['edit'] ?? true)));
        $fields = app(BreadLayoutResolver::class)->filter($fields, $this->slug, 'edit');

        return BreadDefinition::orderFieldsByLayout($fields, (array) ($this->bread['layout']['field_order'] ?? []));
    }

    /**
     * An old has_many row that breaks a newer rule must not block saving the
     * record itself, so rows that were not touched are not checked again.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function fieldsToValidate(): array
    {
        $record = null;

        return array_map(function (array $field) use (&$record): array {
            $child = $this->childFields()[$field['name'] ?? ''] ?? null;

            if ($child === null) {
                return $field;
            }

            $record ??= $this->definition()->query()->findOrFail($this->id);

            return ($this->form[$field['name']] ?? []) == $child->rows($record) ? [...$field, 'fields' => []] : $field;
        }, $this->fields);
    }

    /**
     * The has_many fields whose rows this form edits, by name.
     *
     * @return array<string, HasManyField>
     */
    protected function childFields(): array
    {
        return collect($this->formfields)
            ->filter(fn ($field) => $field instanceof HasManyField && $field->fields !== [])
            ->keyBy(fn (HasManyField $field) => $field->name)
            ->all();
    }

    protected function validationRules(): array
    {
        return FieldValidationRules::for($this->validationFields(), $this->form, $this->activeLocale, 'edit', $this->id);
    }

    protected function validationMessages(): array
    {
        // Interface messages follow the panel locale, not the content tab.
        return FieldValidationRules::messages($this->validationFields(), null, 'edit');
    }

    protected function validationAttributes(): array
    {
        return FieldValidationRules::attributes($this->validationFields(), null, 'edit');
    }

    protected function validationFields(): array
    {
        return FieldValidationRules::withModelClass($this->fieldsToValidate(), $this->bread['model'] ?? null);
    }

    /**
     * The stored values of the columns this form edits, the update time when
     * the table has one, and the child rows: saving deletes the children that
     * are not on the form, so one added in the meantime must raise a conflict.
     */
    protected function fingerprint(Model $record): string
    {
        $columns = array_flip(array_filter(array_column($this->fields, 'name')));

        if ($record->usesTimestamps()) {
            $columns[$record->getUpdatedAtColumn()] = true;
        }

        $values = array_intersect_key($record->getAttributes(), $columns);
        ksort($values);

        foreach ($this->childFields() as $name => $field) {
            $values['rows:'.$name] = $field->rows($record);
        }

        return hash('xxh128', (string) json_encode($values));
    }

    public function save(): void
    {
        $this->validate($this->validationRules(), $this->validationMessages(), $this->validationAttributes());

        $modelClass = $this->bread['model'] ?? null;

        if (BreadDefinition::isModelClass($modelClass)) {
            $record = $this->definition()->query()->findOrFail($this->id);

            if ($this->fingerprint($record) !== $this->version && ! $this->overwrite) {
                $this->overwrite = true;
                $this->addError('form', __('tardis::bread.edit_conflict'));

                return;
            }

            try {
                app(BreadSaver::class)->update($this->slug, $record, $this->fields, $this->form);
            } catch (MissingColumnsException $e) {
                $this->addError('form', __('tardis::bread.fields_required_by_database', [
                    'fields' => implode(', ', $e->columns),
                ]));

                return;
            }
        }

        session()->flash('message', __('tardis::bread.item_updated'));
        $this->redirect(url(trim(config('tardis.admin.prefix', 'admin'), '/').'/'.$this->slug), navigate: true);
    }
};
