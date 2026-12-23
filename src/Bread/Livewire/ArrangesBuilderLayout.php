<?php

declare(strict_types=1);

namespace Tardis\Bread\Livewire;

/**
 * The BREAD builder's read and browse layouts: which fields each shows, in
 * which order and how wide.
 */
trait ArrangesBuilderLayout
{
    /**
     * Give a loaded definition the shape the builder edits: fields and browse
     * columns keyed by field name. A definition may store both as plain lists,
     * and an older builder saved positions instead of names for those.
     *
     * @param  array<string, mixed>  $layout
     */
    protected function loadLayout(array $layout): void
    {
        $fields = [];

        foreach ($this->fieldConfig as $key => $field) {
            // A flag a definition leaves out counts as on; show it ticked.
            foreach (['browse', 'read', 'edit', 'add'] as $flag) {
                $field[$flag] ??= true;
            }

            $fields[(string) ($field['name'] ?? $key)] = $field;
        }

        $this->fieldConfig = $fields;
        $names = array_keys($fields);
        $named = fn (mixed $entry): mixed => is_int($entry) ? ($names[$entry] ?? null) : $entry;
        $list = $layout['list'] ?? [];
        $browse = ($layout['browse'] ?? []) ?: $list;

        // A list naming its columns shows exactly those, in that order.
        $this->browseColumns = $this->browseMap($list !== [] && array_is_list($list) ? $list : $browse, $names);
        $this->readLayout = array_values(array_filter(array_map($named, ($layout['read'] ?? []) ?: ($layout['view'] ?? []))));
        $this->fieldOrder = array_values(array_filter(array_map($named, $layout['field_order'] ?? [])));
    }

    /**
     * @param  array<int|string, mixed>  $layout
     * @param  list<string>  $names
     * @return array<string, mixed>
     */
    protected function browseMap(array $layout, array $names): array
    {
        if ($layout === [] || ! array_is_list($layout)) {
            return $layout;
        }

        $map = [];

        foreach ($layout as $position => $entry) {
            $name = is_string($entry) ? $entry : ($entry['name'] ?? $names[$position] ?? null);

            if (is_string($name)) {
                $map[$name] = is_array($entry) ? $entry + ['visible' => true] : ['visible' => true];
            }
        }

        foreach ($names as $name) {
            $map[$name] ??= ['visible' => false];
        }

        return $map;
    }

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
                // A column of its own (an accessor) has no field but a name.
                if (is_array($config) && isset($config['name'])) {
                    $browse[$key] = $config;
                }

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
}
