<div class="tardis-container px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-xl font-semibold text-base-content">
            {{ __('tardis::media.edit_media') }}
        </h1>
        <a href="{{ route('tardis.media.index') }}" class="btn btn-ghost btn-sm">
            {{ __('tardis::common.back') }}
        </a>
    </div>

    @if (session('message'))
        <div class="alert alert-success mb-4" role="status"><span>{{ session('message') }}</span></div>
    @endif

    <form wire:submit="save" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <div class="card bg-base-100 shadow">
                <div class="card-body space-y-4">
                    <div class="flex flex-col gap-1">
                        <label class="label"><span class="text-sm font-medium">{{ __('tardis::media.name') }}</span></label>
                        <input type="text" wire:model="name" class="input input-bordered w-full" />
                        @error('name') <p class="text-sm text-error mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="label"><span class="text-sm font-medium">{{ __('tardis::media.original_name') }}</span></label>
                        <input type="text" wire:model="original_name" class="input input-bordered w-full" />
                        @error('original_name') <p class="text-sm text-error mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="label"><span class="text-sm font-medium">{{ __('tardis::media.alt_text') }}</span></label>
                        <input type="text" wire:model="alt_text" class="input input-bordered w-full" />
                        @error('alt_text') <p class="text-sm text-error mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="label"><span class="text-sm font-medium">{{ __('tardis::media.caption') }}</span></label>
                        <input type="text" wire:model="caption" class="input input-bordered w-full" />
                        @error('caption') <p class="text-sm text-error mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="label"><span class="text-sm font-medium">{{ __('tardis::media.description') }}</span></label>
                        <textarea wire:model="description" class="textarea textarea-bordered w-full" rows="4"></textarea>
                        @error('description') <p class="text-sm text-error mt-1">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>
        </div>

        <div>
            <div class="card bg-base-100 shadow">
                <div class="card-body space-y-4">
                    @if($media->isImage())
                        <div class="flex justify-center">
                            <img src="{{ $media->url }}?v={{ $media->updated_at?->getTimestamp() }}" alt="{{ $media->alt_text }}" class="max-h-64 rounded border border-base-300" />
                        </div>
                    @endif

                    <div class="text-sm text-base-content/70 space-y-1">
                        <div>{{ __('tardis::media.mime_type') }}: {{ $media->mime_type }}</div>
                        <div>{{ __('tardis::media.size') }}: {{ $media->formatted_size }}</div>
                        <div>{{ __('tardis::media.path') }}: {{ $media->path }}</div>
                        <div>{{ __('tardis::media.disk') }}: {{ $media->disk }}</div>
                    </div>

                    <div class="card-actions">
                        <button type="submit" class="btn btn-primary btn-block">{{ __('tardis::common.save') }}</button>
                        @if ($this->canDelete())
                            <button type="button" wire:click="delete" wire:confirm="{{ __('tardis::media.delete_confirm') }}" class="btn btn-error btn-block">{{ __('tardis::media.delete') }}</button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </form>

    @if ($this->canCropToCopy() || $this->canCropInPlace())
        @include('tardis::livewire.pages.media-edit.media-edit-crop', ['media' => $media])
    @endif

    @error('crop')
        <div class="alert alert-error mt-4">{{ $message }}</div>
    @enderror
</div>
