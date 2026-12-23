@props(['cell'])

@if ($cell['items'] === [])
    <span class="text-base-content/40">-</span>
@else
    <span class="inline-flex flex-wrap items-center gap-1">
        @foreach ($cell['items'] as $item)
            @if ($item['url'])
                <a href="{{ $item['url'] }}" class="link link-hover">{{ $item['label'] }}</a>
            @else
                {{ $item['label'] }}
            @endif
            @unless ($loop->last)<span class="text-base-content/30">,</span>@endunless
        @endforeach
        @if ($cell['more'] > 0)
            <span class="text-base-content/60">+{{ $cell['more'] }} {{ __('tardis::bread.more') }}</span>
        @endif
    </span>
@endif
