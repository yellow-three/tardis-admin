@if ($subfields === [])
    <div class="border border-base-300 rounded-lg p-4 text-sm text-base-content/60">
        {{ __('tardis::bread.related_items_will_be_managed_here') }}
    </div>
@else
    @include('tardis::formfields.repeater')
    @if (! $readonly && ! $disabled)
        <span class="text-base-content/60 text-xs">{{ __('tardis::bread.child_rows_deleted_on_save') }}</span>
    @endif
@endif
