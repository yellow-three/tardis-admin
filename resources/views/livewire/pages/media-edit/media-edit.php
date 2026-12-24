<?php

use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Tardis\Auth\Abilities;
use Tardis\Auth\BreadAuthorization;
use Tardis\Media\ImageProcessor;
use Tardis\Media\MediaManager;
use Tardis\Models\Media;
use Tardis\Support\ModelResolver;

new #[Title('tardis::media.edit_media')] #[Layout('tardis::layouts.admin')] class extends Component
{
    #[Locked]
    public int $media_id;

    public string $name = '';

    public string $original_name = '';

    public ?string $alt_text = null;

    public ?string $caption = null;

    public ?string $description = null;

    public ?Media $media = null;

    /** Whether the crop tool is shown: a raster image GD can read, except GIF. */
    public bool $canCrop = false;

    public function boot(): void
    {
        app(BreadAuthorization::class)->authorizeAbility(Abilities::MEDIA_RENAME);
    }

    public function mount(int $id): void
    {
        $this->media_id = $id;
        $this->media = ModelResolver::media()::findOrFail($id);
        $this->name = $this->media->name;
        $this->original_name = $this->media->original_name;
        $this->alt_text = $this->media->alt_text;
        $this->caption = $this->media->caption;
        $this->description = $this->media->description;

        // GIF is left out on purpose: GD reads only its first frame, so
        // cropping one would silently drop the animation.
        $this->canCrop = $this->media->mime_type !== 'image/gif'
            && app(ImageProcessor::class)->supports($this->media->mime_type);
    }

    /** Cropping into a new file is an upload. */
    public function canCropToCopy(): bool
    {
        return $this->canCrop && app(BreadAuthorization::class)->allowsAbility(Abilities::MEDIA_UPLOAD);
    }

    /** Replacing the original destroys it, so it needs the delete ability. */
    public function canCropInPlace(): bool
    {
        return $this->canCrop && $this->canDelete();
    }

    public function canDelete(): bool
    {
        return app(BreadAuthorization::class)->allowsAbility(Abilities::MEDIA_DELETE);
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => 'required|string|max:255',
            'original_name' => 'required|string|max:255',
            'alt_text' => 'nullable|string|max:255',
            'caption' => 'nullable|string|max:255',
            'description' => 'nullable|string',
        ]);

        $this->media->update($validated);
        app(MediaManager::class)->audit('updated', ['path' => $this->media->path] + $validated, $this->media_id);

        $this->dispatch('tardis-toast', message: __('tardis::media.updated_successfully'), type: 'success');
    }

    /**
     * Write the crop next to the original and open the new row, the way an
     * upload would: same disk and folder, copied metadata, own thumbnail.
     */
    public function cropAsCopy(int $x, int $y, int $width, int $height): void
    {
        app(BreadAuthorization::class)->authorizeAbility(Abilities::MEDIA_UPLOAD);

        if (! $this->media instanceof Media) {
            return;
        }

        $bytes = $this->croppedBytes($x, $y, $width, $height);

        if ($bytes === null) {
            return;
        }

        $storage = Storage::disk($this->media->disk);
        $directory = dirname($this->media->path);
        $directory = $directory === '.' ? '' : $directory.'/';
        $extension = pathinfo($this->media->path, PATHINFO_EXTENSION);

        $manager = app(MediaManager::class);
        $name = $manager->uniqueName(
            pathinfo($this->media->path, PATHINFO_FILENAME).'-cropped'.($extension !== '' ? '.'.$extension : ''),
            $directory,
        );

        $path = $directory.$name;
        $storage->put($path, $bytes);

        $media = ModelResolver::media()::create([
            'name' => $name,
            'original_name' => $name,
            'path' => $path,
            'disk' => $this->media->disk,
            'mime_type' => $this->media->mime_type,
            'size' => strlen($bytes),
            'alt_text' => $this->media->alt_text,
            'caption' => $this->media->caption,
            'description' => $this->media->description,
            'collection' => $this->media->collection,
            'created_by' => auth()->id(),
        ]);

        $manager->makeThumbnail($media);
        $manager->audit('cropped', ['from' => $this->media->path, 'path' => $path], $media->getKey());

        session()->flash('message', __('tardis::media.cropped_successfully'));
        $this->redirectRoute('tardis.media.edit', ['id' => $media->getKey()]);
    }

    /**
     * Replace the original's pixels. The old thumbnail is removed first so a
     * failed regeneration cannot leave it pointing at a stale image.
     */
    public function cropReplace(int $x, int $y, int $width, int $height): void
    {
        app(BreadAuthorization::class)->authorizeAbility(Abilities::MEDIA_RENAME);
        app(BreadAuthorization::class)->authorizeAbility(Abilities::MEDIA_DELETE);

        if (! $this->media instanceof Media) {
            return;
        }

        $bytes = $this->croppedBytes($x, $y, $width, $height);

        if ($bytes === null) {
            return;
        }

        $storage = Storage::disk($this->media->disk);

        if (is_string($this->media->thumbnail_path) && $this->media->thumbnail_path !== '') {
            $storage->delete($this->media->thumbnail_path);
            $this->media->forceFill(['thumbnail_path' => null])->save();
        }

        $storage->put($this->media->path, $bytes);
        $this->media->forceFill(['size' => strlen($bytes)])->save();

        $manager = app(MediaManager::class);
        $manager->makeThumbnail($this->media);
        $manager->audit('cropped', ['path' => $this->media->path], $this->media_id);
        $this->media->refresh();

        $this->dispatch('media-cropped', url: $this->media->url.'?v='.$this->media->updated_at?->getTimestamp());
        $this->dispatch('tardis-toast', message: __('tardis::media.cropped_successfully'), type: 'success');
    }

    /**
     * Validate the box against the file's real size with GD and return the
     * encoded crop. Every failure records a translation on the "crop" error
     * key, so the screen can show it without writing anything.
     */
    private function croppedBytes(int $x, int $y, int $width, int $height): ?string
    {
        $processor = app(ImageProcessor::class);
        $mimeType = (string) $this->media->mime_type;

        if ($mimeType === 'image/gif' || ! $processor->supports($mimeType)) {
            $this->addError('crop', __('tardis::media.crop_unsupported'));

            return null;
        }

        $storage = Storage::disk($this->media->disk);

        if (! $storage->exists($this->media->path)) {
            $this->addError('crop', __('tardis::media.crop_missing'));

            return null;
        }

        $contents = (string) $storage->get($this->media->path);
        $size = $processor->dimensions($contents);

        if ($size === null) {
            $this->addError('crop', __('tardis::media.crop_unreadable'));

            return null;
        }

        [$naturalWidth, $naturalHeight] = $size;

        if ($x < 0 || $y < 0 || $width < 1 || $height < 1
            || $x + $width > $naturalWidth || $y + $height > $naturalHeight) {
            $this->addError('crop', __('tardis::media.crop_out_of_bounds', [
                'width' => $naturalWidth,
                'height' => $naturalHeight,
            ]));

            return null;
        }

        $bytes = $processor->crop($contents, $mimeType, $x, $y, $width, $height);

        if ($bytes === null) {
            $this->addError('crop', __('tardis::media.crop_failed'));
        }

        return $bytes;
    }

    public function delete(): void
    {
        app(BreadAuthorization::class)->authorizeAbility(Abilities::MEDIA_DELETE);

        // The row stores the full storage path (basePath already prefixed), so
        // the file goes directly — MediaManager::deleteFile() would prefix it
        // a second time and miss.
        if ($this->media->path !== null) {
            Storage::disk($this->media->disk)->delete($this->media->path);
        }

        $this->media->delete();
        app(MediaManager::class)->audit('deleted', ['path' => $this->media->path], $this->media_id);

        // The media screen shows "message".
        session()->flash('message', __('tardis::media.deleted_successfully'));
        $this->redirectRoute('tardis.media.index');
    }
};
