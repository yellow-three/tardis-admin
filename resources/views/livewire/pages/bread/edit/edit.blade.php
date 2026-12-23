@php
    // Read from the slug on every request; it is not part of the snapshot.
    $bread = $this->bread;
@endphp
<div>
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('tardis::bread.edit_record', ['name' => $bread['name'] ?? ucfirst($slug)]) }}</h1>
            <p class="text-base-content/60 mt-1">{{ __('tardis::bread.update_the_selected_record') }}</p>
        </div>
    </div>

    @if (session('error'))
        <div class="alert alert-error mb-4">
            <span>{{ session('error') }}</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-error mb-4">
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <form wire:submit="save" class="card bg-base-100 border border-base-300">
        <div class="card-body space-y-5">
            <x-tardis::form-tabs
                :fields="$this->formfields"
                :tabs="$bread['layout']['edit'] ?? []"
                :active-locale="$activeLocale"
                :form="$form"
                :relation-results="$this->relationResults"
            />

            <div class="card-actions justify-end">
                <a href="{{ url(trim(config('tardis.admin.prefix', 'admin'), '/').'/'.$slug) }}" class="btn btn-ghost">{{ __('tardis::bread.cancel') }}</a>
                <button type="submit" class="btn {{ $overwrite ? 'btn-warning' : 'btn-primary' }}">{{ $overwrite ? __('tardis::bread.save_anyway') : __('tardis::bread.update') }}</button>
            </div>
        </div>
    </form>
</div>
