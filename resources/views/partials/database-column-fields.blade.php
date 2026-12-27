<td>
    <input type="text" wire:model="{{ $model }}.{{ $index }}.name" class="input input-xs min-w-24" placeholder="{{ __('tardis::database.name') }}" />
</td>
<td>
    <select wire:model="{{ $model }}.{{ $index }}.type" class="select select-xs min-w-28">
        @foreach ($columnTypes as $columnType)
            <option value="{{ $columnType }}">{{ $columnType }}</option>
        @endforeach
    </select>
</td>
<td>
    <input type="text" wire:model="{{ $model }}.{{ $index }}.length" class="input input-xs min-w-24" placeholder="255" />
</td>
<td>
    <input type="text" wire:model="{{ $model }}.{{ $index }}.default" class="input input-xs min-w-24" placeholder="{{ __('tardis::database.null_2') }}" />
</td>
<td>
    <input type="checkbox" wire:model="{{ $model }}.{{ $index }}.nullable" class="toggle toggle-xs toggle-primary" />
</td>
