@if ($readOnly)
    <div class="alert alert-warning mb-4" role="status">
        <x-tardis::icon name="lock-closed" class="w-5 h-5" />
        <span>{{ __('tardis::database.read_only_notice') }}</span>
    </div>
@endif

@if ($migrationNotice)
    <div class="alert alert-info mb-4" role="status">
        <x-tardis::icon name="document-text" class="w-5 h-5" />
        <span>{{ $migrationNotice }}</span>
    </div>
@endif
