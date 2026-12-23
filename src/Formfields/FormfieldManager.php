<?php

declare(strict_types=1);

namespace Tardis\Formfields;

use Tardis\Formfields\Types\BelongsToField;
use Tardis\Formfields\Types\BelongsToManyField;
use Tardis\Formfields\Types\CheckboxField;
use Tardis\Formfields\Types\CodeEditorField;
use Tardis\Formfields\Types\ColorField;
use Tardis\Formfields\Types\CoordinatesField;
use Tardis\Formfields\Types\DateField;
use Tardis\Formfields\Types\DateTimeField;
use Tardis\Formfields\Types\FileField;
use Tardis\Formfields\Types\HasManyField;
use Tardis\Formfields\Types\HasOneField;
use Tardis\Formfields\Types\HiddenField;
use Tardis\Formfields\Types\ImageField;
use Tardis\Formfields\Types\MarkdownField;
use Tardis\Formfields\Types\MediaPickerField;
use Tardis\Formfields\Types\NumberField;
use Tardis\Formfields\Types\PasswordField;
use Tardis\Formfields\Types\RadioField;
use Tardis\Formfields\Types\RepeaterField;
use Tardis\Formfields\Types\RichTextField;
use Tardis\Formfields\Types\SelectField;
use Tardis\Formfields\Types\SelectMultipleField;
use Tardis\Formfields\Types\SimpleArrayField;
use Tardis\Formfields\Types\SliderField;
use Tardis\Formfields\Types\SlugField;
use Tardis\Formfields\Types\TagsField;
use Tardis\Formfields\Types\TextareaField;
use Tardis\Formfields\Types\TextField;
use Tardis\Formfields\Types\TimeField;
use Tardis\Formfields\Types\ToggleField;

class FormfieldManager
{
    protected array $fields = [];

    protected array $registeredTypes = [];

    public function __construct()
    {
        $this->registeredTypes = [
            'text' => TextField::class,
            'number' => NumberField::class,
            'select' => SelectField::class,
            'toggle' => ToggleField::class,
            'date' => DateField::class,
            'datetime' => DateTimeField::class,
            'time' => TimeField::class,
            'textarea' => TextareaField::class,
            'password' => PasswordField::class,
            'file' => FileField::class,
            'image' => ImageField::class,
            'checkbox' => CheckboxField::class,
            'radio' => RadioField::class,
            'slider' => SliderField::class,
            'slug' => SlugField::class,
            'tags' => TagsField::class,
            'markdown' => MarkdownField::class,
            'code_editor' => CodeEditorField::class,
            'color' => ColorField::class,
            'hidden' => HiddenField::class,
            'belongs_to' => BelongsToField::class,
            'has_one' => HasOneField::class,
            'belongs_to_many' => BelongsToManyField::class,
            'has_many' => HasManyField::class,
            'media_picker' => MediaPickerField::class,
            'select_multiple' => SelectMultipleField::class,
            'rich_text' => RichTextField::class,
            'simple_array' => SimpleArrayField::class,
            'repeater' => RepeaterField::class,
            'coordinates' => CoordinatesField::class,
        ];
    }

    /**
     * Legacy or semantic names detectors may report, mapped onto the registered
     * type that renders them.
     *
     * @var array<string, string>
     */
    protected array $aliases = [
        'email' => 'text',
        'timestamp' => 'datetime',
    ];

    public function registerType(string $type, string $fieldClass): void
    {
        $this->registeredTypes[$type] = $fieldClass;
    }

    /**
     * Every registered type (name => Formfield class), built-in and host-added.
     * This registry is the single list BREAD definitions are validated against.
     *
     * @return array<string, class-string<Formfield>>
     */
    public function types(): array
    {
        return $this->registeredTypes;
    }

    public function has(string $type): bool
    {
        return isset($this->registeredTypes[$type]);
    }

    public function registerAlias(string $alias, string $type): void
    {
        $this->aliases[$alias] = $type;
    }

    /**
     * Map a detected type name onto a registered one; registered names and
     * unknown names pass through unchanged.
     */
    public function normalize(string $type): string
    {
        if ($this->has($type)) {
            return $type;
        }

        $mapped = $this->aliases[$type] ?? $type;

        return $this->has($mapped) ? $mapped : $type;
    }

    /**
     * @throws \InvalidArgumentException when no renderer is registered for the type
     */
    public function assertRegistered(string $type): void
    {
        if (! $this->has($type)) {
            throw new \InvalidArgumentException(sprintf('Unsupported BREAD field type [%s].', $type));
        }
    }

    public function make(string $type, string $name, string|array|null $label = null): Formfield
    {
        $class = $this->resolveType($type);

        return new $class($name, $label);
    }

    public function fields(array $definitions): array
    {
        $fields = [];

        foreach ($definitions as $definition) {
            $fields[] = $this->makeConfiguredField($definition);
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function makeConfiguredField(array $definition): Formfield
    {
        $type = $definition['type'];
        $name = $definition['name'];
        // A definition without a label is shown as a readable name, not the raw column.
        $label = $definition['label'] ?? null;

        // An empty locale map resolves to nothing, so it falls back too.
        if ($label === null || $label === '' || $label === []) {
            $label = ucfirst(str_replace(['_', '-'], ' ', (string) $name));
        }

        $field = $this->make($type, $name, $label);
        $rules = $this->rulesForDefinition($definition);

        if ($rules !== []) {
            $field->rules($rules);
        }

        $this->applyDefinition($field, $definition);

        return $field;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function applyDefinition(Formfield $field, array $definition): void
    {
        if (isset($definition['default']) && $definition['default'] !== '') {
            $field->default($definition['default']);
        }

        if (isset($definition['placeholder']) && $definition['placeholder'] !== '') {
            $field->placeholder($definition['placeholder']);
        }

        // "description" is Voyager's name for the same thing.
        $help = $definition['help'] ?? $definition['description'] ?? null;

        if (is_string($help) && $help !== '') {
            $field->help($help);
        }

        if (isset($definition['width'])) {
            $field->width($definition['width']);
        }

        $field->configure($definition);

        if (isset($definition['translatable'])) {
            $field->translatable((bool) $definition['translatable']);
        }

        if (isset($definition['locales'])) {
            $field->locales((array) $definition['locales']);
        }
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<int, mixed>
     */
    private function rulesForDefinition(array $definition): array
    {
        $rules = $this->normalizeRules($definition['rules'] ?? $definition['validation'] ?? []);

        if (empty($definition['required']) || in_array('nullable', $rules, true)) {
            return $rules;
        }

        $fieldType = (string) ($definition['type'] ?? '');
        $boolean = in_array($fieldType, ['toggle', 'checkbox'], true) && empty($definition['options']);

        if (! $boolean && ! in_array('required', $rules, true)) {
            array_unshift($rules, 'required');
        }

        return $rules;
    }

    /**
     * Keep non-string rules (Rule objects, closures) exactly as the host gave
     * them; trim string rules and drop blank ones.
     *
     * @return array<int, mixed>
     */
    private function normalizeRules(mixed $rules): array
    {
        if (is_string($rules)) {
            $rules = explode('|', $rules);
        }

        $result = [];

        foreach ((array) $rules as $rule) {
            if (! is_string($rule)) {
                $result[] = $rule;

                continue;
            }

            $rule = trim($rule);

            if ($rule !== '') {
                $result[] = $rule;
            }
        }

        return $result;
    }

    public function resolveType(string $type): ?string
    {
        return $this->registeredTypes[$type] ?? null;
    }
}
