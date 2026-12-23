<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tardis\Bread\Sources\JsonBreadSource;

class DisplayValuePost extends Model
{
    protected $table = 'display_value_posts';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = [
        'active' => 'boolean',
        'published_on' => 'date',
        'published_at' => 'datetime',
    ];
}

function displayValueBread(array $overrides = []): array
{
    return array_replace_recursive([
        'slug' => 'display-value-posts',
        'model' => DisplayValuePost::class,
        'name' => 'Post',
        'name_plural' => 'Posts',
        'fields' => [
            'title' => ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'browse' => true, 'read' => true],
            'status' => ['name' => 'status', 'type' => 'select', 'label' => 'Status', 'options' => ['draft' => 'Draft', 'published' => 'Published'], 'browse' => true, 'read' => true],
            'kind' => ['name' => 'kind', 'type' => 'radio', 'label' => 'Kind', 'options' => ['news' => 'News', 'guide' => 'Guide'], 'browse' => true, 'read' => true],
            'active' => ['name' => 'active', 'type' => 'toggle', 'label' => 'Active', 'browse' => true, 'read' => true],
            'published_on' => ['name' => 'published_on', 'type' => 'date', 'label' => 'Published on', 'browse' => true, 'read' => true],
            'published_at' => ['name' => 'published_at', 'type' => 'datetime', 'label' => 'Published at', 'browse' => true, 'read' => true],
            'opens_at' => ['name' => 'opens_at', 'type' => 'time', 'label' => 'Opens at', 'browse' => true, 'read' => true],
            'cover' => ['name' => 'cover', 'type' => 'image', 'label' => 'Cover', 'directory' => 'uploads', 'thumbnails' => [['name' => 'small', 'width' => 100, 'height' => 100]], 'browse' => true, 'read' => true],
            'accent' => ['name' => 'accent', 'type' => 'color', 'label' => 'Accent', 'browse' => true, 'read' => true],
        ],
        'layout' => [
            'list' => [
                'title' => ['visible' => true],
                'status' => ['visible' => true],
                'kind' => ['visible' => true],
                'active' => ['visible' => true],
                'published_on' => ['visible' => true],
                'published_at' => ['visible' => true],
                'opens_at' => ['visible' => true],
                'cover' => ['visible' => true],
                'accent' => ['visible' => true],
            ],
            'browse' => [
                'title' => ['visible' => true],
                'status' => ['visible' => true],
                'kind' => ['visible' => true],
                'active' => ['visible' => true],
                'published_on' => ['visible' => true],
                'published_at' => ['visible' => true],
                'opens_at' => ['visible' => true],
                'cover' => ['visible' => true],
                'accent' => ['visible' => true],
            ],
            'read' => ['title', 'status', 'kind', 'active', 'published_on', 'published_at', 'opens_at', 'cover', 'accent'],
            'edit' => [],
            'field_order' => [],
        ],
    ], $overrides);
}

beforeEach(function () {
    config(['app.timezone' => 'Europe/Istanbul']);
    date_default_timezone_set('Europe/Istanbul');

    Schema::dropIfExists('display_value_posts');
    Schema::create('display_value_posts', function (Blueprint $table) {
        $table->id();
        $table->string('title')->nullable();
        $table->string('status')->nullable();
        $table->string('kind')->nullable();
        $table->boolean('active')->default(false);
        $table->date('published_on')->nullable();
        $table->dateTime('published_at')->nullable();
        $table->string('opens_at')->nullable();
        $table->string('cover')->nullable();
        $table->string('accent')->nullable();
    });

    Storage::fake('public');

    $this->path = sys_get_temp_dir().'/tardis-display-values-'.uniqid();
    $this->source = new JsonBreadSource($this->path);
    app()->instance(JsonBreadSource::class, $this->source);
    $this->source->save(displayValueBread());
});

afterEach(function () {
    app()->setLocale('en');
    File::deleteDirectory($this->path);
});

test('list and read pages show option labels, translated booleans and formatted dates', function () {
    DisplayValuePost::create([
        'title' => 'Hello',
        'status' => 'published',
        'kind' => 'news',
        'active' => true,
        'published_on' => '2026-12-24',
        'published_at' => '2026-12-24 13:45:00',
        'opens_at' => '09:30:00',
        'accent' => '#ff0000',
    ]);
    DisplayValuePost::create([
        'title' => 'Second',
        'status' => 'draft',
        'kind' => 'guide',
        'active' => false,
        'accent' => 'url(javascript:alert(1))',
    ]);

    $index = Livewire::test('tardis::pages.bread.index', ['slug' => 'display-value-posts'])->html();

    expect($index)->toContain('Published')
        ->toContain('News')
        ->toContain(__('tardis::bread.yes'))
        ->toContain(__('tardis::bread.no'))
        ->toContain('2026-12-24')
        ->toContain('2026-12-24 13:45')
        ->toContain('09:30')
        ->not->toContain('2026-12-24T13:45:00.000000Z')
        ->not->toContain('background-color: url(javascript:alert(1))');

    $read = Livewire::test('tardis::pages.bread.read', ['slug' => 'display-value-posts', 'id' => 1])->html();

    expect($read)->toContain('Published')
        ->toContain('News')
        ->toContain(__('tardis::bread.yes'))
        ->toContain('2026-12-24')
        ->toContain('2026-12-24 13:45')
        ->toContain('09:30')
        ->not->toContain('2026-12-24T13:45:00.000000Z')
        ->toContain('style="background-color: #ff0000"');

    app()->setLocale('tr');
    $translated = Livewire::test('tardis::pages.bread.index', ['slug' => 'display-value-posts'])->html();
    expect($translated)->toContain('Evet')->toContain('Hayır');
});

test('an image field shows a lazy escaped thumbnail in the list and on the read page', function () {
    Storage::disk('public')->put('uploads/photo.jpg', 'x');
    Storage::disk('public')->put('uploads/photo-small.jpg', 'x');

    DisplayValuePost::create(['title' => 'With image', 'cover' => 'uploads/photo.jpg']);

    $index = Livewire::test('tardis::pages.bread.index', ['slug' => 'display-value-posts'])->html();
    $read = Livewire::test('tardis::pages.bread.read', ['slug' => 'display-value-posts', 'id' => 1])->html();

    foreach ([$index, $read] as $html) {
        expect($html)->toContain('<img')
            ->toContain('photo-small.jpg')
            ->toContain('loading="lazy"');
    }

    $unsafe = 'uploads/a" onerror="alert(1).jpg';
    DisplayValuePost::create(['title' => 'Unsafe', 'cover' => $unsafe]);
    $html = Livewire::test('tardis::pages.bread.read', ['slug' => 'display-value-posts', 'id' => 2])->html();

    expect($html)->toContain('&quot;')
        ->not->toContain('src="'.e($unsafe).'" onerror');
});

test('a csv export of labels, booleans and dates imports back to the stored values', function () {
    DisplayValuePost::create([
        'title' => 'Roundtrip',
        'status' => 'published',
        'kind' => 'news',
        'active' => true,
        'published_on' => '2026-12-24',
        'published_at' => '2026-12-24 13:45:00',
        'opens_at' => '09:30:00',
    ]);

    $download = Livewire::test('tardis::pages.bread.index', ['slug' => 'display-value-posts'])
        ->call('export')
        ->effects['download'];
    $csv = base64_decode($download['content']);

    expect($csv)->toContain('Published')
        ->not->toContain('Yes');

    $page = Livewire::test('tardis::pages.bread.index', ['slug' => 'display-value-posts'])
        ->set('importFile', UploadedFile::fake()->createWithContent('roundtrip.csv', $csv))
        ->call('import');

    expect($page->get('importReport')['errors'])->toBe([])
        ->and($page->get('importReport')['created'])->toBe(1);

    $copy = DisplayValuePost::orderByDesc('id')->first();

    expect($copy->status)->toBe('published')
        ->and($copy->kind)->toBe('news')
        ->and($copy->active)->toBeTrue()
        ->and($copy->published_on->format('Y-m-d'))->toBe('2026-12-24')
        ->and($copy->published_at->format('Y-m-d H:i'))->toBe('2026-12-24 13:45')
        ->and($copy->opens_at)->toBe('09:30:00');
});

test('the same thumbnail and colour swatch markup renders in the list and on the read page', function () {
    Storage::disk('public')->put('uploads/photo.jpg', 'x');
    Storage::disk('public')->put('uploads/photo-small.jpg', 'x');

    DisplayValuePost::create([
        'title' => 'Markup',
        'cover' => 'uploads/photo.jpg',
        'accent' => '#ff0000',
    ]);

    $image = '<img src="'.e(Storage::disk('public')->url('uploads/photo-small.jpg')).'" alt="" class="h-8 w-8 rounded-box object-cover border border-base-300" loading="lazy" />';
    $swatch = '<span class="h-4 w-4 shrink-0 rounded-box border border-base-300" style="background-color: #ff0000"></span>'
        .' <span class="font-mono">#ff0000</span>';

    $index = Livewire::test('tardis::pages.bread.index', ['slug' => 'display-value-posts'])->html();
    $read = Livewire::test('tardis::pages.bread.read', ['slug' => 'display-value-posts', 'id' => 1])->html();

    foreach ([$index, $read] as $html) {
        $html = preg_replace('/\s+/', ' ', $html);
        expect($html)->toContain($image)->toContain($swatch);
    }
});
