<?php

declare(strict_types=1);

namespace Tardis\Bread\Livewire;

use Tardis\Bread\BreadQuery;
use Tardis\Support\UserPreferences;

/**
 * The named views of a BREAD list: a user keeps the current search, sorting
 * and filters under a name and applies them again later. The page exposes
 * storedViews() through its own #[Computed] savedViews().
 */
trait SavesListViews
{
    /** The refinements a saved view keeps. */
    protected const VIEW_STATE = ['search', 'sort', 'direction', 'perPage', 'trashed', 'filters', 'columnSearch'];

    public string $viewName = '';

    /** @return array<string, array<string, mixed>> this user's saved views of this BREAD, by name */
    protected function storedViews(): array
    {
        $views = app(UserPreferences::class)->get(auth()->id(), 'list_views', []);

        return is_array($views[$this->slug] ?? null) ? $views[$this->slug] : [];
    }

    public function saveView(): void
    {
        $name = trim($this->viewName);
        $this->validate(['viewName' => ['required', 'string', 'max:60']]);

        $views = $this->savedViews;

        if (! isset($views[$name]) && count($views) >= 20) {
            $this->addError('viewName', __('tardis::bread.views.too_many'));

            return;
        }

        $views[$name] = collect(self::VIEW_STATE)->mapWithKeys(fn (string $key) => [$key => $this->{$key}])->all();
        $this->storeViews($views);
        $this->viewName = '';
        $this->dispatch('tardis-toast', message: __('tardis::bread.views.saved', ['name' => $name]), type: 'success');
    }

    public function applyView(string $name): void
    {
        $view = $this->savedViews[$name] ?? null;

        if (! is_array($view)) {
            return;
        }

        $this->search = (string) ($view['search'] ?? '');
        $this->sort = in_array($view['sort'] ?? '', $this->query()->orderable(), true) ? (string) $view['sort'] : '';
        $this->direction = ($view['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $this->perPage = in_array((int) ($view['perPage'] ?? 15), BreadQuery::PER_PAGE_OPTIONS, true) ? (int) $view['perPage'] : 15;
        $this->trashed = in_array($view['trashed'] ?? '', BreadQuery::TRASHED, true) ? (string) $view['trashed'] : 'without';
        $this->filters = array_intersect_key(array_map('boolval', (array) ($view['filters'] ?? [])), $this->query()->namedFilters());
        $this->columnSearch = array_map('strval', array_filter((array) ($view['columnSearch'] ?? []), 'is_scalar'));
        $this->selectAllMatching = false;
        $this->resetPage();
    }

    public function deleteView(string $name): void
    {
        $views = $this->savedViews;
        unset($views[$name]);
        $this->storeViews($views);
    }

    /** @param  array<string, array<string, mixed>>  $views */
    protected function storeViews(array $views): void
    {
        $preferences = app(UserPreferences::class);
        $all = (array) $preferences->get(auth()->id(), 'list_views', []);

        if ($views === []) {
            unset($all[$this->slug]);
        } else {
            $all[$this->slug] = $views;
        }

        $preferences->set(auth()->id(), 'list_views', $all);
        unset($this->savedViews);
    }
}
