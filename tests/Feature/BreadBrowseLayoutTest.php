<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Bread\BreadDefinition;
use Tardis\Bread\BreadManager;
use Tardis\Bread\BreadQuery;
use Tardis\Bread\Livewire\ReadsBreadDefinition;
use Tardis\Bread\Sources\JsonBreadSource;
use Tardis\Contracts\Plugins\AuthorizationPlugin;
use Tardis\Plugins\PluginManager;

class BrowseLayoutPost extends Model
{
    protected $table = 'browse_layout_posts';

    protected $guarded = [];

    public $timestamps = true;
}

class BrowseLayoutAuth implements AuthorizationPlugin
{
    /** @var list<string> */
    public static array $allowed = [];

    public function name(): string
    {
        return 'browse-layout-auth';
    }

    public function can(string $ability, mixed $model = null): bool
    {
        return in_array($ability, static::$allowed, true);
    }

    public function authorize(string $ability, mixed $model = null): void
    {
        abort_unless($this->can($ability, $model), 403);
    }
}

function browseLayoutBread(array $overrides = []): array
{
    return array_replace_recursive([
        'slug' => 'browse-layout-posts',
        'model' => BrowseLayoutPost::class,
        'name' => 'Post',
        'name_plural' => 'Posts',
        'fields' => [
            'title' => ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'browse' => true, 'read' => true, 'edit' => true, 'add' => true],
            'body' => ['name' => 'body', 'type' => 'text', 'label' => 'Body', 'browse' => true, 'read' => true, 'edit' => true, 'add' => true],
            'secret' => ['name' => 'secret', 'type' => 'text', 'label' => 'Secret', 'ability' => 'see secret', 'browse' => true, 'read' => true, 'edit' => true, 'add' => true],
        ],
        'layout' => [
            'list' => [
                'title' => ['visible' => true, 'sortable' => true, 'searchable' => true],
                'body' => ['visible' => false, 'sortable' => true, 'searchable' => true],
                'secret' => ['visible' => true, 'sortable' => true, 'searchable' => false],
            ],
            'browse' => [
                'title' => ['visible' => true, 'sortable' => true, 'searchable' => true],
                'body' => ['visible' => false, 'sortable' => true, 'searchable' => true],
                'secret' => ['visible' => true, 'sortable' => true, 'searchable' => false],
            ],
            'read' => ['title', 'body', 'secret'],
            'field_order' => ['title', 'body', 'secret'],
        ],
    ], $overrides);
}

beforeEach(function () {
    Schema::dropIfExists('browse_layout_posts');
    Schema::create('browse_layout_posts', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->string('body')->nullable();
        $table->string('secret')->nullable();
        $table->timestamps();
    });

    $this->path = sys_get_temp_dir().'/tardis-browse-layout-'.uniqid();
    $this->source = new JsonBreadSource($this->path);
    app()->instance(JsonBreadSource::class, $this->source);
    BrowseLayoutPost::create(['title' => 'Hello', 'body' => 'Body copy', 'secret' => 'Secret value']);
});

afterEach(function () {
    BrowseLayoutAuth::$allowed = [];
    File::deleteDirectory($this->path);
});

test('a map layout with visible false hides the column from the list and its export', function () {
    $this->source->save(browseLayoutBread());

    $query = new BreadQuery(BreadDefinition::fromArray(browseLayoutBread()));

    expect(array_column($query->browseColumns(), 'name'))->toBe(['title', 'secret']);

    $html = Livewire::test('tardis::pages.bread.index', ['slug' => 'browse-layout-posts'])->html();

    expect($html)->toContain('Hello')
        ->and($html)->not->toContain('Body copy');

    $download = Livewire::test('tardis::pages.bread.index', ['slug' => 'browse-layout-posts'])
        ->call('export')
        ->effects['download'];

    expect(base64_decode($download['content']))->toContain('Hello')
        ->not->toContain('Body copy');
});

test('a map layout honours a field ability and hides the field from list, layout array and export', function () {
    BrowseLayoutAuth::$allowed = ['browse browse-layout-posts', 'read browse-layout-posts', 'add browse-layout-posts', 'edit browse-layout-posts'];
    $manager = app(PluginManager::class);
    $manager->register('browse-layout-auth', BrowseLayoutAuth::class);
    $manager->enable('browse-layout-auth');

    $this->source->save(browseLayoutBread());

    $definition = app(BreadManager::class)->find('browse-layout-posts');
    $display = ReadsBreadDefinition::withoutHiddenFields($definition->toDisplayArray());

    expect(array_keys($display['layout']['list']))->toBe(['title', 'body'])
        ->and(array_keys($display['layout']['browse']))->toBe(['title', 'body']);

    $query = new BreadQuery(BreadDefinition::fromArray(browseLayoutBread()));
    expect(array_column($query->browseColumns(), 'name'))->toBe(['title']);

    $html = Livewire::test('tardis::pages.bread.index', ['slug' => 'browse-layout-posts'])->html();
    expect($html)->toContain('Hello')->not->toContain('Secret value');

    $download = Livewire::test('tardis::pages.bread.index', ['slug' => 'browse-layout-posts'])
        ->call('export')
        ->effects['download'];
    expect(base64_decode($download['content']))->not->toContain('Secret value');
});

test('a field added later and missing from the map follows its own browse flag', function () {
    $bread = browseLayoutBread();
    $bread['fields']['extra'] = ['name' => 'extra', 'type' => 'text', 'label' => 'Extra', 'browse' => true];
    $bread['fields']['hidden_extra'] = ['name' => 'hidden_extra', 'type' => 'text', 'label' => 'Hidden Extra', 'browse' => false];

    $query = new BreadQuery(BreadDefinition::fromArray($bread));

    expect(array_column($query->browseColumns(), 'name'))->toContain('extra')
        ->and(array_column($query->browseColumns(), 'name'))->not->toContain('hidden_extra');
});

test('browse eager loads only use visible map columns', function () {
    $bread = browseLayoutBread();
    $bread['fields']['comments'] = ['name' => 'comments', 'type' => 'has_many', 'relation' => 'comments', 'browse' => true];
    $bread['layout']['list']['comments'] = ['visible' => false];
    $bread['layout']['browse']['comments'] = ['visible' => false];

    $query = new BreadQuery(BreadDefinition::fromArray($bread));

    expect($query->eagerLoads())->toBe([]);
});

test('untouched builder save keeps the list and form behaviour of a map layout without sortable keys', function () {
    $bread = browseLayoutBread();
    unset($bread['layout']['browse']['title']['sortable'], $bread['layout']['list']['title']['sortable']);
    $this->source->save($bread);

    $before = new BreadQuery(BreadDefinition::fromArray($bread));
    $beforeSummary = [
        'columns' => array_column($before->browseColumns(), 'name'),
        'orderable' => $before->orderable(),
        'searchable' => $before->searchable(),
    ];

    app()->instance(JsonBreadSource::class, $this->source);
    Livewire::test('tardis::pages.bread-builder', ['slug' => 'browse-layout-posts'])
        ->call('save')
        ->assertHasNoErrors();

    $saved = app(BreadManager::class)->find('browse-layout-posts');
    $after = new BreadQuery($saved);

    expect(array_column($after->browseColumns(), 'name'))->toBe($beforeSummary['columns'])
        ->and($after->orderable())->toBe($beforeSummary['orderable'])
        ->and($after->searchable())->toBe($beforeSummary['searchable'])
        ->and($saved->layout['browse']['title']['sortable'] ?? true)->not->toBeFalse();

    $html = Livewire::test('tardis::pages.bread.index', ['slug' => 'browse-layout-posts'])->html();
    expect($html)->toContain('wire:click="sortBy(\'title\')"');
});
