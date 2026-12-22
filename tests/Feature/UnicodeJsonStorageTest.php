<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Bread\Sources\JsonBreadSource;

class UnicodePlainPost extends Model
{
    protected $table = 'unicode_plain_posts';

    protected $guarded = [];

    public $timestamps = false;
}

class UnicodeCastPost extends Model
{
    protected $table = 'unicode_cast_posts';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['body' => 'array'];
}

function unicodeFields(): array
{
    return [
        ['name' => 'title', 'type' => 'text', 'searchable' => false],
        ['name' => 'body', 'type' => 'text', 'translatable' => true, 'locales' => ['en', 'tr'], 'searchable' => true],
    ];
}

beforeEach(function () {
    foreach (['unicode_plain_posts', 'unicode_cast_posts'] as $table) {
        Schema::create($table, function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->text('body')->nullable();
        });
    }

    $this->path = sys_get_temp_dir().'/tardis-unicode-'.uniqid();
    config()->set('tardis.bread.path', $this->path);
    $source = app(JsonBreadSource::class);

    $source->save([
        'slug' => 'plain-posts',
        'model' => UnicodePlainPost::class,
        'name' => 'Plain Post',
        'name_plural' => 'Plain Posts',
        'fields' => unicodeFields(),
    ]);
    $source->save([
        'slug' => 'cast-posts',
        'model' => UnicodeCastPost::class,
        'name' => 'Cast Post',
        'name_plural' => 'Cast Posts',
        'fields' => unicodeFields(),
    ]);
});

afterEach(fn () => File::deleteDirectory($this->path));

test('a translated value on a model without a cast is stored as UTF-8 and found by search', function () {
    Livewire::test('tardis::pages.bread.create', ['slug' => 'plain-posts'])
        ->set('form.title', 'Office')
        ->set('form.body.tr', 'Elektronik ürünler')
        ->call('save')
        ->assertHasNoErrors();

    $raw = DB::table('unicode_plain_posts')->where('title', 'Office')->value('body');

    expect($raw)->toContain('Elektronik ürünler')
        ->not->toContain('\\u00fc')
        ->and(json_decode($raw, true))->toBe(['en' => '', 'tr' => 'Elektronik ürünler']);

    $html = Livewire::test('tardis::pages.bread.index', ['slug' => 'plain-posts'])
        ->set('search', 'ürün')
        ->html();

    expect($html)->toContain('Office');
});

test('a translated value on a model with an array cast is stored as UTF-8 and found by search', function () {
    Livewire::test('tardis::pages.bread.create', ['slug' => 'cast-posts'])
        ->set('form.title', 'Office')
        ->set('form.body.tr', 'Elektronik ürünler')
        ->call('save')
        ->assertHasNoErrors();

    $raw = DB::table('unicode_cast_posts')->where('title', 'Office')->value('body');

    expect($raw)->toContain('Elektronik ürünler')
        ->not->toContain('\\u00fc');

    $html = Livewire::test('tardis::pages.bread.index', ['slug' => 'cast-posts'])
        ->set('search', 'ürün')
        ->html();

    expect($html)->toContain('Office');
});

test('a value stored with old unicode escapes still reads and edits', function () {
    $old = '{"en":"","tr":"Elektronik \u00fcr\u00fcnler"}';

    foreach ([['unicode_plain_posts', 'plain-posts'], ['unicode_cast_posts', 'cast-posts']] as [$table, $slug]) {
        $id = DB::table($table)->insertGetId(['title' => 'Old', 'body' => $old]);

        Livewire::test('tardis::pages.bread.edit', ['slug' => $slug, 'id' => $id])
            ->assertSet('form.body.tr', 'Elektronik ürünler');
    }
});
