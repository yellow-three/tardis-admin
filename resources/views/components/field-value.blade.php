@props(['field', 'value', 'text' => null, 'imageDash' => false])

@php($fallback = $text ?? $value)

@if ($field instanceof \Tardis\Formfields\Types\ImageField)
    @if ($imageUrl = $field->thumbnailUrlFor($value))
        <img src="{{ $imageUrl }}" alt="" class="h-8 w-8 rounded-box object-cover border border-base-300" loading="lazy" />
    @elseif ($imageDash)
        <span class="text-base-content/40">-</span>
    @else
        {{ \Tardis\Formfields\Formfield::text($fallback) ?? '-' }}
    @endif
@elseif ($field && $field->type() === 'color')
    @if (is_string($value) && $value !== '' && \Tardis\Theme\Theme::isSafeColor($value))
        <span class="inline-flex items-center gap-2">
            <span class="h-4 w-4 shrink-0 rounded-box border border-base-300" style="background-color: {{ $value }}"></span>
            <span class="font-mono">{{ $value }}</span>
        </span>
    @else
        {{ \Tardis\Formfields\Formfield::text($fallback) ?? '-' }}
    @endif
@endif
