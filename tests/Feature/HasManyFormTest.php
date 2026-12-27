<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Bread\Sources\JsonBreadSource;

class ChildRowParent extends Model
{
    protected $table = 'child_row_parents';

    protected $guarded = [];

    public function reviews(): HasMany
    {
        return $this->hasMany(ChildRowReview::class, 'parent_id');
    }
}

class ChildRowReview extends Model
{
    protected $table = 'child_row_reviews';

    protected $fillable = ['parent_id', 'author', 'rating', 'secret', 'body', 'approved', 'editor_id', 'code', 'score'];

    protected $hidden = ['secret'];
}

/** @param array<int, mixed>|null $childFields */
function childRowBread(string $path, ?array $childFields): void
{
    app()->instance(JsonBreadSource::class, $source = new JsonBreadSource($path));
    $source->save([
        'slug' => 'child-rows',
        'model' => ChildRowParent::class,
        'name' => 'Parent',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'label' => 'Title'],
            array_filter(['name' => 'reviews', 'type' => 'has_many', 'label' => 'Reviews', 'relation' => 'reviews', 'model' => ChildRowReview::class, 'fields' => $childFields]),
        ],
    ]);
}

beforeEach(function () {
    Schema::create('child_row_parents', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->timestamps();
    });
    Schema::create('child_row_reviews', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('parent_id');
        $table->string('author')->nullable();
        $table->integer('rating')->nullable();
        $table->string('secret')->nullable();
        $table->timestamps();
    });

    $this->path = sys_get_temp_dir().'/tardis-child-rows-'.uniqid();
    childRowBread($this->path, [
        ['name' => 'author', 'type' => 'text', 'label' => 'Written by'],
        ['name' => 'rating', 'type' => 'number', 'label' => 'Rating'],
    ]);
});

afterEach(fn () => File::deleteDirectory($this->path));

test('both forms show a control for the child rows', function () {
    $parent = ChildRowParent::create(['title' => 'One']);

    foreach ([
        Livewire::test('tardis::pages.bread.create', ['slug' => 'child-rows']),
        Livewire::test('tardis::pages.bread.edit', ['slug' => 'child-rows', 'id' => $parent->id]),
    ] as $form) {
        $form->assertSet('form.reviews', [])
            ->assertSee(__('tardis::bread.add_row'))
            ->assertSee('Written by', false);
    }
});

test('the edit form sends only the key and the declared child columns to the browser', function () {
    $parent = ChildRowParent::create(['title' => 'One']);
    $child = $parent->reviews()->create(['author' => 'Ada', 'rating' => 5, 'secret' => 'internal']);

    Livewire::test('tardis::pages.bread.edit', ['slug' => 'child-rows', 'id' => $parent->id])
        ->assertSet('form.reviews', [['id' => $child->id, 'author' => 'Ada', 'rating' => 5]])
        ->assertDontSee('internal');
});

test('an empty number is stored as null and a blank new row is dropped', function () {
    Livewire::test('tardis::pages.bread.create', ['slug' => 'child-rows'])
        ->set('form.title', 'One')
        ->set('form.reviews', [['author' => 'Ada', 'rating' => ''], ['author' => '', 'rating' => '']])
        ->call('save')
        ->assertHasNoErrors();

    expect(ChildRowParent::first()->reviews()->get(['author', 'rating'])->toArray())
        ->toBe([['author' => 'Ada', 'rating' => null]]);
});

test('a child added while the form was open is not deleted without a warning', function () {
    $parent = ChildRowParent::create(['title' => 'One']);

    $form = Livewire::test('tardis::pages.bread.edit', ['slug' => 'child-rows', 'id' => $parent->id])
        ->set('form.title', 'Two');

    $parent->reviews()->create(['author' => 'Grace']);

    $form->call('save')->assertHasErrors('form');

    expect($parent->reviews()->count())->toBe(1);
});

test('without declared child fields the form explains itself and leaves the children alone', function () {
    childRowBread($this->path, null);
    $parent = ChildRowParent::create(['title' => 'One']);
    $parent->reviews()->create(['author' => 'Ada', 'secret' => 'internal']);

    $form = Livewire::test('tardis::pages.bread.edit', ['slug' => 'child-rows', 'id' => $parent->id])
        ->assertSee(__('tardis::bread.related_items_will_be_managed_here'))
        ->assertDontSee('internal')
        ->set('form.title', 'Two');

    $parent->reviews()->create(['author' => 'Grace']);
    $form->call('save')->assertHasNoErrors();

    expect($parent->reviews()->pluck('author')->all())->toBe(['Ada', 'Grace']);
});

test('rows are kept in the browser until the form is sent', function () {
    $html = Livewire::test('tardis::pages.bread.create', ['slug' => 'child-rows'])->html();

    // With a request per keystroke, a late answer put back older rows and the
    // text typed since was lost.
    expect($html)->toMatch('/rows: window\.Livewire\.find\([^)]*\)\.entangle\(\'form\.reviews\'\)(?!\.live)/')
        ->not->toContain('rows[index][sub.name]');
});

test('a child column the database requires is reported, and its default is used', function () {
    Schema::table('child_row_reviews', function (Blueprint $table) {
        $table->string('code');
        $table->integer('score')->default(5);
    });
    childRowBread($this->path, [
        ['name' => 'author'],
        ['name' => 'code', 'label' => 'Code'],
        ['name' => 'score', 'type' => 'number'],
    ]);

    $form = Livewire::test('tardis::pages.bread.create', ['slug' => 'child-rows'])
        ->set('form.title', 'One')
        ->set('form.reviews', [['author' => 'Ada', 'code' => '', 'score' => '']])
        ->call('save')
        ->assertHasErrors('form')
        ->assertSee('Reviews: Code');

    expect(ChildRowParent::count())->toBe(0);

    $form->set('form.reviews', [['author' => 'Ada', 'code' => 'A1', 'score' => '']])->call('save')->assertHasNoErrors();
    $child = ChildRowReview::first();
    expect((int) $child->score)->toBe(5);

    Livewire::test('tardis::pages.bread.edit', ['slug' => 'child-rows', 'id' => $child->parent_id])
        ->set('form.reviews', [['id' => $child->id, 'author' => 'Ada', 'code' => 'A1', 'score' => '']])
        ->call('save')
        ->assertHasErrors('form');
});

test('the builder lists the columns of the related records by itself', function () {
    Schema::table('child_row_reviews', function (Blueprint $table) {
        $table->text('body')->nullable();
        $table->boolean('approved')->default(false);
        $table->unsignedBigInteger('editor_id')->nullable();
    });

    $page = Livewire::test('tardis::pages.bread-builder')
        ->set('model', ChildRowParent::class)
        ->call('detectFields')
        ->call('addRelationField', 'reviews');

    // Not the link to the parent, a hidden or missing column, or a type a row cannot edit.
    expect(array_column($page->get('fieldConfig')['reviews']['fields'], 'type', 'name'))
        ->toBe(['author' => 'text', 'rating' => 'number', 'body' => 'textarea']);
});

test('the builder completes a has_many field saved without columns and keeps chosen ones', function () {
    $page = Livewire::test('tardis::pages.bread-builder')
        ->set('model', ChildRowParent::class)
        ->call('detectFields')
        ->set('fieldConfig.reviews', ['name' => 'reviews', 'type' => 'has_many', 'relation' => 'reviews', 'label' => 'Opinions'])
        ->set('activeTab', 'relationships')
        ->assertSee(__('tardis::builder.add_child_columns'))
        ->call('addRelationField', 'reviews')
        ->assertDontSee(__('tardis::builder.add_child_columns'))
        ->assertSet('fieldConfig.reviews.label', 'Opinions');

    expect($page->get('fieldConfig')['reviews']['fields'])->not->toBeEmpty();

    $page->set('fieldConfig.reviews.fields', [['name' => 'author']])
        ->call('addRelationField', 'reviews')
        ->assertSet('fieldConfig.reviews.fields', [['name' => 'author']]);
});

test('a hidden child column is never emptied by saving the form', function () {
    childRowBread($this->path, [['name' => 'author'], ['name' => 'secret']]);
    $parent = ChildRowParent::create(['title' => 'One']);
    $parent->reviews()->create(['author' => 'Ada', 'secret' => 'internal']);

    Livewire::test('tardis::pages.bread.edit', ['slug' => 'child-rows', 'id' => $parent->id])
        ->assertDontSee('internal')
        ->set('form.reviews.0.author', 'Ada L')
        ->call('save')
        ->assertHasNoErrors();

    expect($parent->reviews()->first()->only(['author', 'secret']))->toBe(['author' => 'Ada L', 'secret' => 'internal']);
});

test('removing a stored child asks first', function () {
    $parent = ChildRowParent::create(['title' => 'One']);
    $parent->reviews()->create(['author' => 'Ada']);

    Livewire::test('tardis::pages.bread.edit', ['slug' => 'child-rows', 'id' => $parent->id])
        ->assertSeeHtml('window.confirm(');
});
