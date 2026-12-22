<?php

declare(strict_types=1);

namespace Tardis\Bread;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Tardis\Support\Translation;

/**
 * Builds Livewire validation rules from a BREAD field's "validation" list.
 *
 * The BREAD builder stores a field's full rule list verbatim — ["required",
 * "max:5"], ["required", "email"] — and the create/edit pages used to reduce
 * that to a bare required/nullable choice, silently dropping everything else.
 * A field declared "max:5" or "email" therefore accepted any value at all.
 *
 * A translatable field holds a locale-keyed array, so "required" on its own is
 * close to meaningless: Laravel only asks whether the array is non-empty, and
 * ['en' => 'Hi', 'tr' => ''] is non-empty even though one translation is
 * missing. The declared rules are therefore applied per locale as well, over
 * the locales the field is validated in — every one of them, or only the locale
 * currently being edited.
 */
class FieldValidationRules
{
    /**
     * Rules that describe the shape of a value rather than its contents. Only
     * these stay on a translatable field's array key; "string" or "max:5" on
     * the array itself would be applied to the wrong thing.
     *
     * @var array<int, string>
     */
    protected const CONTAINER_RULES = ['array', 'nullable', 'sometimes', 'present', 'filled', 'required'];

    /**
     * Rules that are meaningless (or crash validation) without a parameter.
     *
     * @var array<int, string>
     */
    public const RULES_REQUIRING_PARAMETER = [
        'max', 'min', 'size', 'between', 'in', 'not_in', 'regex', 'not_regex', 'mimes', 'mimetypes',
        'digits', 'digits_between', 'decimal', 'exists', 'unique', 'same', 'different', 'gt', 'gte',
        'lt', 'lte', 'starts_with', 'ends_with', 'required_if', 'required_unless', 'required_with',
        'required_without', 'required_with_all', 'required_without_all', 'prohibited_if', 'prohibited_unless',
        'prohibited_with', 'prohibited_without', 'date_format', 'after', 'before', 'after_or_equal',
        'before_or_equal', 'in_array', 'dimensions', 'extensions',
    ];

    /**
     * Attach the BREAD model class to every field so a bare unique rule can
     * resolve its table and an edit can ignore the record itself.
     *
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<int, array<string, mixed>>
     */
    public static function withModelClass(array $fields, ?string $modelClass): array
    {
        if ($modelClass === null || $modelClass === '') {
            return $fields;
        }

        return array_map(static fn (array $field): array => $field + ['model_class' => $modelClass], $fields);
    }

    /**
     * Split a definition validation value into trimmed rule strings. Non-string
     * entries are ignored here; FormfieldManager keeps them for the rules hook.
     *
     * @return array<int, string>
     */
    public static function splitRules(mixed $validation): array
    {
        $rules = is_string($validation) ? explode('|', $validation) : (is_array($validation) ? $validation : []);
        $result = [];

        foreach ($rules as $rule) {
            if (! is_string($rule)) {
                continue;
            }

            $rule = trim($rule);

            if ($rule === '' || $rule === 'sometimes') {
                continue;
            }

            $result[] = $rule;
        }

        return $result;
    }

    /**
     * Shared "name[:parameters]" parser for runtime sanitising and doctor checks.
     *
     * @return array{name: string, has_parameter: bool, parameters: string|null}
     */
    public static function parseRule(string $rule): array
    {
        $rule = trim($rule);
        $colon = strpos($rule, ':');
        $name = $colon === false ? $rule : substr($rule, 0, $colon);
        $parameters = $colon === false ? null : substr($rule, $colon + 1);

        return [
            'name' => strtolower($name),
            'has_parameter' => $parameters !== null && trim($parameters) !== '',
            'parameters' => $parameters,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<string, mixed>  $form  The current form values, used to decide whether file rules apply.
     * @param  string|null  $activeLocale  The locale being edited, for "active" validation mode.
     * @param  string  $context  "add" or "edit": picks validation_add / validation_edit over the shared list.
     * @return array<string, array<int, string|In>>
     */
    public static function for(array $fields, array $form = [], ?string $activeLocale = null, string $context = 'add', mixed $record = null): array
    {
        $rules = [];

        foreach ($fields as $field) {
            $name = $field['name'] ?? null;

            if (! is_string($name) || $name === '') {
                continue;
            }

            $field = static::withContext($field, $context);
            $rules = static::rulesForField($rules, $field, $name, $form, $activeLocale, $context, $record);
        }

        return $rules;
    }

    /**
     * @param  array<string, array<int, string|In>>  $rules
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $form
     * @return array<string, array<int, string|In>>
     */
    protected static function rulesForField(array $rules, array $field, string $name, array $form, ?string $activeLocale, string $context, mixed $record): array
    {
        $rows = static::rowRules($field, $context, $record);

        if ($rows !== []) {
            static::addRowRules($rules, $field, $name, $rows, $form, $activeLocale);
            static::addChoiceRules($rules, $field, $name, $activeLocale);

            return $rules;
        }

        if (static::hasElementRules($field)) {
            static::addElementRules($rules, $field, $name, $form, $activeLocale, $record);
            static::addChoiceRules($rules, $field, $name, $activeLocale);

            return $rules;
        }

        if (static::isTranslatable($field)) {
            $rules['form.'.$name] = static::container($field);

            foreach (static::validatedLocales($field, $activeLocale) as $locale) {
                $rules['form.'.$name.'.'.$locale] = static::field($field, data_get($form, $name.'.'.$locale), $record);
            }
        } else {
            $rules['form.'.$name] = static::field($field, $form[$name] ?? null, $record);
        }

        static::addChoiceRules($rules, $field, $name, $activeLocale);

        return $rules;
    }

    /**
     * Custom validation messages declared on the fields, keyed so they match
     * the rule keys for() builds: form.name.rule for a plain field,
     * form.name.*.rule for a translatable locale or a list element, and
     * form.addresses.*.street.rule (plus a locale wildcard when the parent is
     * translatable) for a row sub-field.
     *
     * A message is a plain string, a locale map resolved for the active
     * locale, or a translation key — the same shapes Translation::label()
     * accepts. Entries with an unusable key or value are ignored.
     *
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<string, string>
     */
    public static function messages(array $fields, ?string $locale = null, string $context = 'add'): array
    {
        $messages = [];

        foreach ($fields as $field) {
            $name = $field['name'] ?? null;

            if (! is_string($name) || $name === '') {
                continue;
            }

            $field = static::withContext($field, $context);
            $rows = static::rowRules($field, $context);

            if ($rows !== []) {
                static::addRowMessages($messages, $field, $name, $rows, $locale, $context);

                continue;
            }

            if (static::hasElementRules($field)) {
                static::addFieldMessages($messages, $field, $name, $locale, translatableElements: static::isTranslatable($field));

                continue;
            }

            static::addFieldMessages($messages, $field, $name, $locale, translatableElements: false);
        }

        return $messages;
    }

    /**
     * @param  array<string, string>  $messages
     * @param  array<string, mixed>  $field
     */
    protected static function addFieldMessages(array &$messages, array $field, string $name, ?string $locale, bool $translatableElements): void
    {
        foreach (static::normalizedMessages($field, $locale) as $rule => $message) {
            $messages['form.'.$name.'.'.$rule] = $message;
            $messages['form.'.$name.'.*.'.$rule] = $message;

            // A translatable list validates each element at form.name.{locale}.*.
            if ($translatableElements) {
                $messages['form.'.$name.'.*.*.'.$rule] = $message;
            }
        }
    }

    /**
     * @param  array<string, string>  $messages
     * @param  array<string, mixed>  $field
     * @param  array<string, array<int, string>>  $rows
     */
    protected static function addRowMessages(array &$messages, array $field, string $name, array $rows, ?string $locale, string $context): void
    {
        // The container itself (required/array) may carry a message.
        static::addFieldMessages($messages, $field, $name, $locale, translatableElements: false);

        $translatable = static::isTranslatable($field);

        foreach ($field['fields'] ?? [] as $subfield) {
            if (! is_array($subfield)) {
                continue;
            }

            $subName = $subfield['name'] ?? null;

            if (! is_string($subName) || $subName === '' || ! isset($rows[$subName])) {
                continue;
            }

            foreach (static::normalizedMessages(static::withContext($subfield, $context), $locale) as $rule => $message) {
                $messages['form.'.$name.'.*.'.$subName.'.'.$rule] = $message;

                // A translatable repeater validates rows at form.name.{locale}.*.sub.
                if ($translatable) {
                    $messages['form.'.$name.'.*.*.'.$subName.'.'.$rule] = $message;
                }
            }
        }
    }

    /**
     * The usable rule => message pairs from a field's validation_messages.
     *
     * @param  array<string, mixed>  $field
     * @return array<string, string>
     */
    protected static function normalizedMessages(array $field, ?string $locale): array
    {
        $declared = $field['validation_messages'] ?? null;

        if (! is_array($declared)) {
            return [];
        }

        $messages = [];

        foreach ($declared as $rule => $message) {
            if (! is_string($rule) || trim($rule) === '') {
                continue;
            }

            $resolved = static::resolveMessage($message, $locale);

            if ($resolved === null || $resolved === '') {
                continue;
            }

            $messages[trim($rule)] = $resolved;
        }

        return $messages;
    }

    /**
     * Resolve a message value: plain string, locale map, or translation key.
     */
    protected static function resolveMessage(mixed $message, ?string $locale): ?string
    {
        if (is_string($message)) {
            $resolved = Translation::label($message, null, $locale);

            return $resolved !== '' ? $resolved : null;
        }

        if (is_array($message)) {
            if (! static::isLocaleMap($message)) {
                return null;
            }

            $resolved = Translation::label($message, array_keys($message), $locale);

            return $resolved !== '' ? $resolved : null;
        }

        return null;
    }

    /**
     * A locale map is a string-keyed array whose values are all strings.
     *
     * @param  array<mixed, mixed>  $value
     */
    protected static function isLocaleMap(array $value): bool
    {
        if ($value === []) {
            return false;
        }

        foreach ($value as $key => $item) {
            if (! is_string($key) || ! is_string($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Replace a field's shared rule list with the one declared for the page
     * being validated, when there is one. An empty override is ignored, so a
     * blank "validation_edit" cannot silently drop every rule.
     *
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     */
    protected static function withContext(array $field, string $context): array
    {
        $key = $context === 'edit' ? 'validation_edit' : 'validation_add';

        if (array_key_exists($key, $field) && static::normalise($field[$key]) !== ['nullable']) {
            $field['validation'] = $field[$key];
        }

        return $field;
    }

    /**
     * Whether a field declares rules for the individual items of an array
     * value (a tag list, a repeater, a multi-select).
     *
     * @param  array<string, mixed>  $field
     */
    protected static function hasElementRules(array $field): bool
    {
        return isset($field['element_validation']) && $field['element_validation'] !== [] && $field['element_validation'] !== '';
    }

    /**
     * Validate what a field holds (the container) and what each item of an
     * array value holds (the elements). "required" and "array" stay on the
     * container; the item rules are applied to "form.name.*", only when the
     * array is present, so an optional empty list is not rejected.
     *
     * @param  array<string, array<int, string|In>>  $rules
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $form
     */
    protected static function addElementRules(array &$rules, array $field, string $name, array $form, ?string $activeLocale, mixed $record = null): void
    {
        $elements = static::makeNullable(static::normalise(static::safeRules($field['element_validation'] ?? [], $field, $record, completeUnique: false)));

        if (static::isTranslatable($field)) {
            $rules['form.'.$name] = static::container($field);

            foreach (static::validatedLocales($field, $activeLocale) as $locale) {
                $rules['form.'.$name.'.'.$locale] = static::arrayContainer($field);
                $rules['form.'.$name.'.'.$locale.'.*'] = $elements;
            }

            return;
        }

        $rules['form.'.$name] = static::arrayContainer($field);
        $rules['form.'.$name.'.*'] = $elements;
    }

    /**
     * A model-backed select or radio is a real choice: its rule rejects a
     * value the model method no longer offers. select_multiple holds a list,
     * so its in-rule belongs on each item instead (addChoiceRules()).
     *
     * @param  array<string, mixed>  $field
     */
    protected static function choiceRule(array $field): ?In
    {
        if (! FieldOptions::fromModel($field)) {
            return null;
        }

        /** @var array<int|string, mixed>|null $options */
        $options = $field['options'] ?? null;

        if (! is_array($options)) {
            return null;
        }

        return Rule::in(array_map('strval', array_keys($options)));
    }

    /**
     * Validate every item of a model-backed select_multiple against the same
     * list. A translatable multi-select keeps one list per locale.
     *
     * @param  array<string, array<int, string|In>>  $rules
     * @param  array<string, mixed>  $field
     */
    protected static function addChoiceRules(array &$rules, array $field, string $name, ?string $activeLocale): void
    {
        if (($field['type'] ?? null) !== 'select_multiple') {
            return;
        }

        $rule = static::choiceRule($field);

        if ($rule === null) {
            return;
        }

        if (static::isTranslatable($field)) {
            foreach (static::validatedLocales($field, $activeLocale) as $locale) {
                $rules['form.'.$name.'.'.$locale.'.*'][] = $rule;
            }

            return;
        }

        $rules['form.'.$name.'.*'][] = $rule;
    }

    /**
     * The rules each sub-field of a row declares, keyed by sub-field name.
     * Empty for a field that holds no rows or declares no rules for them.
     *
     * @param  array<string, mixed>  $field
     * @return array<string, array<int, string>>
     */
    protected static function rowRules(array $field, string $context, mixed $record = null): array
    {
        $type = $field['type'] ?? null;

        if (! in_array($type, ['repeater', 'has_many'], true) || ! is_array($field['fields'] ?? null)) {
            return [];
        }

        [$names, $declared] = static::rowDeclarations($field, $context, $record);
        $rules = [];

        foreach ($declared as $name => $list) {
            if (array_diff($list, ['nullable']) === []) {
                continue;
            }

            $rules[$name] = match (true) {
                ! in_array('required', $list, true) => static::makeNullable($list),
                // The repeater drops a blank row when it saves, so "required"
                // only counts in a row where another sub-field has a value.
                $type === 'repeater' => static::requiredInFilledRow($list, array_diff($names, [$name])),
                default => $list,
            };
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array{0: array<int, string>, 1: array<string, array<int, string>>}
     */
    protected static function rowDeclarations(array $field, string $context, mixed $record): array
    {
        $names = [];
        $declared = [];

        foreach ($field['fields'] ?? [] as $subfield) {
            $name = is_array($subfield) ? ($subfield['name'] ?? null) : $subfield;

            if (! is_string($name) || $name === '') {
                continue;
            }

            $names[] = $name;

            if (is_array($subfield)) {
                $declared[$name] = static::normalise(static::safeRules(static::withContext($subfield, $context)['validation'] ?? [], $subfield, $record, completeUnique: false));
            }
        }

        return [$names, $declared];
    }

    /**
     * "required" as "required when a sibling is filled". The siblings are left
     * as bare names here; addRowRules() knows the path they live under.
     *
     * @param  array<int, string>  $list
     * @param  array<int, string>  $siblings
     * @return array<int, string>
     */
    protected static function requiredInFilledRow(array $list, array $siblings): array
    {
        $nullable = static::makeNullable($list);

        return $siblings === [] ? $nullable : ['required_with:'.implode(',', $siblings), ...$nullable];
    }

    /**
     * Validate the list itself, that each row is an array, and each sub-field
     * of each row ("form.name.*.sub").
     *
     * @param  array<string, array<int, string|In>>  $rules
     * @param  array<string, mixed>  $field
     * @param  array<string, array<int, string>>  $rows
     * @param  array<string, mixed>  $form
     */
    protected static function addRowRules(array &$rules, array $field, string $name, array $rows, array $form, ?string $activeLocale): void
    {
        $paths = ['form.'.$name => $form[$name] ?? null];

        if (static::isTranslatable($field)) {
            $rules['form.'.$name] = static::container($field);
            $paths = [];

            foreach (static::validatedLocales($field, $activeLocale) as $locale) {
                $paths['form.'.$name.'.'.$locale] = data_get($form, $name.'.'.$locale);
            }
        }

        foreach ($paths as $path => $value) {
            $rules[$path] = array_values(array_unique([...static::field($field, $value), 'array']));
            $rules[$path.'.*'] = ['nullable', 'array'];

            foreach ($rows as $subfield => $list) {
                $rules[$path.'.*.'.$subfield] = static::withSiblingPaths($list, $path.'.*.');
            }
        }
    }

    /**
     * @param  array<int, string>  $list
     * @return array<int, string>
     */
    protected static function withSiblingPaths(array $list, string $prefix): array
    {
        $first = $list[0] ?? '';

        // Only the rule requiredInFilledRow() put first; a declared rule keeps
        // the path its author wrote.
        if (($list[1] ?? null) !== 'nullable' || ! str_starts_with($first, 'required_with:')) {
            return $list;
        }

        $siblings = explode(',', substr($first, strlen('required_with:')));
        $list[0] = 'required_with:'.implode(',', array_map(static fn (string $sibling): string => $prefix.$sibling, $siblings));

        return $list;
    }

    /**
     * Container rules for a field that holds a list: the declared container
     * rules, plus "array" so a scalar submitted where a list belongs is
     * rejected rather than iterated over.
     *
     * @param  array<string, mixed>  $field
     * @return array<int, string>
     */
    protected static function arrayContainer(array $field): array
    {
        $container = static::container($field);

        if (! in_array('array', $container, true)) {
            $container[] = 'array';
        }

        return $container;
    }

    public static function isTranslatable(array $field): bool
    {
        return ! empty($field['translatable']);
    }

    /**
     * Which locales a field's rules are applied to: all of them, or just the
     * one being edited. The mode comes from the field, then from
     * tardis.translation.validation.
     */
    public static function validationMode(array $field): string
    {
        $mode = $field['validation_mode'] ?? config('tardis.translation.validation', 'all');

        return $mode === 'active' ? 'active' : 'all';
    }

    /**
     * @return array<int, string>
     */
    public static function validatedLocales(array $field, ?string $activeLocale = null): array
    {
        $locales = Translation::locales($field['locales'] ?? null);

        if (static::validationMode($field) !== 'active') {
            return $locales;
        }

        // An active locale the field does not declare still gets validated —
        // against its own nearest neighbour, so the rule set stays consistent.
        $active = $activeLocale ?: (string) app()->getLocale();

        return in_array($active, $locales, true) ? [$active] : [$locales[0]];
    }

    /**
     * The rules kept on a translatable field's array key: only the ones that
     * describe the container. An optional field must not be measured against
     * "array" alone, which is why it stays nullable.
     *
     * @return array<int, string>
     */
    protected static function container(array $field): array
    {
        $declared = array_values(array_intersect(
            static::normalise(static::safeRules($field['validation'] ?? [], $field)),
            self::CONTAINER_RULES,
        ));

        if ($declared !== []) {
            return $declared;
        }

        return ['nullable'];
    }

    /**
     * Rules are returned as a list, never a pipe-joined string: a rule such as
     * regex:/^(a|b)$/ contains a pipe and would be split in two.
     *
     * @param  array<string, mixed>  $field
     * @return array<int, string|In>
     */
    public static function field(array $field, mixed $value = null, mixed $record = null): array
    {
        $declared = static::normalise(static::safeRules($field['validation'] ?? [], $field, $record));
        $required = in_array('required', $declared, true);

        // An optional field must not be measured against its remaining rules
        // when left empty — "nullable" makes Laravel skip them, which is the
        // intent of every rule declared without "required".
        $rules = $required ? $declared : static::makeNullable($declared);

        if (in_array($field['type'] ?? null, ['file', 'image'], true) && $value instanceof UploadedFile) {
            $rules[] = ($field['type'] ?? null) === 'image' ? 'image' : 'file';

            if (! empty($field['mimes'])) {
                $rules[] = 'mimes:'.implode(',', (array) $field['mimes']);
            }

            if (! empty($field['max_size'])) {
                $rules[] = 'max:'.(int) $field['max_size'];
            }
        }

        if (in_array($field['type'] ?? null, ['select', 'radio'], true)) {
            $choice = static::choiceRule($field);

            if ($choice !== null) {
                $rules[] = $choice;
            }
        }

        return $rules;
    }

    /**
     * @return array<int, string>
     */
    protected static function normalise(mixed $validation): array
    {
        $rules = static::splitRules($validation);

        return $rules === [] ? ['nullable'] : $rules;
    }

    /**
     * @param  array<int, string>  $rules
     * @return array<int, string>
     */
    protected static function makeNullable(array $rules): array
    {
        $rules = array_values(array_filter(
            $rules,
            static fn (string $rule): bool => ! in_array($rule, ['nullable', 'required'], true),
        ));

        array_unshift($rules, 'nullable');

        return $rules;
    }

    /**
     * Drop rules that would crash validation when written without parameters,
     * and complete a bare unique rule for the BREAD model's table/column.
     *
     * @param  array<string, mixed>  $field
     * @return array<int, string>
     */
    protected static function safeRules(mixed $validation, array $field, mixed $record = null, bool $completeUnique = true): array
    {
        $safe = [];

        foreach (static::splitRules($validation) as $rule) {
            $sanitized = static::sanitizeRule($rule, $field, $record, $completeUnique);

            if ($sanitized !== null) {
                $safe[] = $sanitized;
            }
        }

        // A field marked required in the definition but with an empty/unsafe
        // validation list must still be required (except booleans/password edit).
        if (! in_array('required', $safe, true) && static::requiresByDefinition($field, $record, $safe)) {
            array_unshift($safe, 'required');
        }

        return $safe === [] ? ['nullable'] : $safe;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    protected static function sanitizeRule(string $rule, array $field, mixed $record, bool $completeUnique): ?string
    {
        $parsed = static::parseRule($rule);

        if ($parsed['name'] === 'unique') {
            if (! $completeUnique) {
                return $parsed['has_parameter'] ? $rule : null;
            }

            return static::completeUniqueRule($rule, $field, $record, $parsed['has_parameter']);
        }

        if (! $parsed['has_parameter'] && in_array($parsed['name'], self::RULES_REQUIRING_PARAMETER, true)) {
            return null;
        }

        return $rule;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<int, string>  $safe
     */
    protected static function requiresByDefinition(array $field, mixed $record, array $safe): bool
    {
        if (empty($field['required'])) {
            return false;
        }

        if (in_array('nullable', $safe, true)) {
            return false;
        }

        $type = (string) ($field['type'] ?? '');

        if (in_array($type, ['toggle', 'checkbox'], true) && ($field['options'] ?? []) === []) {
            return false;
        }

        if ($type === 'password' && $record !== null) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    protected static function completeUniqueRule(string $rule, array $field, mixed $record, bool $hasParameter): ?string
    {
        $parameters = $hasParameter ? substr($rule, strpos($rule, ':') + 1) : '';
        $parts = $hasParameter ? str_getcsv($parameters, ',', '"', '\\') : [];

        if (static::hasExplicitIgnore($parts)) {
            return $rule;
        }

        $own = static::ownTableContext($field, $record);
        $table = $parts[0] ?? null;

        if (! is_string($table) || $table === '') {
            if ($own['table'] === null) {
                return null;
            }

            $qualified = (is_string($own['connection']) && $own['connection'] !== '')
                ? $own['connection'].'.'.$own['table']
                : $own['table'];

            $parts = [$qualified, (string) ($field['name'] ?? ''), 'NULL', 'NULL'];
        } elseif ($record === null || ! static::tableMatches($table, $own)) {
            return $rule;
        } elseif (! isset($parts[1]) || $parts[1] === '') {
            $parts[1] = (string) ($field['name'] ?? '');
        }

        if ($record === null) {
            return 'unique:'.implode(',', $parts);
        }

        $parts = array_pad($parts, 4, 'NULL');
        [$parts[2], $parts[3]] = static::ignoreValues($record, $own);

        return 'unique:'.implode(',', $parts);
    }

    /**
     * @param  array<int, string>  $parts
     */
    protected static function hasExplicitIgnore(array $parts): bool
    {
        return array_key_exists(2, $parts) && $parts[2] !== '' && $parts[2] !== 'NULL';
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array{table: string|null, connection: string|null, class: string|null, key_name: string|null}
     */
    protected static function ownTableContext(array $field, mixed $record): array
    {
        $modelClass = $field['model_class'] ?? null;
        $model = null;

        if (is_object($record) && $record instanceof Model) {
            $model = $record;
        } elseif (is_string($modelClass) && class_exists($modelClass)) {
            $model = new $modelClass;
        }

        return [
            'table' => $model?->getTable(),
            'connection' => $model?->getConnectionName(),
            'class' => $model !== null ? $model::class : (is_string($modelClass) ? $modelClass : null),
            'key_name' => $model?->getKeyName(),
        ];
    }

    /**
     * @param  array{table: string|null, connection: string|null, class: string|null, key_name: string|null}  $own
     */
    protected static function tableMatches(string $table, array $own): bool
    {
        if ($own['table'] === null) {
            return false;
        }

        $table = ltrim($table, '\\');
        $candidates = [$own['table']];

        if (is_string($own['connection']) && $own['connection'] !== '') {
            $candidates[] = $own['connection'].'.'.$own['table'];
        }

        foreach ($candidates as $candidate) {
            if (strcasecmp($table, $candidate) === 0) {
                return true;
            }
        }

        if (class_exists($table) && is_a($table, Model::class, true)) {
            $other = new $table;

            return $other->getTable() === $own['table']
                && ($other->getConnectionName() === $own['connection'] || $other->getConnectionName() === null);
        }

        return false;
    }

    /**
     * @param  array{table: string|null, connection: string|null, class: string|null, key_name: string|null}  $own
     * @return array{0: string, 1: string}
     */
    protected static function ignoreValues(mixed $record, array $own): array
    {
        if (is_object($record) && method_exists($record, 'getKey')) {
            $id = $record->getKey();
            $column = method_exists($record, 'getKeyName') ? $record->getKeyName() : $own['key_name'];
        } elseif (is_array($record)) {
            $column = array_key_first($record);
            $id = $column !== null ? ($record[$column] ?? null) : null;
        } elseif (is_scalar($record)) {
            $id = $record;
            $column = $own['key_name'];
        } else {
            $id = null;
            $column = $own['key_name'];
        }

        return [
            ($id !== null && $id !== '') ? (string) $id : 'NULL',
            ($column !== null && $column !== '') ? (string) $column : 'NULL',
        ];
    }

    /**
     * Human-facing attribute names for form.* keys.
     *
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<string, string>
     */
    public static function attributes(array $fields, ?string $locale = null, string $context = 'add'): array
    {
        $attributes = [];

        foreach ($fields as $field) {
            $name = $field['name'] ?? null;

            if (! is_string($name) || $name === '') {
                continue;
            }

            $label = static::fieldLabel($field, $locale);
            $attributes['form.'.$name] = $label;
            $attributes['form.'.$name.'.*'] = $label;

            static::addLocaleAttributes($attributes, $field, $name, $label);
            static::addRowAttributes($attributes, $field, $name, $locale, $context);

            if (static::hasElementRules(static::withContext($field, $context))) {
                $attributes['form.'.$name.'.*'] = $label;
            }
        }

        return $attributes;
    }

    /**
     * @param  array<string, string>  $attributes
     * @param  array<string, mixed>  $field
     */
    protected static function addLocaleAttributes(array &$attributes, array $field, string $name, string $label): void
    {
        if (! static::isTranslatable($field)) {
            return;
        }

        foreach (Translation::locales($field['locales'] ?? null) as $locale) {
            $attributes['form.'.$name.'.'.$locale] = $label;
        }
    }

    /**
     * @param  array<string, string>  $attributes
     * @param  array<string, mixed>  $field
     */
    protected static function addRowAttributes(array &$attributes, array $field, string $name, ?string $locale, string $context): void
    {
        foreach (($field['fields'] ?? []) as $subfield) {
            if (! is_array($subfield)) {
                continue;
            }

            $subName = $subfield['name'] ?? null;

            if (! is_string($subName) || $subName === '') {
                continue;
            }

            $subLabel = static::fieldLabel(static::withContext($subfield, $context), $locale);
            $attributes['form.'.$name.'.*.'.$subName] = $subLabel;
            $attributes['form.'.$name.'.*.*.'.$subName] = $subLabel;
        }
    }

    /**
     * @param  array<string, mixed>  $field
     */
    protected static function fieldLabel(array $field, ?string $locale): string
    {
        $label = $field['label'] ?? $field['name'] ?? 'field';

        return Translation::label(is_string($label) || is_array($label) ? $label : (string) ($field['name'] ?? 'field'), $field['locales'] ?? null, $locale);
    }
}
