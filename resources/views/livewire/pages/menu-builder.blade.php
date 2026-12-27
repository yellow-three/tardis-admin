<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Tardis\Auth\Abilities;
use Tardis\Auth\BreadAuthorization;
use Tardis\Bread\ActivityLogger;
use Tardis\Menu\MenuItem;
use Tardis\Menu\MenuManager;
use Tardis\Plugins\PluginManager;
use Tardis\Menu\MenuOverlay;

new #[Title('tardis::menu_builder.title')] #[Layout('tardis::layouts.admin')] class extends Component
{
    public string $linkTitle = '';

    public string $linkUrl = '';

    public string $linkIcon = '';

    public string $linkSection = '';

    public string $linkPermission = '';

    public bool $linkNewTab = false;

    /** Runs on every request: the ability can be revoked while the page is open. */
    public function boot(): void
    {
        app(BreadAuthorization::class)->authorizeAbility(Abilities::MENUS);
    }

    /**
     * Every top-level item the user may see, including those the overlay
     * hides, in order, each with the items the builder placed under it.
     *
     * "title" is what the row shows for the active locale; "rawTitle" is the
     * title as stored, so rename() can write a locale back into a map instead
     * of flattening it. "hasChildren" counts children code defined as well:
     * such an item cannot go under another one.
     *
     * @return array<int, array{id: string, title: string, rawTitle: string|array, section: ?string, hidden: bool, custom: bool, icon: ?string, parent: ?string, hasChildren: bool, children: array<int, array<string, mixed>>}>
     */
    public function rows(): array
    {
        // The sidebar may have built the menu in this request already; build
        // it again so the rows show the choices just saved.
        $menu = app(MenuManager::class);
        $menu->forgetCollected();
        $menu->collectFromPlugins(app(PluginManager::class));

        return $menu->all(withHidden: true)
            ->reject(fn ($item) => $item->isDivider)
            ->map(fn ($item) => $this->row($item) + [
                'hasChildren' => $item->children->isNotEmpty(),
                'children' => $item->children
                    ->filter(fn ($child) => $child->overlayParent !== null)
                    ->map(fn ($child) => $this->row($child) + ['hasChildren' => false, 'children' => []])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /** @return array{id: string, title: string, rawTitle: string|array, section: ?string, hidden: bool, custom: bool, icon: ?string, parent: ?string} */
    protected function row(MenuItem $item): array
    {
        return [
            'id' => $item->id(),
            'title' => $item->resolvedTitle(),
            'rawTitle' => $item->title,
            'section' => $item->section,
            'hidden' => $item->overlayHidden,
            'custom' => str_starts_with($item->id(), 'custom-'),
            'icon' => $item->icon,
            'parent' => $item->overlayParent,
        ];
    }

    /**
     * The rows and their children in one list, keyed by id.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function flatRows(): array
    {
        $flat = [];

        foreach ($this->rows() as $row) {
            $flat[$row['id']] = $row;

            foreach ($row['children'] as $child) {
                $flat[$child['id']] = $child;
            }
        }

        return $flat;
    }

    public function toggle(string $id): void
    {
        $current = app(MenuOverlay::class)->items()[$id]['hidden'] ?? false;

        app(MenuOverlay::class)->change($id, ['hidden' => ! $current]);
        $this->audit($current ? 'item_shown' : 'item_hidden', ['item' => $id]);
    }

    /**
     * Retitle an item.
     *
     * A title stored as a locale map is written back as a map with only the
     * active locale replaced, so renaming in one language leaves the other
     * translations standing instead of collapsing them to that one string.
     */
    public function rename(string $id, string $title): void
    {
        $raw = $this->flatRows()[$id]['rawTitle'] ?? null;

        if (! is_array($raw)) {
            app(MenuOverlay::class)->change($id, ['title' => $title]);
            $this->audit('item_renamed', ['item' => $id, 'title' => $title]);

            return;
        }

        $map = [];

        foreach ($raw as $locale => $translation) {
            if (is_scalar($translation)) {
                $map[(string) $locale] = (string) $translation;
            }
        }

        $map[app()->getLocale()] = $title;

        app(MenuOverlay::class)->change($id, ['title' => $map]);
        $this->audit('item_renamed', ['item' => $id, 'title' => $title]);
    }

    public function resection(string $id, string $section): void
    {
        app(MenuOverlay::class)->change($id, ['section' => $section]);
        $this->audit('item_moved_to_section', ['item' => $id, 'section' => $section]);
    }

    /**
     * Put an item at a position in a list: the top level when $parent is
     * empty, else the children of that top-level item. Called by the drag
     * handles (wire:sort passes the item, the new position and the list's
     * group id) and by the buttons and the parent picker.
     *
     * One level only: an item with children of its own stays at the top
     * level, and nothing goes under a child or under itself.
     */
    public function sortItem(string $id, int $position, string $parent = ''): void
    {
        $rows = $this->rows();
        $flat = $this->flatRows();
        $topIds = array_column($rows, 'id');

        if (! isset($flat[$id])) {
            return;
        }

        if ($parent !== '' && ($parent === $id || ! in_array($parent, $topIds, true) || $flat[$id]['hasChildren'])) {
            return;
        }

        $lists = ['' => $topIds];

        foreach ($rows as $row) {
            $lists[$row['id']] = array_column($row['children'], 'id');
        }

        $current = (string) ($flat[$id]['parent'] ?? '');
        $lists[$current] = array_values(array_diff($lists[$current], [$id]));

        $target = $lists[$parent];
        array_splice($target, max(0, min($position, count($target))), 0, [$id]);

        // Spread the orders out so a later move has room between neighbours.
        $changes = [];

        foreach ($target as $index => $itemId) {
            $changes[$itemId] = ['order' => ($index + 1) * 10];
        }

        $changes[$id]['parent'] = $parent;

        app(MenuOverlay::class)->changeMany($changes);
        $this->audit('item_moved', ['item' => $id, 'parent' => $parent !== '' ? $parent : null]);
    }

    /** Place an item last under another one, or back at the top level with ''. */
    public function setParent(string $id, string $parent): void
    {
        if ((string) ($this->flatRows()[$id]['parent'] ?? '') === $parent) {
            return;
        }

        $this->sortItem($id, PHP_INT_MAX, $parent);
    }

    /** Move an item one place up or down among its siblings. */
    public function move(string $id, int $direction): void
    {
        $row = $this->flatRows()[$id] ?? null;

        if ($row === null) {
            return;
        }

        $parent = (string) ($row['parent'] ?? '');
        $rows = $this->rows();
        $siblings = $parent === ''
            ? array_column($rows, 'id')
            : array_column(collect($rows)->firstWhere('id', $parent)['children'] ?? [], 'id');

        $from = array_search($id, $siblings, true);
        $to = $from === false ? false : $from + ($direction < 0 ? -1 : 1);

        if ($from === false || $to < 0 || $to >= count($siblings)) {
            return;
        }

        $this->sortItem($id, $to, $parent);
    }

    public function addLink(): void
    {
        $this->resetErrorBag();

        if (trim($this->linkIcon) !== '' && ! app(MenuManager::class)->hasIcon(trim($this->linkIcon))) {
            $this->addError('linkIcon', __('tardis::menu_builder.unknown_icon', ['icon' => trim($this->linkIcon)]));

            return;
        }

        try {
            app(MenuOverlay::class)->addCustom([
                'title' => $this->linkTitle,
                'url' => $this->linkUrl,
                'icon' => $this->linkIcon,
                'section' => $this->linkSection,
                'permission' => $this->linkPermission,
                'new_tab' => $this->linkNewTab,
            ]);
        } catch (InvalidArgumentException) {
            $this->addError('linkUrl', __('tardis::menu_builder.invalid_link'));

            return;
        }

        $this->audit('link_added', ['title' => $this->linkTitle, 'url' => $this->linkUrl]);
        $this->reset('linkTitle', 'linkUrl', 'linkIcon', 'linkSection', 'linkPermission', 'linkNewTab');
    }

    public function removeLink(string $id): void
    {
        app(MenuOverlay::class)->removeCustom($id);
        $this->audit('link_removed', ['item' => $id]);
    }

    public function resetMenu(): void
    {
        app(MenuOverlay::class)->reset();
        $this->audit('menu_reset');
    }

    /**
     * @param  array<string, mixed>  $values
     */
    protected function audit(string $action, array $values = []): void
    {
        app(ActivityLogger::class)->audit('tardis.admin_menu', $action, $values);
        // Every change is audited, and every change shows in the sidebar.
        $this->dispatch('tardis-menu-changed');
    }
}; ?>

<div>
    <x-tardis::page-header :title="__('tardis::menu_builder.title')" :description="__('tardis::menu_builder.description')" />

    @include('tardis::partials.menu-tabs', ['active' => 'admin'])

    <x-tardis::card :title="__('tardis::menu_builder.items')" class="mb-6">
        <x-slot name="actions">
            <button type="button" wire:click="resetMenu" wire:confirm="{{ __('tardis::menu_builder.confirm_reset') }}" class="btn btn-ghost btn-sm">{{ __('tardis::menu_builder.reset') }}</button>
        </x-slot>

        <p class="mb-4 text-sm text-base-content/70">{{ __('tardis::menu_builder.drag_hint') }}</p>

        @php($rows = $this->rows())

        <ul wire:sort="sortItem" wire:sort:group="admin-menu" wire:sort:group-id="" class="flex flex-col gap-2" aria-label="{{ __('tardis::menu_builder.items') }}">
            @foreach ($rows as $row)
                <li wire:sort:item="{{ $row['id'] }}" wire:key="menu-{{ $row['id'] }}" data-menu-item="{{ $row['id'] }}" class="rounded-box border border-base-300 bg-base-100">
                    @include('tardis::partials.menu-builder-row', ['row' => $row, 'rows' => $rows, 'child' => false])

                    <ul wire:sort="sortItem" wire:sort:group="admin-menu" wire:sort:group-id="{{ $row['id'] }}" data-menu-children="{{ $row['id'] }}" class="ms-8 me-2 mb-2 flex min-h-3 flex-col gap-2" aria-label="{{ __('tardis::menu_builder.children_of', ['title' => $row['title']]) }}">
                        @foreach ($row['children'] as $childRow)
                            <li wire:sort:item="{{ $childRow['id'] }}" wire:key="menu-{{ $childRow['id'] }}" data-menu-item="{{ $childRow['id'] }}" class="rounded-box border border-base-300 bg-base-200/40">
                                @include('tardis::partials.menu-builder-row', ['row' => $childRow, 'rows' => $rows, 'child' => true])
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ul>
    </x-tardis::card>

    <x-tardis::card :title="__('tardis::menu_builder.add_link')">
        <form wire:submit="addLink" class="grid gap-4 md:grid-cols-2">
            <label class="flex flex-col gap-1">
                <span class="font-medium">{{ __('tardis::menu_builder.title_label') }}</span>
                <input type="text" wire:model="linkTitle" class="input w-full" required />
            </label>
            <label class="flex flex-col gap-1">
                <span class="font-medium">{{ __('tardis::menu_builder.url') }}</span>
                <input type="text" wire:model="linkUrl" class="input w-full" placeholder="https://… or /docs" required />
                @error('linkUrl') <span class="text-error text-sm">{{ $message }}</span> @enderror
            </label>
            <label class="flex flex-col gap-1">
                <span class="font-medium">{{ __('tardis::menu_builder.icon') }}</span>
                <input type="text" wire:model="linkIcon" class="input w-full" placeholder="link" />
                @error('linkIcon') <span class="text-error text-xs">{{ $message }}</span> @enderror
            </label>
            <label class="flex flex-col gap-1">
                <span class="font-medium">{{ __('tardis::menu_builder.section') }}</span>
                <input type="text" wire:model="linkSection" class="input w-full" />
            </label>
            <label class="flex flex-col gap-1">
                <span class="font-medium">{{ __('tardis::menu_builder.permission') }}</span>
                <input type="text" wire:model="linkPermission" class="input w-full" placeholder="browse posts" />
            </label>
            <label class="flex items-center gap-3 self-end">
                <input type="checkbox" wire:model="linkNewTab" class="checkbox" />
                <span>{{ __('tardis::menu_builder.new_tab') }}</span>
            </label>
            <div class="md:col-span-2">
                <button type="submit" class="btn btn-primary">{{ __('tardis::menu_builder.add_link') }}</button>
            </div>
        </form>
    </x-tardis::card>
</div>
