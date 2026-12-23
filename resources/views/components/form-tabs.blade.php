@props(['fields', 'tabs' => [], 'activeLocale' => null, 'form' => [], 'relationResults' => []])

{{--
    Render a BREAD form, optionally grouped into the layout's edit tabs.
    Without tabs the fields are emitted exactly as before. With tabs every
    field stays in the DOM (Alpine only hides inactive panels), fields in no
    tab land in a final "Other" tab, a tab holding a validation error is
    marked and the first such tab opens.
--}}
@php
    $fields = array_values($fields);
    $configuredTabs = array_values(array_filter((array) $tabs, fn ($tab) => is_array($tab)));

    $byName = [];
    foreach ($fields as $formField) {
        $byName[$formField->name] = $formField;
    }

    $groups = [];
    $assigned = [];

    if ($configuredTabs !== []) {
        foreach ($configuredTabs as $tab) {
            $tabFields = [];

            foreach ((array) ($tab['fields'] ?? []) as $name) {
                if (is_string($name) && isset($byName[$name]) && ! isset($assigned[$name])) {
                    $tabFields[] = $byName[$name];
                    $assigned[$name] = true;
                }
            }

            if ($tabFields !== []) {
                $positions = array_flip(array_map(fn ($formField) => $formField->name, $fields));
                usort($tabFields, fn ($a, $b) => ($positions[$a->name] ?? 0) <=> ($positions[$b->name] ?? 0));
                $groups[] = ['name' => (string) ($tab['name'] ?? ''), 'fields' => $tabFields];
            }
        }

        $other = [];
        foreach ($fields as $formField) {
            if (! isset($assigned[$formField->name])) {
                $other[] = $formField;
            }
        }

        if ($other !== []) {
            $groups[] = ['name' => __('tardis::bread.other_fields'), 'fields' => $other];
        }
    }

    $errorKeys = array_keys($errors->getMessages());
    $hasError = function (array $tabFields) use ($errorKeys): bool {
        foreach ($tabFields as $formField) {
            $prefix = 'form.'.$formField->name;

            foreach ($errorKeys as $key) {
                if ($key === $prefix || str_starts_with($key, $prefix.'.')) {
                    return true;
                }
            }
        }

        return false;
    };

    $initial = 0;
    foreach ($groups as $index => $group) {
        if ($hasError($group['fields'])) {
            $initial = $index;
            break;
        }
    }
@endphp

@if ($groups === [])
    @foreach ($fields as $formField)
        <x-tardis::form-field :field="$formField" :active-locale="$activeLocale" :context="['relationOptions' => $relationResults[$formField->name] ?? [], 'value' => $form[$formField->name] ?? null]" />
    @endforeach
@else
    <div x-data="{ active: {{ $initial }} }" data-form-tabs>
        <div role="tablist" class="tabs tabs-box tabs-sm w-fit mb-5">
            @foreach ($groups as $index => $group)
                @php($tabError = $hasError($group['fields']))
                <button
                    type="button"
                    role="tab"
                    x-on:click="active = {{ $index }}"
                    class="tab {{ $initial === $index ? 'tab-active' : '' }} {{ $tabError ? 'text-error' : '' }}"
                    :class="active === {{ $index }} ? 'tab-active' : ''"
                    @if ($tabError) aria-invalid="true" data-has-error="true" @endif
                    data-form-tab="{{ $index }}"
                >{{ $group['name'] }}@if ($tabError) <span class="badge badge-error badge-xs" aria-hidden="true">!</span>@endif</button>
            @endforeach
        </div>

        @foreach ($groups as $index => $group)
            <div
                role="tabpanel"
                x-show="active === {{ $index }}"
                @if ($initial !== $index) style="display: none" @endif
                data-form-tab-panel="{{ $index }}"
                class="space-y-5"
            >
                @foreach ($group['fields'] as $formField)
                    <x-tardis::form-field :field="$formField" :active-locale="$activeLocale" :context="['relationOptions' => $relationResults[$formField->name] ?? [], 'value' => $form[$formField->name] ?? null]" />
                @endforeach
            </div>
        @endforeach
    </div>
@endif
