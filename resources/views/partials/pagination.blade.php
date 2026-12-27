{{--
    Page links of a paginated Livewire list. Livewire's own view is written for
    Tailwind's default palette and colour-scheme media query, so it ignored the
    panel theme (white buttons with light text on a dark theme).
--}}
@php
    $pageName = $paginator->getPageName();
    $current = $paginator->currentPage();
    $isFirst = $paginator->onFirstPage();
    $isLast = ! $paginator->hasMorePages();
@endphp
@if ($paginator->hasPages())
    <nav class="flex flex-wrap items-center justify-between gap-3" aria-label="{{ __('tardis::media.page_of', ['page' => $current, 'last' => $paginator->lastPage()]) }}">
        <span class="text-sm text-base-content/60">{{ __('tardis::media.page_of', ['page' => $current, 'last' => $paginator->lastPage()]) }}</span>
        <div class="join">
            <button type="button" class="btn btn-sm join-item" wire:click="previousPage(@js($pageName))" x-on:click="window.scrollTo({ top: 0 })" wire:loading.attr="disabled" @disabled($isFirst) aria-label="{{ __('tardis::media.previous_page') }}">
                <x-tardis::icon name="chevron-left" class="w-4 h-4 rtl:rotate-180" />
            </button>
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="btn btn-sm join-item btn-disabled hidden sm:inline-flex" aria-hidden="true">{{ $element }}</span>
                @else
                    @foreach ($element as $number => $url)
                        @if ($number === $current)
                            <button type="button" wire:key="{{ $pageName }}-link-{{ $number }}" class="btn btn-sm join-item btn-primary" aria-current="page">{{ $number }}</button>
                        @else
                            <button type="button" wire:key="{{ $pageName }}-link-{{ $number }}" class="btn btn-sm join-item hidden sm:inline-flex" wire:click="gotoPage({{ $number }}, @js($pageName))" x-on:click="window.scrollTo({ top: 0 })">{{ $number }}</button>
                        @endif
                    @endforeach
                @endif
            @endforeach
            <button type="button" class="btn btn-sm join-item" wire:click="nextPage(@js($pageName))" x-on:click="window.scrollTo({ top: 0 })" wire:loading.attr="disabled" @disabled($isLast) aria-label="{{ __('tardis::media.next_page') }}">
                <x-tardis::icon name="chevron-right" class="w-4 h-4 rtl:rotate-180" />
            </button>
        </div>
    </nav>
@endif
