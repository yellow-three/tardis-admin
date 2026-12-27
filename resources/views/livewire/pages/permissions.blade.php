<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Tardis\Auth\Abilities;
use Tardis\Auth\BreadAuthorization;
use Tardis\Bread\ActivityLogger;
use Tardis\Support\ModelResolver;

new #[Title('tardis::permissions.permissions')] #[Layout('tardis::layouts.admin')] class extends Component
{
    public array $permissions = [];

    public string $newName = '';

    public string $newSlug = '';

    public string $newGroup = '';

    public bool $showAddModal = false;

    public ?int $deleteId = null;

    public bool $showDeleteModal = false;

    /**
     * Runs on every request, not only on mount: Livewire keeps component state
     * between updates, so a permission revoked after the page opened must
     * still stop the next action.
     */
    public function boot(): void
    {
        $this->authorizeRoles();
    }

    /** Every public action checks for itself: component state outlives one request. */
    protected function authorizeRoles(): void
    {
        app(BreadAuthorization::class)->authorizeAbility(Abilities::ROLES);
    }

    /**
     * These permissions are written by PermissionSeeder and read by the
     * authorization plugin; deleting one would silently change who can do what.
     */
    public function isCorePermission(string $slug): bool
    {
        return in_array($slug, [...Abilities::admin(), ...Abilities::media()], true);
    }

    public function mount(): void
    {
        $this->loadPermissions();
    }

    public function loadPermissions(): void
    {
        $this->authorizeRoles();

        $this->permissions = ModelResolver::permission()::all()->toArray();
    }

    public function createPermission(): void
    {
        $this->authorizeRoles();

        $this->validate([
            'newName' => 'required|string|max:255',
            'newSlug' => 'required|string|max:255|unique:tardis_permissions,slug',
            'newGroup' => 'nullable|string|max:255',
        ], [], [
            'newName' => mb_strtolower(__('tardis::permissions.permission_name')),
            'newSlug' => mb_strtolower(__('tardis::permissions.slug')),
            'newGroup' => mb_strtolower(__('tardis::permissions.group')),
        ]);

        $permission = ModelResolver::permission()::create([
            'name' => $this->newName,
            'slug' => $this->newSlug,
            'group' => $this->newGroup ?: null,
        ]);

        app(ActivityLogger::class)->audit('tardis.permission', 'created', ['slug' => $this->newSlug], $permission->getKey());

        $this->reset(['newName', 'newSlug', 'newGroup']);
        $this->showAddModal = false;
        $this->loadPermissions();
    }

    public function confirmDelete(int $id): void
    {
        $this->authorizeRoles();

        $this->deleteId = $id;
        $this->showDeleteModal = true;
    }

    public function deletePermission(): void
    {
        $this->authorizeRoles();

        if ($this->deleteId) {
            $permission = ModelResolver::permission()::findOrFail($this->deleteId);

            if ($this->isCorePermission((string) $permission->slug)) {
                abort(403);
            }

            $permission->delete();
            app(ActivityLogger::class)->audit('tardis.permission', 'deleted', ['slug' => $permission->slug], $permission->getKey());
            $this->deleteId = null;
            $this->showDeleteModal = false;
            $this->loadPermissions();
        }
    }
}; ?>

<div>
    <x-tardis::page-header :title="__('tardis::permissions.permissions')" :description="__('tardis::permissions.manage_system_permissions')">
        <x-slot:action>
            <button wire:click="$set('showAddModal', true)" class="btn btn-primary gap-2">
                <x-tardis::icon name="plus" class="w-4 h-4" />
                {{ __('tardis::permissions.add_permission') }}
            </button>
        </x-slot:action>
    </x-tardis::page-header>

    <div class="card bg-base-100 border border-base-300">
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('tardis::permissions.name') }}</th>
                        <th scope="col">{{ __('tardis::permissions.slug') }}</th>
                        <th scope="col">{{ __('tardis::permissions.group') }}</th>
                        <th class="text-end" scope="col">{{ __('tardis::permissions.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($permissions as $permission)
                        <tr wire:key="permission-{{ $permission['id'] ?? $permission['slug'] }}">
                            <td class="font-semibold">{{ $permission['name'] }}</td>
                            <td><code class="badge badge-ghost badge-sm whitespace-nowrap">{{ $permission['slug'] }}</code></td>
                            <td>{{ $permission['group'] ?? '-' }}</td>
                            <td class="text-end">
                                @unless ($this->isCorePermission((string) $permission['slug']))
                                    <button type="button" wire:click="confirmDelete({{ $permission['id'] }})" class="btn btn-ghost btn-xs text-error" aria-label="{{ __('tardis::permissions.delete_permission') }}" title="{{ __('tardis::permissions.delete_permission') }}">
                                        <x-tardis::icon name="x-mark" class="w-4 h-4" />
                                    </button>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center py-8 text-base-content/50">{{ __('tardis::permissions.no_permissions_found') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($showAddModal)
        <dialog class="modal modal-open">
            <div class="modal-box">
                <h3 class="font-bold text-lg">{{ __('tardis::permissions.add_permission') }}</h3>
                <form wire:submit="createPermission" class="mt-4 space-y-4">
                    <label class="flex w-full flex-col gap-1">
                        <span class="text-sm font-medium">{{ __('tardis::permissions.permission_name') }}</span>
                        <input type="text" wire:model="newName" class="input w-full" autofocus />
                        @error('newName') <span class="text-error text-xs">{{ $message }}</span> @enderror
                    </label>
                    <label class="flex w-full flex-col gap-1">
                        <span class="text-sm font-medium">{{ __('tardis::permissions.slug') }}</span>
                        <input type="text" wire:model="newSlug" class="input w-full" placeholder="{{ __('tardis::permissions.slug_e_g_browse_posts') }}" />
                        @error('newSlug') <span class="text-error text-xs">{{ $message }}</span> @enderror
                    </label>
                    <label class="flex w-full flex-col gap-1">
                        <span class="text-sm font-medium">{{ __('tardis::permissions.group') }}</span>
                        <input type="text" wire:model="newGroup" class="input w-full" placeholder="{{ __('tardis::permissions.group_optional') }}" />
                        @error('newGroup') <span class="text-error text-xs">{{ $message }}</span> @enderror
                    </label>
                    <div class="modal-action">
                        <button type="button" wire:click="$set('showAddModal', false)" class="btn btn-ghost">{{ __('tardis::permissions.cancel') }}</button>
                        <button type="submit" class="btn btn-primary">{{ __('tardis::permissions.create') }}</button>
                    </div>
                </form>
            </div>
            <form method="dialog" class="modal-backdrop"><button wire:click="$set('showAddModal', false)">{{ __('tardis::permissions.close') }}</button></form>
        </dialog>
    @endif

    @if ($showDeleteModal)
        <dialog class="modal modal-open">
            <div class="modal-box">
                <h3 class="font-bold text-lg">{{ __('tardis::permissions.delete_permission') }}</h3>
                <p class="py-4">{{ __('tardis::permissions.are_you_sure_you_want_to_651a') }}</p>
                <div class="modal-action">
                    <button wire:click="$set('showDeleteModal', false)" class="btn btn-ghost">{{ __('tardis::permissions.cancel') }}</button>
                    <button wire:click="deletePermission" class="btn btn-error">{{ __('tardis::permissions.delete') }}</button>
                </div>
            </div>
            <form method="dialog" class="modal-backdrop"><button wire:click="$set('showDeleteModal', false)">{{ __('tardis::permissions.close') }}</button></form>
        </dialog>
    @endif
</div>
