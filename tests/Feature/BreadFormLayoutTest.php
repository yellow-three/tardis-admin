<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Bread\Sources\JsonBreadSource;

class FormLayoutPost extends Model
{
    protected $table = 'form_layout_posts';

    protected $guarded = [];

    public $timestamps = false;
}

function formLayoutBread(array $overrides = []): array
{
    return array_replace_recursive([
        'slug' => 'form-layout-posts',
        'model' => FormLayoutPost::class,
        'name' => 'Post',
        'name_plural' => 'Posts',
        'fields' => [
            'title' => ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'browse' => true, 'read' => true, 'edit' => true, 'add' => true],
            'body' => ['name' => 'body', 'type' => 'textarea', 'label' => 'Body', 'validation' => ['required'], 'browse' => true, 'read' => true, 'edit' => true, 'add' => true],
            'status' => ['name' => 'status', 'type' => 'text', 'label' => 'Status', 'browse' => true, 'read' => true, 'edit' => true, 'add' => true],
        ],
        'layout' => [
            'list' => [
                'title' => ['visible' => true, 'sortable' => true, 'searchable' => false],
                'body' => ['visible' => true, 'sortable' => true, 'searchable' => false],
                'status' => ['visible' => true, 'sortable' => true, 'searchable' => false],
            ],
            'browse' => [
                'title' => ['visible' => true, 'sortable' => true, 'searchable' => false],
                'body' => ['visible' => true, 'sortable' => true, 'searchable' => false],
                'status' => ['visible' => true, 'sortable' => true, 'searchable' => false],
            ],
            'read' => ['title', 'body', 'status'],
            'edit' => [
                ['name' => 'Main', 'fields' => ['title']],
                ['name' => 'Details', 'fields' => ['body']],
            ],
            'field_order' => ['body', 'missing', 'title'],
        ],
    ], $overrides);
}

function assertHtmlOrder(string $html, array $needles): void
{
    $last = -1;

    foreach ($needles as $needle) {
        $position = strpos($html, $needle);
        expect($position)->not->toBeFalse("missing {$needle}");
        expect($position)->toBeGreaterThan($last);
        $last = $position;
    }
}

beforeEach(function () {
    Schema::dropIfExists('form_layout_posts');
    Schema::create('form_layout_posts', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->text('body')->nullable();
        $table->string('status')->nullable();
    });

    $this->path = sys_get_temp_dir().'/tardis-form-layout-'.uniqid();
    $this->source = new JsonBreadSource($this->path);
    app()->instance(JsonBreadSource::class, $this->source);
});

afterEach(function () {
    File::deleteDirectory($this->path);
});

test('field_order applies to the list columns, create form and edit form with unknown names ignored', function () {
    $bread = formLayoutBread();
    $bread['layout']['edit'] = [];
    $this->source->save($bread);
    FormLayoutPost::create(['title' => 'Hello', 'body' => 'Copy', 'status' => 'ok']);

    $index = Livewire::test('tardis::pages.bread.index', ['slug' => 'form-layout-posts'])->html();
    assertHtmlOrder($index, ['wire:click="sortBy(\'body\')"', 'wire:click="sortBy(\'title\')"', 'wire:click="sortBy(\'status\')"']);

    $indexInstance = Livewire::test('tardis::pages.bread.index', ['slug' => 'form-layout-posts'])->instance();
    expect(array_column($indexInstance->layoutFields(), 'name'))->toBe(['body', 'title', 'status']);

    $create = Livewire::test('tardis::pages.bread.create', ['slug' => 'form-layout-posts'])->html();
    assertHtmlOrder($create, ['wire:model="form.body"', 'wire:model="form.title"', 'wire:model="form.status"']);

    $edit = Livewire::test('tardis::pages.bread.edit', ['slug' => 'form-layout-posts', 'id' => 1])->html();
    assertHtmlOrder($edit, ['wire:model="form.body"', 'wire:model="form.title"', 'wire:model="form.status"']);
});

test('edit tabs render on the edit and create forms with all panels in the DOM and unassigned fields in Other', function () {
    $this->source->save(formLayoutBread());
    FormLayoutPost::create(['title' => 'Hello', 'body' => 'Copy', 'status' => 'ok']);

    foreach ([
        Livewire::test('tardis::pages.bread.create', ['slug' => 'form-layout-posts'])->html(),
        Livewire::test('tardis::pages.bread.edit', ['slug' => 'form-layout-posts', 'id' => 1])->html(),
    ] as $html) {
        expect($html)->toContain('data-form-tabs')
            ->and($html)->toContain('Main')
            ->and($html)->toContain('Details')
            ->and($html)->toContain(__('tardis::bread.other_fields'))
            ->and($html)->toContain('data-form-tab-panel="0"')
            ->and($html)->toContain('data-form-tab-panel="1"')
            ->and($html)->toContain('data-form-tab-panel="2"')
            ->and($html)->toContain('wire:model="form.title"')
            ->and($html)->toContain('wire:model="form.body"')
            ->and($html)->toContain('wire:model="form.status"');
        expect(substr_count($html, 'wire:model="form.title"'))->toBe(1)
            ->and(substr_count($html, 'wire:model="form.body"'))->toBe(1);
    }
});

test('without edit tabs the create and edit forms render without the tab component', function () {
    $bread = formLayoutBread();
    $bread['layout']['edit'] = [];
    $this->source->save($bread);
    FormLayoutPost::create(['title' => 'Hello', 'body' => 'Copy', 'status' => 'ok']);

    $create = Livewire::test('tardis::pages.bread.create', ['slug' => 'form-layout-posts'])->html();
    $edit = Livewire::test('tardis::pages.bread.edit', ['slug' => 'form-layout-posts', 'id' => 1])->html();

    foreach ([$create, $edit] as $html) {
        expect($html)->not->toContain('data-form-tabs')
            ->and($html)->toContain('wire:model="form.title"');
    }
});

test('a tab holding a validation error is marked and the first such tab opens', function () {
    $this->source->save(formLayoutBread());

    $page = Livewire::test('tardis::pages.bread.create', ['slug' => 'form-layout-posts'])
        ->set('form.title', 'Hello')
        ->set('form.body', '')
        ->call('save')
        ->assertHasErrors('form.body');

    $html = $page->html();

    expect($html)->toContain('x-data="{ active: 1 }"')
        ->and($html)->toMatch('/data-form-tab="1"[^>]*data-has-error="true"|data-has-error="true"[^>]*data-form-tab="1"/s');

    // The editing form marks the same tab and opens it too.
    FormLayoutPost::create(['title' => 'Hello', 'body' => '', 'status' => 'ok']);
    $edit = Livewire::test('tardis::pages.bread.edit', ['slug' => 'form-layout-posts', 'id' => 1])
        ->call('save')
        ->assertHasErrors('form.body');

    expect($edit->html())->toContain('x-data="{ active: 1 }"');
});
