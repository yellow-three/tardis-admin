@php
    $menuManager = app(\Tardis\Menu\MenuManager::class);
    $pluginManager = app(\Tardis\Plugins\PluginManager::class);
    $menuManager->collectFromPlugins($pluginManager);
    $items = $menuManager->tree();
    $panelSettings = app(\Tardis\Settings\SettingsManager::class);
    $sidebarTitle = $panelSettings->customized('admin.sidebar-title');
    $sidebarDescription = $panelSettings->customized('admin.sidebar-description');
    $iconStepRaw = $panelSettings->customized('admin.icon-size');
    $menuIconStyle = null;
    if (is_numeric($iconStepRaw)) {
        $iconStep = max(4, min(8, (int) $iconStepRaw));
        $menuIconStyle = 'width: calc(var(--spacing) * '.$iconStep.'); height: calc(var(--spacing) * '.$iconStep.')';
    }
@endphp

<div class="drawer-side z-40 is-drawer-close:overflow-visible">
    <label for="tardis-drawer" aria-label="{{ __('tardis::shell.close_sidebar') }}" class="drawer-overlay"></label>

    <aside aria-label="{{ __('tardis::shell.main_navigation') }}" class="bg-base-100 min-h-full flex flex-col border-e border-base-300 transition-[width] duration-200 is-drawer-close:w-18 is-drawer-open:w-68">
        <div class="px-3 h-16 flex items-center gap-3 border-b border-base-300 is-drawer-close:justify-center">
            <div class="bg-primary text-primary-content rounded-lg w-9 h-9 flex items-center justify-center shrink-0 shadow-sm">
                <span class="font-bold text-lg leading-none">T</span>
            </div>
            <div class="tardis-sidebar-label min-w-0">
                <p class="font-bold text-sm leading-tight tracking-tight">{{ $sidebarTitle ?? __('tardis::shell.brand.name') }}</p>
                <p class="text-[11px] leading-tight text-base-content/60 truncate">{{ $sidebarDescription ?? __('tardis::shell.brand.panel') }}</p>
            </div>
        </div>

        <div id="tardis-sidebar-menu" class="min-h-0 flex-1 overflow-y-auto px-2 py-4 is-drawer-close:overflow-visible">
            @php
                $sections = $items->groupBy(fn ($item) => $item->section ?? '__general__');
            @endphp

            @foreach ($sections as $sectionName => $sectionItems)
                @if ($sectionName !== '__general__')
                    <div class="tardis-sidebar-label mb-2 px-2 pt-3">
                        <p class="text-[11px] font-semibold uppercase tracking-widest text-base-content/45">{{ $sectionName }}</p>
                    </div>
                @endif

                <ul class="menu menu-md w-full gap-1 mb-2">
                    @foreach ($sectionItems as $item)
                        @include('tardis::partials.menu-item', ['item' => $item, 'level' => 0, 'iconStyle' => $menuIconStyle])
                    @endforeach
                </ul>
            @endforeach
        </div>

        @php
            $user = \Tardis\Support\PanelUser::current();
            $userName = \Tardis\Support\PanelUser::name($user);
            $userAvatar = \Tardis\Support\PanelUser::avatar($user);
            $userInitial = mb_strtoupper(mb_substr($userName, 0, 1));
        @endphp

        <div class="border-t border-base-300 p-2">
            <div
               data-tip="{{ $userName }}"
               class="flex items-center gap-3 p-2 rounded-lg is-drawer-close:tooltip is-drawer-close:tooltip-right is-drawer-close:justify-center">
                @if ($userAvatar)
                    <div class="avatar shrink-0">
                        <div class="rounded-full w-9">
                            <img src="{{ $userAvatar }}" alt="" />
                        </div>
                    </div>
                @else
                    <div class="avatar avatar-placeholder shrink-0">
                        <div class="bg-neutral text-neutral-content rounded-full w-9">
                            <span class="text-sm font-medium">{{ $userInitial }}</span>
                        </div>
                    </div>
                @endif
                <div class="flex-1 min-w-0 tardis-sidebar-label">
                    <p class="font-medium text-sm truncate">{{ $userName }}</p>
                    <p class="text-[11px] text-base-content/60 truncate">{{ $user?->email }}</p>
                </div>
            </div>
        </div>
    </aside>
</div>
