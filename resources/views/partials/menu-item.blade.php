@props(['item', 'level' => 0])

@if ($item->isDivider)
    <li role="separator"></li>
@else
    @php
        // Children the menu builder hides stay out of the sidebar like hidden top-level items.
        $children = $item->children->reject(fn ($child) => $child->overlayHidden)->values();
        $hasChildren = $children->isNotEmpty();
        $isActive = $item->isActive();
        $isExpanded = $isActive || $children->some(fn ($child) => $child->isActive());
        // A group renders as a toggle with no href, so an item with an address
        // of its own repeats itself as the group's first link instead of
        // becoming unreachable once something is placed under it.
        $ownLink = $hasChildren && ($item->routeName !== null || ($item->url !== null && $item->url !== '#'));
        $iconStyle = $iconStyle ?? null;
    @endphp

    <li>
        @if ($hasChildren)
            <details {{ $isExpanded ? 'open' : '' }}>
                <summary aria-label="{{ $item->resolvedTitle() }}" class="{{ $isActive ? 'menu-active' : '' }} flex items-center gap-2 is-drawer-close:tooltip is-drawer-close:tooltip-right is-drawer-close:after:hidden" data-tip="{{ $item->resolvedTitle() }}">
                    @if ($item->icon)
                        @if ($iconStyle)
                            <x-dynamic-component :component="$item->icon" class="shrink-0" :style="$iconStyle" />
                        @else
                            <x-dynamic-component :component="$item->icon" class="w-5 h-5 shrink-0" />
                        @endif
                    @endif
                    <span class="tardis-sidebar-label flex items-center gap-2 flex-1 min-w-0">
                        <span class="truncate">{{ $item->resolvedTitle() }}</span>
                        @if ($item->badgeColor)
                            <span class="badge badge-{{ $item->badgeColor }} badge-sm ms-auto">
                                {{ $item->badgeValue ?? '' }}
                            </span>
                        @endif
                    </span>
                </summary>
                <ul class="is-drawer-close:hidden">
                    @if ($ownLink)
                        <li>
                            <a @if ($isActive) aria-current="page" @endif href="{{ $item->href() }}" {!! $item->newTab ? 'target="_blank" rel="noopener noreferrer"' : 'wire:navigate' !!} class="{{ $isActive ? 'menu-active' : '' }} flex items-center gap-2">
                                <span class="truncate">{{ $item->resolvedTitle() }}</span>
                            </a>
                        </li>
                    @endif
                    @foreach ($children as $child)
                        @include('tardis::partials.menu-item', ['item' => $child, 'level' => $level + 1, 'iconStyle' => $iconStyle])
                    @endforeach
                </ul>
            </details>
        @else
            <a @if ($isActive) aria-current="page" @endif aria-label="{{ $item->resolvedTitle() }}" href="{{ $item->href() }}" {!! $item->newTab ? 'target="_blank" rel="noopener noreferrer"' : 'wire:navigate' !!} class="{{ $isActive ? 'menu-active' : '' }} flex items-center gap-2 is-drawer-close:tooltip is-drawer-close:tooltip-right" data-tip="{{ $item->resolvedTitle() }}">
                @if ($item->icon)
                    @if ($iconStyle)
                        <x-dynamic-component :component="$item->icon" class="shrink-0" :style="$iconStyle" />
                    @else
                        <x-dynamic-component :component="$item->icon" class="w-5 h-5 shrink-0" />
                    @endif
                @endif
                <span class="tardis-sidebar-label flex items-center gap-2 flex-1 min-w-0">
                    <span class="truncate">{{ $item->resolvedTitle() }}</span>
                    @if ($item->badgeColor)
                        <span class="badge badge-{{ $item->badgeColor }} badge-sm ms-auto">
                            {{ $item->badgeValue ?? '' }}
                        </span>
                    @endif
                </span>
            </a>
        @endif
    </li>
@endif
