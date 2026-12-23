<?php

use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Tardis\Bread\BreadDefinition;
use Tardis\Bread\BreadManager;
use Tardis\Bread\Builder\BuilderLabels;
use Tardis\Bread\Builder\BuilderReview;
use Tardis\Bread\Builder\DefinitionGuard;
use Tardis\Bread\Builder\RelationFieldFactory;
use Tardis\Bread\DefinitionHealth;
use Tardis\Bread\ModelReflector;
use Tardis\Bread\ReservedSlugs;
use Tardis\Formfields\FormfieldManager;

new #[Title('tardis::shell.titles.bread_builder')] #[Layout('tardis::layouts.admin')] class extends Component
{
    public int $step = 1;

    public string $slug = '';

    public string $model = '';

    public string $name = '';

    public string $namePlural = '';

    public ?string $icon = null;

    public ?string $description = null;

    public array $detectedFields = [];

    public array $detectedRelationships = [];

    public array $fieldConfig = [];

    public array $relationshipConfig = [];

    public string $searchKey = '';

    public ?string $orderColumn = null;

    public string $orderDirection = 'asc';

    /** The column the order page shows for each record. */
    public ?string $orderDisplayColumn = null;

    public ?string $activeTab = 'fields';

    public array $browseColumns = [];

    public array $editTabs = [];

    /**
     * Ordered list of field names rendered on the read/show view.
     *
     * Stored as an ordered name list rather than a reindexed map so that
     * `fieldConfig` keys (which are field names, referenced by
     * `wire:model="fieldConfig.<name>.type"`) are never invalidated.
     */
    public array $readLayout = [];

    public array $listLayout = [];

    public array $viewLayout = [];

    /**
     * Per-field column width (1-6) for the read layout, keyed by field name.
     * Persisted as `layout['widths']`; a missing key means full width (6).
     */
    public array $layoutWidths = [];

    /**
     * Optional section heading rendered above a read-layout field, keyed by
     * field name. Persisted as `layout['legends']`.
     */
    public array $layoutLegends = [];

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

    /**
     * User-defined display order for the step 2 field table.
     * Holds field names; `$fieldConfig` itself is never reindexed.
     */
    public array $fieldOrder = [];

    public bool $softDelete = false;

    public bool $editMode = false;

    public ?string $existingSlug = null;

    public bool $showIconPicker = false;

    public string $iconSearch = '';

    public bool $focusMode = false;

    public string $fieldSearch = '';

    /**
     * Tracks whether the slug was typed by hand, so name-driven slug
     * generation never clobbers a deliberate value.
     */
    public bool $slugTouched = false;

    public string $modelTable = '';

    public bool $modelHasSoftDeletes = false;

    public bool $modelHasTimestamps = true;

    /**
     * Definition keys the builder has no form for. They are carried through a
     * load/save round trip so editing a BREAD never drops them.
     *
     * @var array<string, string>
     */
    public array $components = [];

    public ?string $policy = null;

    public ?string $scope = null;

    /**
     * Locale maps loaded from the definition for the three translatable labels.
     *
     * The form edits one resolved string at a time, so the raw map is kept
     * aside and written back untouched unless the user actually retyped the
     * label. Without this, saving a BREAD would silently flatten every locale
     * to the single string currently shown in the input.
     *
     * @var array<string, string>
     */
    public array $nameTranslations = [];

    /** @var array<string, string> */
    public array $namePluralTranslations = [];

    /** @var array<string, string> */
    public array $descriptionTranslations = [];

    /**
     * Runs on every request, not only on mount: Livewire keeps component state
     * between updates, so a permission revoked after the page opened must
     * still stop the next action.
     */
    public function boot(): void
    {
        app(DefinitionGuard::class)->authorizeScreen();
    }

    public function mount(?string $slug = null): void
    {
        if ($slug) {
            $repo = app(BreadManager::class);
            $bread = $repo->find($slug);

            if ($bread) {
                $this->editMode = true;
                $this->existingSlug = $slug;
                $this->slug = $bread->slug;
                $this->slugTouched = true;
                $this->model = $bread->model;
                $this->nameTranslations = BuilderLabels::translations($bread->name);
                $this->name = $bread->resolvedName();
                $this->namePluralTranslations = BuilderLabels::translations($bread->namePlural);
                $this->namePlural = $bread->resolvedNamePlural();
                $this->icon = $bread->icon;
                $this->descriptionTranslations = BuilderLabels::translations($bread->description);
                $this->description = $bread->resolvedDescription();
                $this->fieldConfig = $bread->fields;
                $this->relationshipConfig = BreadDefinition::isModelClass($bread->model)
                    ? ModelReflector::getRelationships(new $bread->model)
                    : [];
                $this->searchKey = $bread->searchKey ?? '';
                $this->orderColumn = $bread->orderColumn ?? null;
                $this->orderDirection = $bread->orderDirection ?? 'asc';
                $this->orderDisplayColumn = $bread->orderDisplayColumn;
                $this->softDelete = $bread->softDelete;
                $this->browseColumns = $bread->layout['browse'] ?? $bread->layout['list'] ?? [];
                $this->editTabs = $bread->layout['edit'] ?? [];
                $this->readLayout = $bread->layout['read'] ?? $bread->layout['view'] ?? [];
                $this->listLayout = $bread->layout['list'] ?? $bread->layout['browse'] ?? [];
                $this->viewLayout = $bread->layout['view'] ?? $bread->layout['read'] ?? [];
                $this->fieldOrder = $bread->layout['field_order'] ?? [];
                $this->layoutWidths = $bread->layout['widths'] ?? [];
                $this->layoutLegends = $bread->layout['legends'] ?? [];
                $this->components = $bread->components;
                $this->policy = $bread->policy;
                $this->scope = $bread->scope;
                $this->step = 3;
                $this->activeTab = 'general';

                $this->captureModelAnalysis();
                $this->hydrateLayoutDefaults();
            }
        }
    }

    public function detectFields(): void
    {
        $this->validate([
            'model' => 'required|string',
        ]);

        if (! BreadDefinition::isModelClass($this->model)) {
            session()->flash('error', __(class_exists($this->model) ? 'tardis::builder.model_not_eloquent' : 'tardis::builder.model_not_found'));

            return;
        }

        $this->captureModelAnalysis();

        $this->detectedFields = ModelReflector::getFields($this->model);
        $this->fieldConfig = $this->detectedFields;
        $this->detectedRelationships = ModelReflector::getRelationships(new $this->model);
        $this->relationshipConfig = $this->detectedRelationships;

        $this->name = class_basename($this->model);
        $this->namePlural = Str::headline(Str::plural(class_basename($this->model)));

        $this->slugTouched = false;
        $this->syncSlug();

        $this->searchKey = ModelReflector::defaultSearchKey(array_keys($this->fieldConfig));
        if ($this->modelHasSoftDeletes) {
            $this->softDelete = true;
        }
        if (isset($this->fieldConfig[$this->searchKey])) {
            $this->fieldConfig[$this->searchKey]['searchable'] = true;
        }

        $this->fieldOrder = array_keys($this->fieldConfig);
        $this->readLayout = [];
        $this->browseColumns = [];
        $this->hydrateLayoutDefaults();

        $this->step = 2;
        $this->activeTab = 'fields';
    }

    public function goToStep(int $step): void
    {
        $this->step = $step;

        // Step 3 (Configure) keeps its own tab set; 'fields' belongs to step 2.
        if ($step === 3) {
            $this->activeTab = 'general';
        }

        if ($step === 2) {
            $this->activeTab = 'fields';
        }
    }

    public function save(): void
    {
        if ($this->getErrorBag()->has('moreSettingsJson')) {
            return;
        }

        $this->validate([
            'slug' => 'required|regex:/^[a-z0-9-]+$/',
            'name' => 'required|string|max:255',
        ]);

        if (ReservedSlugs::has($this->slug)) {
            $this->addError('slug', __('tardis::builder.errors.slug_reserved'));

            return;
        }

        if (($error = DefinitionGuard::modelError($this->model)) !== null) {
            $this->addError('model', __($error));

            return;
        }
        app(DefinitionGuard::class)->authorize($this->model, $this->slug, $this->policy);
        $repo = app(BreadManager::class);

        // Guard against silently overwriting a different BREAD definition.
        if ($repo->find($this->slug) !== null && $this->existingSlug !== $this->slug) {
            $this->addError('slug', __('tardis::builder.errors.slug_taken'));

            return;
        }

        $this->hydrateLayoutDefaults();
        $this->normalizeFieldTypes();

        $bread = BreadDefinition::fromArray([
            'slug' => $this->slug,
            'model' => $this->model,
            'name' => BuilderLabels::payload($this->name, $this->nameTranslations),
            'name_plural' => BuilderLabels::payload($this->namePlural, $this->namePluralTranslations),
            'fields' => $this->fieldConfig,
            'icon' => $this->icon,
            'description' => BuilderLabels::payload($this->description, $this->descriptionTranslations),
            'search_key' => $this->searchKey ?: null,
            'order_column' => $this->orderColumn,
            'order_direction' => $this->orderDirection,
            'order_display_column' => $this->orderDisplayColumn ?: null,
            'soft_delete' => $this->softDelete,
            'components' => $this->components,
            'policy' => $this->policy,
            'scope' => $this->scope,
            'layout' => [
                'browse' => $this->browseColumns,
                'list' => $this->browseColumns,
                'edit' => $this->editTabs,
                'read' => $this->readLayout,
                'view' => $this->readLayout,
                'field_order' => $this->fieldOrder,
                'widths' => $this->pruneLayoutMap($this->layoutWidths),
                'legends' => $this->pruneLayoutMap($this->layoutLegends),
            ],
        ]);

        $repo->save($bread);

        session()->flash('message', __('tardis::builder.saved'));
        $this->redirect(route('tardis.builder.index'), navigate: true);
    }

    /**
     * Field type groups for the step 2 type select, including every type
     * registered in FormfieldManager and any current field type not in a
     * standard group (under "Other"), so opening and saving never changes a
     * type silently.
     *
     * @return array<string, list<string>>
     */
    public function fieldGroups(): array
    {
        $groups = [
            __('tardis::builder.groups.text') => ['text', 'textarea', 'rich_text', 'markdown', 'code_editor', 'slug', 'password', 'color', 'hidden'],
            __('tardis::builder.groups.numbers') => ['number', 'slider', 'coordinates'],
            __('tardis::builder.groups.choice') => ['select', 'select_multiple', 'radio', 'checkbox', 'toggle', 'tags'],
            __('tardis::builder.groups.date_time') => ['date', 'datetime', 'time'],
            __('tardis::builder.groups.file') => ['file', 'image', 'media_picker'],
            __('tardis::builder.groups.structured') => ['repeater', 'simple_array'],
            __('tardis::builder.groups.relations') => ['belongs_to', 'has_one', 'belongs_to_many', 'has_many'],
        ];

        $known = [];

        foreach ($groups as $types) {
            foreach ($types as $type) {
                $known[$type] = true;
            }
        }

        $extra = [];

        foreach (array_keys(app(FormfieldManager::class)->types()) as $type) {
            if (! isset($known[$type]) && ! in_array($type, $extra, true)) {
                $extra[] = $type;
            }
        }

        foreach ($this->fieldConfig as $field) {
            $type = $field['type'] ?? null;

            if (is_string($type) && $type !== '' && ! isset($known[$type]) && ! in_array($type, $extra, true)) {
                $extra[] = $type;
            }
        }

        if ($extra !== []) {
            $groups[__('tardis::builder.groups.other')] = $extra;
        }

        return $groups;
    }

    public function getModelOptions(): array
    {
        $path = app_path('Models');
        $models = [];
        $taken = $this->modelsWithBread();

        if (is_dir($path)) {
            foreach (glob($path.'/*.php') as $file) {
                $name = pathinfo($file, PATHINFO_FILENAME);
                $class = "App\\Models\\{$name}";
                if (class_exists($class)) {
                    // A model that already drives a BREAD is reached through that
                    // BREAD, so listing it here would only create duplicates.
                    if (isset($taken[$class]) || isset($taken[$name])) {
                        continue;
                    }

                    $models[$class] = $name;
                }
            }
        }

        return $models;
    }

    /**
     * Models that already have a BREAD, keyed both fully qualified and by
     * basename — stored definitions may reference either form.
     *
     * The BREAD currently being edited is skipped: its own model has to stay
     * selectable, otherwise the definition could never be re-saved.
     *
     * @return array<string, true>
     */
    protected function modelsWithBread(): array
    {
        $taken = [];

        foreach (app(BreadManager::class)->all() as $slug => $bread) {
            if ($this->editMode && $slug === $this->existingSlug) {
                continue;
            }

            if ($bread->model === '') {
                continue;
            }

            $taken[$bread->model] = true;
            $taken[class_basename($bread->model)] = true;
        }

        return $taken;
    }

    public function addEditTab(): void
    {
        $this->editTabs[] = [
            'name' => 'Tab '.(count($this->editTabs) + 1),
            'fields' => [],
        ];
    }

    public function removeEditTab(int $index): void
    {
        unset($this->editTabs[$index]);
        $this->editTabs = array_values($this->editTabs);
    }

    // ---------------------------------------------------------------------
    // Slug handling
    // ---------------------------------------------------------------------

    public function updatedName(): void
    {
        $this->syncSlug();
    }

    public function updatedNamePlural(): void
    {
        $this->syncSlug();
    }

    public function updatedSlug(): void
    {
        $this->slugTouched = true;
    }

    /**
     * Derive the slug from the display names until the user types one by hand.
     */
    protected function syncSlug(): void
    {
        if ($this->slugTouched) {
            return;
        }

        $this->slug = Str::slug($this->namePlural !== '' ? $this->namePlural : $this->name);
    }

    /**
     * @return 'empty'|'invalid'|'reserved'|'taken'|'current'|'available'
     */
    public function slugStatus(): string
    {
        if (trim($this->slug) === '') {
            return 'empty';
        }

        if (ReservedSlugs::has($this->slug)) {
            return 'reserved';
        }

        if (! preg_match('/^[a-z0-9-]+$/', $this->slug)) {
            return 'invalid';
        }

        $existing = app(BreadManager::class)->find($this->slug);

        if ($existing === null) {
            return 'available';
        }

        return $this->existingSlug === $this->slug ? 'current' : 'taken';
    }

    // ---------------------------------------------------------------------
    // Field ordering, filtering and bulk toggles
    // ---------------------------------------------------------------------

    /**
     * Field names in display order, appending any fields missing from
     * `$fieldOrder` (e.g. loaded from a definition saved before ordering
     * existed) so nothing can silently disappear from the table.
     *
     * @return list<string>
     */
    public function orderedFieldKeys(): array
    {
        $known = array_keys($this->fieldConfig);
        $ordered = array_values(array_filter(
            $this->fieldOrder,
            fn ($key) => array_key_exists($key, $this->fieldConfig)
        ));

        return array_values(array_merge($ordered, array_diff($known, $ordered)));
    }

    /**
     * @return list<string>
     */
    public function visibleFieldKeys(): array
    {
        $query = mb_strtolower(trim($this->fieldSearch));

        if ($query === '') {
            return $this->orderedFieldKeys();
        }

        return array_values(array_filter(
            $this->orderedFieldKeys(),
            function ($key) use ($query) {
                $field = $this->fieldConfig[$key] ?? [];

                return str_contains(mb_strtolower($key), $query)
                    || str_contains(mb_strtolower((string) ($field['label'] ?? $key)), $query)
                    || str_contains(mb_strtolower((string) ($field['type'] ?? '')), $query);
            }
        ));
    }

    public function moveField(string $key, int $delta): void
    {
        $keys = $this->orderedFieldKeys();
        $index = array_search($key, $keys, true);

        if ($index === false) {
            return;
        }

        $target = $index + $delta;

        if ($target < 0 || $target >= count($keys)) {
            return;
        }

        [$keys[$index], $keys[$target]] = [$keys[$target], $keys[$index]];

        $this->fieldOrder = $keys;
    }

    public function toggleAllFields(string $flag, bool $value): void
    {
        if (! in_array($flag, ['browse', 'read', 'edit', 'add'], true)) {
            return;
        }

        foreach ($this->fieldConfig as $key => $field) {
            $this->fieldConfig[$key][$flag] = $value;
        }
    }

    public function setFieldType(string $key, string $type): void
    {
        if (! app(FormfieldManager::class)->has($type) || ! isset($this->fieldConfig[$key])) {
            return;
        }

        $this->fieldConfig[$key]['type'] = $type;
    }

    /**
     * Coerce every staged field type back onto a registered field type.
     *
     * The type <select> only ever offers registered values, but it binds
     * straight to fieldConfig.<key>.type, so a hand-crafted Livewire payload
     * can write any string there. JsonBreadSource rejects an unknown type by
     * throwing, which would surface to the user as a 500 on save, so fall
     * back to the type the reflector detected for that column instead.
     */
    protected function normalizeFieldTypes(): void
    {
        $formfields = app(FormfieldManager::class);

        foreach ($this->fieldConfig as $key => $field) {
            if (! is_array($field)) {
                continue;
            }

            $detected = $this->detectedFields[$key]['type'] ?? null;
            $fallback = is_string($detected) && $formfields->has($detected) ? $detected : null;

            // Run the staged value through normalize() first so a legacy or
            // semantic name (image, email, simple_array) still maps onto a
            // registered type instead of being discarded in favour of the
            // detected one.
            $current = $field['type'] ?? null;
            $normalized = is_string($current) && $formfields->has($formfields->normalize($current))
                ? $formfields->normalize($current)
                : null;

            $this->fieldConfig[$key]['type'] = $normalized ?? $fallback ?? 'text';
        }
    }

    // ---------------------------------------------------------------------
    // Read layout
    // ---------------------------------------------------------------------

    public function toggleReadField(string $key): void
    {
        if (! isset($this->fieldConfig[$key])) {
            return;
        }

        $layout = array_values(array_filter(
            $this->readLayout,
            fn ($name) => $name !== $key
        ));

        if (in_array($key, $this->readLayout, true)) {
            $this->readLayout = $layout;

            return;
        }

        $layout[] = $key;
        $this->readLayout = $layout;
    }

    public function moveReadField(string $key, int $delta): void
    {
        $layout = array_values($this->readLayout);
        $index = array_search($key, $layout, true);

        if ($index === false) {
            return;
        }

        $target = $index + $delta;

        if ($target < 0 || $target >= count($layout)) {
            return;
        }

        [$layout[$index], $layout[$target]] = [$layout[$target], $layout[$index]];

        $this->readLayout = $layout;
    }

    public function setFieldWidth(string $key, int $span): void
    {
        if (! isset($this->fieldConfig[$key])) {
            return;
        }

        $this->layoutWidths[$key] = max(1, min(6, $span));
    }

    /** Field definition keys the drawer and field table already control. */
    protected const DRAWER_CONTROLLED_KEYS = [
        'name', 'type', 'label', 'required', 'browse', 'read', 'edit', 'add',
        'validation', 'help', 'placeholder', 'default', 'strip_tags',
        'display_length', 'options', 'searchable',
    ];

    /** Field types whose options are edited as value:Label lines. */
    protected const OPTION_TYPES = ['select', 'radio', 'select_multiple', 'checkbox'];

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
     * @return array<string, string>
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

            $options[$value] = $label;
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

    /**
     * Drop layout-map entries whose field no longer exists, so stale keys
     * never survive a save after fields were re-detected.
     *
     * @param  array<string, mixed>  $map
     * @return array<string, mixed>
     */
    protected function pruneLayoutMap(array $map): array
    {
        return array_filter(
            $map,
            fn ($value, $key) => isset($this->fieldConfig[$key]) && $value !== '' && $value !== null,
            ARRAY_FILTER_USE_BOTH
        );
    }

    // ---------------------------------------------------------------------
    // Icon picker
    // ---------------------------------------------------------------------

    public function selectIcon(string $name): void
    {
        $this->icon = $name;
        $this->showIconPicker = false;
        $this->iconSearch = '';
    }

    /**
     * @return list<string>
     */
    public function iconOptions(): array
    {
        return BuilderLabels::icons();
    }

    /**
     * Put a detected relationship on the form as a relation field: a
     * belongsTo turns its foreign key column into a belongs_to picker, the
     * other kinds add a field named after the relation.
     */
    public function addRelationField(string $relation): void
    {
        $field = RelationFieldFactory::fromDetected($relation, $this->relationshipConfig[$relation] ?? [], $this->fieldConfig);

        if ($field === null) {
            return;
        }

        $key = $field['name'];
        $this->fieldConfig[$key] = array_merge($this->fieldConfig[$key] ?? [], $field);

        if (! in_array($key, $this->fieldOrder, true)) {
            $this->fieldOrder[] = $key;
        }

        $this->hydrateLayoutDefaults($key);
    }

    public function hasRelationField(string $relation): bool
    {
        return RelationFieldFactory::isOnForm($relation, $this->relationshipConfig[$relation] ?? [], $this->fieldConfig);
    }

    // ---------------------------------------------------------------------
    // Review step
    // ---------------------------------------------------------------------

    /**
     * Non-blocking advisories shown on the review step.
     *
     * @return list<array{level: string, message: string}>
     */
    public function reviewWarnings(): array
    {
        return $this->review()->warnings();
    }

    /**
     * @return array<string, mixed>
     */
    public function reviewSummary(): array
    {
        $review = $this->review();

        return [
            'slug' => $this->slug,
            'model' => $this->model,
            'table' => $this->modelTable,
            'name' => $this->name,
            'name_plural' => $this->namePlural,
            'icon' => $this->icon,
            'total_fields' => count($this->fieldConfig),
            'browse_fields' => $review->browseKeys(),
            'read_fields' => array_values($this->readLayout),
            'add_fields' => $review->countWhere('add'),
            'edit_fields' => $review->countWhere('edit'),
            'relationships' => count($this->relationshipConfig),
            'search_key' => $this->searchKey,
            'order_column' => $this->orderColumn,
            'order_direction' => $this->orderDirection,
            'soft_delete' => $this->softDelete,
        ];
    }

    protected function review(): BuilderReview
    {
        return new BuilderReview(
            slug: $this->slug,
            slugStatus: $this->slugStatus(),
            fieldConfig: $this->fieldConfig,
            orderedKeys: $this->orderedFieldKeys(),
            browseColumns: $this->browseColumns,
            readLayout: $this->readLayout,
            searchKey: $this->searchKey,
            editTabs: $this->editTabs,
            modelHasSoftDeletes: $this->modelHasSoftDeletes,
            softDelete: $this->softDelete,
            missingColumns: DefinitionHealth::missingColumns([
                'model' => $this->model,
                'fields' => $this->fieldConfig,
                'order_column' => $this->orderColumn,
                'search_key' => $this->searchKey,
                'order_display_column' => $this->orderDisplayColumn,
            ]),
        );
    }

    // ---------------------------------------------------------------------
    // Internals
    // ---------------------------------------------------------------------

    protected function captureModelAnalysis(): void
    {
        if (! BreadDefinition::isModelClass($this->model)) {
            return;
        }

        $analysis = ModelReflector::analyze($this->model);

        $this->modelTable = (string) ($analysis['table'] ?? '');
        $this->modelHasSoftDeletes = (bool) ($analysis['softDelete'] ?? false);
        $this->modelHasTimestamps = (bool) ($analysis['timestamps'] ?? true);
    }

    /**
     * Fill in any layout entries the user has not visited yet, so a BREAD
     * saved straight from step 1 still carries a complete layout.
     */
    protected function hydrateLayoutDefaults(?string $appendField = null): void
    {
        $visibleKeys = $this->orderedFieldKeys();

        if ($appendField !== null
            && isset($this->fieldConfig[$appendField])
            && ($this->fieldConfig[$appendField]['read'] ?? true)
            && ! in_array($appendField, $this->readLayout, true)) {
            $this->readLayout[] = $appendField;
        }

        if ($this->fieldOrder === []) {
            $this->fieldOrder = array_keys($this->fieldConfig);
            $visibleKeys = $this->fieldOrder;
        }

        if ($this->readLayout === []) {
            $this->readLayout = array_values(array_filter(
                $visibleKeys,
                fn ($key) => (bool) ($this->fieldConfig[$key]['read'] ?? true)
            ));
        }

        $browse = [];

        // Keep the loaded map's key order; fill effective defaults for any
        // key that was not stored yet, then append new fields.
        foreach ($this->browseColumns as $key => $config) {
            if (! array_key_exists($key, $this->fieldConfig)) {
                continue;
            }
            $browse[$key] = $this->browseEntry($key, is_array($config) ? $config : []);
        }

        foreach ($visibleKeys as $key) {
            if (! isset($browse[$key])) {
                $browse[$key] = $this->browseEntry($key, []);
            }
        }

        $this->browseColumns = $browse;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    protected function browseEntry(string $key, array $entry): array
    {
        $defaultSearchable = $key === $this->searchKey || (bool) ($this->fieldConfig[$key]['searchable'] ?? false);
        $entry['visible'] = (bool) ($entry['visible'] ?? ($this->fieldConfig[$key]['browse'] ?? true));
        $entry['sortable'] = (bool) ($entry['sortable'] ?? true);
        $entry['searchable'] = (bool) ($entry['searchable'] ?? $defaultSearchable);

        return $entry;
    }
};
