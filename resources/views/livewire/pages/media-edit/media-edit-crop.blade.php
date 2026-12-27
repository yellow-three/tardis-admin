{{--
    Interactive crop tool for the media edit screen.

    Livewire must not morph this block while the user drags: the selection and
    the pointer listeners live in Alpine state. A finished replace arrives as
    the `media-cropped` browser event, which swaps the image with a fresh URL.
--}}
<div class="mt-6" wire:ignore>
    <div class="card bg-base-100 shadow"
         x-data="tardisImageCrop({
             src: @js($media->url.'?v='.($media->updated_at?->getTimestamp() ?? 0)),
         })"
         x-on:media-cropped.window="refresh($event.detail.url)"
         x-on:keydown.escape.window="confirmOpen ? confirmOpen = false : clear()">
        <div class="card-body space-y-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <h2 class="card-title text-base">{{ __('tardis::media.crop') }}</h2>

                <div class="flex flex-wrap items-end gap-3">
                    <label class="flex flex-col gap-1">
                        <span class="text-sm font-medium">{{ __('tardis::media.crop_aspect') }}</span>
                        <select class="select select-bordered select-sm" x-model="aspect" x-on:change="applyAspect()">
                            <option value="free">{{ __('tardis::media.crop_ratio_free') }}</option>
                            <option value="1:1">1:1</option>
                            <option value="4:3">4:3</option>
                            <option value="16:9">16:9</option>
                        </select>
                    </label>

                    <button type="button" class="btn btn-ghost btn-sm" x-on:click="clear()" x-bind:disabled="!box">
                        {{ __('tardis::media.crop_clear') }}
                    </button>
                </div>
            </div>

            <div class="relative inline-block max-w-full touch-none select-none"
                 x-ref="stage"
                 x-on:pointerdown.prevent="startSelection($event)">
                <img x-ref="image"
                     :src="src"
                     alt="{{ $media->alt_text }}"
                     draggable="false"
                     class="block max-h-96 max-w-full rounded border border-base-300"
                     x-on:load="measure()" />

                <template x-if="box">
                    <div class="absolute cursor-move border-2 border-primary bg-primary/20"
                         x-bind:style="boxStyle"
                         x-on:pointerdown.stop.prevent="startMove($event)">
                        <span class="absolute -left-1.5 -top-1.5 h-3 w-3 cursor-nwse-resize rounded-full border border-base-100 bg-primary"
                              x-on:pointerdown.stop.prevent="startResize($event, 'nw')"></span>
                        <span class="absolute -right-1.5 -top-1.5 h-3 w-3 cursor-nesw-resize rounded-full border border-base-100 bg-primary"
                              x-on:pointerdown.stop.prevent="startResize($event, 'ne')"></span>
                        <span class="absolute -bottom-1.5 -left-1.5 h-3 w-3 cursor-nesw-resize rounded-full border border-base-100 bg-primary"
                              x-on:pointerdown.stop.prevent="startResize($event, 'sw')"></span>
                        <span class="absolute -bottom-1.5 -right-1.5 h-3 w-3 cursor-nwse-resize rounded-full border border-base-100 bg-primary"
                              x-on:pointerdown.stop.prevent="startResize($event, 'se')"></span>
                    </div>
                </template>
            </div>

            <p class="text-xs text-base-content/60">{{ __('tardis::media.crop_hint') }}</p>

            <div class="flex flex-wrap gap-2">
                @if ($this->canCropToCopy())
                    <button type="button" class="btn btn-primary btn-sm" data-crop-save-copy x-on:click="saveCopy()" x-bind:disabled="busy || !box">
                        {{ __('tardis::media.crop_save_copy') }}
                    </button>
                @endif
                @if ($this->canCropInPlace())
                    <button type="button" class="btn btn-warning btn-sm" data-crop-save-replace x-on:click="confirmOpen = true" x-bind:disabled="busy || !box">
                        {{ __('tardis::media.crop_replace') }}
                    </button>
                @endif
            </div>
        </div>

        <template x-if="confirmOpen">
            <div class="modal modal-open" role="dialog" aria-modal="true">
                <div class="modal-box">
                    <h3 class="text-lg font-semibold">{{ __('tardis::media.crop_replace_confirm_title') }}</h3>
                    <p class="py-4 text-sm">{{ __('tardis::media.crop_replace_confirm') }}</p>
                    <div class="modal-action">
                        <button type="button" class="btn btn-ghost" x-on:click="confirmOpen = false">
                            {{ __('tardis::media.cancel') }}
                        </button>
                        <button type="button" class="btn btn-error" x-on:click="saveReplace()">
                            {{ __('tardis::media.crop_replace') }}
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </div>
</div>
