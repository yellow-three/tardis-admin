<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tardis\Auth\Abilities;
use Tardis\Bread\ActivityLogger;
use Tardis\Contracts\Plugins\AuthorizationPlugin;
use Tardis\Media\ImageProcessor;
use Tardis\Media\MediaManager;
use Tardis\Models\Media;
use Tardis\Plugins\PluginManager;

/** Answers from an allow-list, so a test states exactly which abilities a user holds. */
class MediaCropGatePlugin implements AuthorizationPlugin
{
    /** @var array<int, string> */
    public static array $allowed = [];

    public function name(): string
    {
        return 'media-crop-gate';
    }

    public function can(string $ability, mixed $model = null): bool
    {
        return in_array($ability, static::$allowed, true);
    }

    public function authorize(string $ability, mixed $model = null): void
    {
        $this->can($ability, $model) || abort(403);
    }
}

function mediaCropAllows(array $abilities): void
{
    MediaCropGatePlugin::$allowed = $abilities;

    $manager = app(PluginManager::class);
    $manager->register('media-crop-gate', MediaCropGatePlugin::class);
    $manager->enableByDefault('media-crop-gate');
}

/** A real raster image; with $split the right half is a different colour. */
function mediaCropBytes(int $width, int $height, string $mimeType = 'image/jpeg', bool $split = false): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 220, 30, 30));

    if ($split) {
        imagefilledrectangle($image, intdiv($width, 2), 0, $width - 1, $height - 1, imagecolorallocate($image, 30, 30, 220));
    }

    ob_start();

    $mimeType === 'image/gif' ? imagegif($image) : imagejpeg($image, null, 90);

    $bytes = (string) ob_get_clean();

    return $bytes;
}

function mediaCropSize(string $bytes): array
{
    $info = getimagesizefromstring($bytes);

    return [$info[0], $info[1]];
}

function mediaCropSeed(string $path = 'media/photo.jpg', string $mimeType = 'image/jpeg', bool $split = false): Media
{
    $width = 100;
    $height = 80;
    $bytes = mediaCropBytes($width, $height, $mimeType, $split);

    Storage::disk('public')->put($path, $bytes);

    return Media::factory()->create([
        'name' => basename($path),
        'original_name' => 'holiday.'.pathinfo($path, PATHINFO_EXTENSION),
        'path' => $path,
        'disk' => 'public',
        'mime_type' => $mimeType,
        'size' => strlen($bytes),
        'alt_text' => 'A beach',
        'caption' => 'Sunset',
        'description' => 'Taken on the last evening.',
        'collection' => 'media',
    ]);
}

beforeEach(function () {
    if (! app(ImageProcessor::class)->available()) {
        $this->markTestSkipped('The GD extension is not installed.');
    }

    Schema::dropIfExists('tardis_media');
    Schema::create('tardis_media', function ($table) {
        $table->id();
        $table->string('name');
        $table->string('original_name');
        $table->string('path');
        $table->string('disk');
        $table->string('mime_type')->nullable();
        $table->unsignedBigInteger('size')->default(0);
        $table->string('alt_text')->nullable();
        $table->string('caption')->nullable();
        $table->text('description')->nullable();
        $table->string('collection')->default('default');
        $table->unsignedBigInteger('created_by')->nullable();
        $table->string('thumbnail_path')->nullable();
        $table->timestamps();
    });

    config()->set('tardis.media.disk', 'public');
    config()->set('tardis.media.path', 'media');
    config()->set('tardis.media.thumbnail_size', ['width' => 20, 'height' => 20]);

    MediaCropGatePlugin::$allowed = [];
    Storage::fake('public');
});

afterEach(function () {
    Schema::dropIfExists('tardis_media');
});

test('cropAsCopy writes a cropped copy, copies the metadata and opens the new row', function () {
    $media = mediaCropSeed();

    $component = Livewire::test('tardis::pages.media-edit', ['id' => $media->id])
        ->call('cropAsCopy', 10, 20, 30, 40)
        ->assertHasNoErrors();

    $copy = Media::query()->where('path', 'media/photo-cropped.jpg')->firstOrFail();
    $bytes = Storage::disk('public')->get($copy->path);

    expect(mediaCropSize($bytes))->toBe([30, 40])
        ->and($copy->name)->toBe('photo-cropped.jpg')
        ->and($copy->mime_type)->toBe('image/jpeg')
        ->and($copy->size)->toBe(strlen($bytes))
        ->and($copy->alt_text)->toBe('A beach')
        ->and($copy->caption)->toBe('Sunset')
        ->and($copy->description)->toBe('Taken on the last evening.')
        ->and($copy->collection)->toBe('media')
        ->and($copy->thumbnail_path)->not->toBeNull()
        ->and(mediaCropSize(Storage::disk('public')->get($copy->thumbnail_path)))->toBe([15, 20])
        ->and(Media::query()->count())->toBe(2);

    $component->assertRedirect(route('tardis.media.edit', ['id' => $copy->id]));

    // The original is untouched by a copy.
    expect(mediaCropSize(Storage::disk('public')->get('media/photo.jpg')))->toBe([100, 80]);
});

test('cropAsCopy keeps every earlier copy instead of overwriting it', function () {
    $media = mediaCropSeed();

    Livewire::test('tardis::pages.media-edit', ['id' => $media->id])
        ->call('cropAsCopy', 0, 0, 20, 20);

    Livewire::test('tardis::pages.media-edit', ['id' => $media->id])
        ->call('cropAsCopy', 0, 0, 20, 20);

    expect(Storage::disk('public')->exists('media/photo-cropped.jpg'))->toBeTrue()
        ->and(Storage::disk('public')->exists('media/photo-cropped_1.jpg'))->toBeTrue()
        ->and(Media::query()->count())->toBe(3);
});

test('cropReplace overwrites the original, updates its size and rebuilds the thumbnail', function () {
    $media = mediaCropSeed(split: true);
    $manager = app(MediaManager::class);
    $manager->makeThumbnail($media);
    $media->refresh();

    $oldThumbnail = Storage::disk('public')->get($media->thumbnail_path);

    Livewire::test('tardis::pages.media-edit', ['id' => $media->id])
        ->call('cropReplace', 0, 0, 50, 40)
        ->assertHasNoErrors()
        ->assertDispatched('media-cropped');

    $media->refresh();
    $bytes = Storage::disk('public')->get('media/photo.jpg');

    expect(mediaCropSize($bytes))->toBe([50, 40])
        ->and($media->size)->toBe(strlen($bytes))
        ->and($media->thumbnail_path)->not->toBeNull()
        ->and(Storage::disk('public')->exists($media->thumbnail_path))->toBeTrue()
        ->and(Storage::disk('public')->get($media->thumbnail_path))->not->toBe($oldThumbnail)
        ->and(Media::query()->count())->toBe(1);

    // The crop took the red left half, and the rebuilt thumbnail shows it.
    $thumbnail = imagecreatefromstring(Storage::disk('public')->get($media->thumbnail_path));
    $pixel = imagecolorat($thumbnail, 10, 10);

    expect(($pixel >> 16) & 0xFF)->toBeGreaterThan(($pixel) & 0xFF);
});

test('a box outside the image is a validation error and writes nothing', function () {
    $media = mediaCropSeed();
    $before = Storage::disk('public')->get('media/photo.jpg');

    Livewire::test('tardis::pages.media-edit', ['id' => $media->id])
        ->call('cropAsCopy', 90, 0, 20, 20)
        ->assertHasErrors('crop');

    expect(Media::query()->count())->toBe(1)
        ->and(Storage::disk('public')->allFiles())->toBe(['media/photo.jpg'])
        ->and(Storage::disk('public')->get('media/photo.jpg'))->toBe($before);

    Livewire::test('tardis::pages.media-edit', ['id' => $media->id])
        ->call('cropReplace', 0, 0, 100, 81)
        ->assertHasErrors('crop');

    expect(Storage::disk('public')->get('media/photo.jpg'))->toBe($before);
});

test('copying a crop needs the upload ability', function () {
    mediaCropAllows([Abilities::MEDIA_RENAME]);
    $media = mediaCropSeed();

    Livewire::test('tardis::pages.media-edit', ['id' => $media->id])
        ->call('cropAsCopy', 0, 0, 20, 20)
        ->assertForbidden();

    expect(Media::query()->count())->toBe(1)
        ->and(Storage::disk('public')->exists('media/photo-cropped.jpg'))->toBeFalse();

    mediaCropAllows([Abilities::MEDIA_RENAME, Abilities::MEDIA_UPLOAD]);

    Livewire::test('tardis::pages.media-edit', ['id' => $media->id])
        ->call('cropAsCopy', 0, 0, 20, 20)
        ->assertHasNoErrors();

    expect(Media::query()->count())->toBe(2);
});

test('replacing a crop needs the delete ability on top of renaming', function () {
    mediaCropAllows([Abilities::MEDIA_RENAME]);
    $media = mediaCropSeed();
    $before = Storage::disk('public')->get('media/photo.jpg');

    Livewire::test('tardis::pages.media-edit', ['id' => $media->id])
        ->call('cropReplace', 0, 0, 20, 20)
        ->assertForbidden();

    expect(Storage::disk('public')->get('media/photo.jpg'))->toBe($before);

    mediaCropAllows([Abilities::MEDIA_RENAME, Abilities::MEDIA_DELETE]);

    Livewire::test('tardis::pages.media-edit', ['id' => $media->id])
        ->call('cropReplace', 0, 0, 20, 20)
        ->assertHasNoErrors();

    expect(mediaCropSize(Storage::disk('public')->get('media/photo.jpg')))->toBe([20, 20]);
});

test('an unsupported type is refused with a friendly error and nothing written', function () {
    $paths = ['media/notes.pdf' => 'application/pdf', 'media/anim.gif' => 'image/gif'];

    foreach ($paths as $path => $mimeType) {
        $media = mediaCropSeed($path, $mimeType);
        $before = Storage::disk('public')->get($path);

        Livewire::test('tardis::pages.media-edit', ['id' => $media->id])
            ->call('cropAsCopy', 0, 0, 10, 10)
            ->assertHasErrors('crop');

        expect(Storage::disk('public')->get($path))->toBe($before);
    }

    expect(Media::query()->count())->toBe(2)
        ->and(Storage::disk('public')->allFiles())->toContain('media/notes.pdf', 'media/anim.gif')
        ->and(Storage::disk('public')->allFiles())->toHaveCount(2);
});

test('only a croppable raster image gets the crop tool', function () {
    $jpeg = mediaCropSeed();

    Livewire::test('tardis::pages.media-edit', ['id' => $jpeg->id])
        ->assertSee('tardisImageCrop', false);

    $gif = mediaCropSeed('media/anim.gif', 'image/gif');

    Livewire::test('tardis::pages.media-edit', ['id' => $gif->id])
        ->assertDontSee('tardisImageCrop', false);

    $pdf = mediaCropSeed('media/notes.pdf', 'application/pdf');

    Livewire::test('tardis::pages.media-edit', ['id' => $pdf->id])
        ->assertDontSee('tardisImageCrop', false);
});

test('the edit screen offers only the actions the user may take', function () {
    $media = mediaCropSeed();

    $edit = fn (array $abilities) => tap(null, fn () => mediaCropAllows($abilities))
        ?? Livewire::test('tardis::pages.media-edit', ['id' => $media->id]);

    $edit([Abilities::MEDIA_RENAME])
        ->assertDontSeeHtml('wire:click="delete"')
        ->assertDontSeeHtml('tardisImageCrop');

    $edit([Abilities::MEDIA_RENAME, Abilities::MEDIA_UPLOAD])
        ->assertDontSeeHtml('wire:click="delete"')
        ->assertSeeHtml('data-crop-save-copy')
        ->assertDontSeeHtml('data-crop-save-replace');

    $edit([Abilities::MEDIA_RENAME, Abilities::MEDIA_DELETE])
        ->assertSeeHtml('wire:click="delete"')
        ->assertDontSeeHtml('data-crop-save-copy')
        ->assertSeeHtml('data-crop-save-replace');
});

test('saving and replacing tell the user it worked', function () {
    $media = mediaCropSeed();

    Livewire::test('tardis::pages.media-edit', ['id' => $media->id])
        ->set('caption', 'New caption')
        ->call('save')
        ->assertDispatched('tardis-toast', message: __('tardis::media.updated_successfully'), type: 'success')
        ->call('cropReplace', 0, 0, 20, 20)
        ->assertDispatched('tardis-toast', message: __('tardis::media.cropped_successfully'), type: 'success');

    expect($media->refresh()->caption)->toBe('New caption');
});

test('the media screen links a file to its edit screen', function () {
    $media = mediaCropSeed();
    Storage::disk('public')->put('media/loose.jpg', mediaCropBytes(10, 10));
    $url = route('tardis.media.edit', ['id' => $media->id]);

    Livewire::test('tardis::pages.media-browser')
        ->call('showFileInfo', 'photo.jpg')
        ->assertSeeHtml($url)
        // On the disk but without a row: nothing to edit.
        ->call('showFileInfo', 'loose.jpg')
        ->assertDontSee(__('tardis::media.edit_media'));

    mediaCropAllows([Abilities::MEDIA_BROWSE]);

    Livewire::test('tardis::pages.media-browser')
        ->call('showFileInfo', 'photo.jpg')
        ->assertDontSeeHtml($url);
});

test('the media screen shows a button only with its ability', function (string $ability, string $marker) {
    mediaCropSeed();

    $screen = fn () => Livewire::test('tardis::pages.media-browser')
        ->set('viewMode', 'list')
        ->call('showFileInfo', 'photo.jpg')
        ->call('toggleSelect', 'photo.jpg');

    mediaCropAllows([Abilities::MEDIA_BROWSE]);
    $screen()->assertDontSeeHtml($marker);

    mediaCropAllows([Abilities::MEDIA_BROWSE, $ability]);
    $screen()->assertSeeHtml($marker);
})->with([
    'upload' => [Abilities::MEDIA_UPLOAD, 'wire:model.live="newUploads"'],
    'new folder' => [Abilities::MEDIA_UPLOAD, "\$set('showNewDirModal', true)"],
    'rename' => [Abilities::MEDIA_RENAME, 'wire:click="confirmRename('],
    'delete' => [Abilities::MEDIA_DELETE, 'wire:click="confirmDelete('],
    'delete selected' => [Abilities::MEDIA_DELETE, 'wire:click="bulkDelete"'],
]);

test('editing, cropping and deleting go to the activity log', function () {
    $media = mediaCropSeed();
    $log = $this->spy(ActivityLogger::class);

    Livewire::test('tardis::pages.media-edit', ['id' => $media->id])
        ->call('save')
        ->call('cropAsCopy', 0, 0, 20, 20)
        ->call('cropReplace', 0, 0, 20, 20)
        ->call('delete');

    foreach (['updated' => 1, 'cropped' => 2, 'deleted' => 1] as $action => $times) {
        $log->shouldHaveReceived('audit')
            ->withArgs(fn (string $type, string $logged) => $type === 'tardis.media' && $logged === $action)
            ->times($times);
    }
});
