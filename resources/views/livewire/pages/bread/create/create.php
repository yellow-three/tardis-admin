<?php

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
use Tardis\Formfields\FormfieldManager;
use Tardis\Support\Translation;

new #[Title('tardis::shell.titles.create')] #[Layout('tardis::layouts.admin')] class extends Component
{
    use ManagesBreadForm;
    use ReadsBreadDefinition;
    use WithFileUploads;

    #[Locked]
    public string $slug = '';

    /** The key of the record this form was copied from (duplicate action). */
    public ?string $copiedFrom = null;

    /**
     * Runs on every request, not only on mount: Livewire keeps component state
     * between requests, so a permission removed while the page is open has to
     * stop the next one. mount() still authorises the first render, where the
     * slug is not known yet.
     */
    public function boot(): void
    {
        if ($this->slug !== '') {
            app(BreadAuthorization::class)->authorize('add', $this->slug);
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
            'title' => __('tardis::bread.create_record', ['name' => $this->definition()->resolvedName()]),
        ]);
    }

    public function mount(string $slug): void
    {
        $this->slug = $slug;
        $this->definition(); // a missing definition is a 404 before anything else

        if (! BreadDefinition::isModelClass($this->bread['model'] ?? null)) {
            abort(404);
        }

        app(BreadAuthorization::class)->authorize('add', $this->slug);

        $this->initFieldDefaults();
        $this->initTranslatableFields();

        if (is_scalar($duplicate = request()->query('duplicate')) && (string) $duplicate !== '') {
            $this->copyFrom((string) $duplicate);
        }

        $this->initRelationSearch();
    }

    /**
     * Fill the form with a copy of a record the user may read (duplicate
     * action). A record outside the BREAD's scope or ownership is ignored.
     */
    protected function copyFrom(string $id): void
    {
        $record = $this->definition()->query()->find($id);

        if ($record === null || ! app(BreadAuthorization::class)->allows('read', $this->slug, $record)) {
            return;
        }

        $this->fillFormFromRecord($record, copy: true);

        $this->copiedFrom = (string) $record->getKey();
    }

    /**
     * Open the form with each field's create-time value: the declared default,
     * run through the field's add() hook so a type can derive one (today's
     * date, a generated slug) before the user touches the form.
     */
    public function initFieldDefaults(): void
    {
        foreach (app(FormfieldManager::class)->fields($this->fields) as $field) {
            if ($field->translatable) {
                // Handled per locale by initTranslatableFields().
                continue;
            }

            $value = $field->add($field->default);

            if ($field->default !== null || $value !== null || $field->initializesCreateValue()) {
                $this->form[$field->name] = $value;
            }
        }
    }

    public function initTranslatableFields(): void
    {
        foreach ($this->fields as $field) {
            $name = $field['name'] ?? null;

            if (! $name || empty($field['translatable'])) {
                continue;
            }

            $this->form[$name] = Translation::normalize(null, Translation::locales($field['locales'] ?? null));
        }

        $this->initActiveLocale();
    }

    #[Computed]
    public function fields(): array
    {
        if (empty($this->bread)) {
            return [];
        }

        $fields = array_values(array_filter($this->bread['fields'] ?? [], fn (array $field) => (bool) ($field['add'] ?? true)));
        $fields = app(BreadLayoutResolver::class)->filter($fields, $this->slug, 'add');

        return BreadDefinition::orderFieldsByLayout($fields, (array) ($this->bread['layout']['field_order'] ?? []));
    }

    protected function validationRules(): array
    {
        return FieldValidationRules::for($this->validationFields(), $this->form, $this->activeLocale, 'add');
    }

    protected function validationMessages(): array
    {
        // Interface messages follow the panel locale, not the content tab.
        return FieldValidationRules::messages($this->validationFields(), null, 'add');
    }

    protected function validationAttributes(): array
    {
        return FieldValidationRules::attributes($this->validationFields(), null, 'add');
    }

    protected function validationFields(): array
    {
        return FieldValidationRules::withModelClass($this->fields, $this->bread['model'] ?? null);
    }

    public function save(): void
    {
        $this->validate($this->validationRules(), $this->validationMessages(), $this->validationAttributes());

        $modelClass = $this->bread['model'] ?? null;

        if (! BreadDefinition::isModelClass($modelClass)) {
            session()->flash('error', __('tardis::bread.model_class_unknown'));

            return;
        }

        try {
            app(BreadSaver::class)->create($this->slug, $modelClass, $this->fields, $this->form);
        } catch (MissingColumnsException $e) {
            $this->addError('form', __('tardis::bread.fields_required_by_database', [
                'fields' => implode(', ', $e->columns),
            ]));

            return;
        }

        session()->flash('message', __('tardis::bread.item_created'));
        $this->redirect(url(trim(config('tardis.admin.prefix', 'admin'), '/').'/'.$this->slug), navigate: true);
    }
};
