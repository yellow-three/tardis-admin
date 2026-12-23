<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use Tardis\Formfields\Formfield;

class TagsField extends Formfield
{
    protected array $configurable = ['suggestions'];

    public array $suggestions = [];

    public function suggestions(array $suggestions): self
    {
        $this->suggestions = $suggestions;

        return $this;
    }

    public function edit(mixed $value): mixed
    {
        if (is_array($value)) {
            $items = array_values(array_filter(array_map(static fn ($item) => is_scalar($item) ? trim((string) $item) : '', $value), static fn (string $item): bool => $item !== ''));

            return $items === [] ? '' : implode(', ', $items);
        }

        return $value;
    }

    public function store(mixed $value): mixed
    {
        if (! $this->storedAsArray()) {
            return $value;
        }

        return $this->normalizeList($value);
    }

    public function update(mixed $value, mixed $old): mixed
    {
        if (! $this->storedAsArray()) {
            return $value;
        }

        return $this->normalizeList($value);
    }

    protected function storedAsArray(): bool
    {
        $cast = trim((string) $this->modelCast);

        if ($cast === '') {
            return false;
        }

        $parts = explode(':', $cast, 2);
        $name = strtolower($parts[0]);

        if ($name === 'encrypted') {
            $inner = strtolower(trim(explode(':', $parts[1] ?? '')[0]));

            return in_array($inner, ['array', 'json', 'collection'], true);
        }

        $name = strtolower(class_basename($parts[0]));

        return in_array($name, ['array', 'json', 'collection', 'asarrayobject', 'ascollection'], true);
    }

    /**
     * @return array<int, string>
     */
    protected function normalizeList(mixed $value): array
    {
        $items = is_array($value) ? $value : explode(',', is_scalar($value) ? (string) $value : '');
        $result = [];

        foreach ($items as $item) {
            if (! is_scalar($item)) {
                continue;
            }

            $text = trim((string) $item);

            if ($text === '' || in_array($text, $result, true)) {
                continue;
            }

            $result[] = $text;
        }

        return $result;
    }

    public function type(): string
    {
        return 'tags';
    }

    public function render(): string
    {
        return 'tardis::formfields.tags';
    }

    protected function extraViewData(): array
    {
        return [
            'suggestions' => $this->suggestions,
        ];
    }
}
