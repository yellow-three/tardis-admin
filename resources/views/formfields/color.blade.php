<div class="flex items-center gap-3" x-data="{ color: @entangle($model).live }">
    <input type="color" id="{{ $id }}" x-bind:value="color || '#000000'" x-on:input="color = $event.target.value" @disabled($disabled) class="h-10 w-16 cursor-pointer rounded border border-base-300 bg-base-100 p-1" />
    <input type="text" x-model="color" @disabled($disabled) placeholder="#000000" class="input w-32 font-mono" />
</div>
