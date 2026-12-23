@php
    // Read from the slug on every request; it is not part of the snapshot.
    $bread = $this->bread;
@endphp
<div>
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('tardis::bread.create_record', ['name' => $bread['name'] ?? ucfirst($slug)]) }}</h1>
            <p class="text-base-content/60 mt-1">{{ __('tardis::bread.add_a_new_record_to_this_78a2') }}</p>
        </div>
    </div>

    @if ($copiedFrom !== null)
        <div class="alert alert-info mb-4" role="status">
            <x-tardis::icon name="document-duplicate" class="w-5 h-5" />
            <span>{{ __('tardis::bread.duplicate_notice', ['id' => $copiedFrom]) }}</span>
        </div>
    @endif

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
                <button type="submit" class="btn btn-primary">{{ __('tardis::bread.save') }}</button>
            </div>
        </div>
    </form>
</div>
