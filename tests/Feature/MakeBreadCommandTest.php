<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Tardis\Bread\BreadQuery;
use Tardis\Bread\Sources\JsonBreadSource;
use Tardis\Models\Permission;

class MakeBreadPositionedItem extends Model
{
    protected $table = 'make_bread_positioned_items';

    protected $fillable = ['title', 'position'];
}

class MakeBreadGuardArticle extends Model
{
    protected $table = 'make_bread_articles';

    protected $guarded = [];

    protected $fillable = ['title', 'summary', 'published'];
}

beforeEach(function () {
    Schema::dropIfExists('make_bread_articles');
    Schema::create('make_bread_articles', function ($table) {
        $table->id();
        $table->string('title');
        $table->string('summary')->nullable();
        $table->boolean('published')->default(false);
    });
});

afterEach(function () {
    Schema::dropIfExists('make_bread_articles');
});

test('make-bread writes a definition with the slug derived from the model name', function () {
    $this->artisan('tardis:make:bread', ['model' => MakeBreadGuardArticle::class])
        ->assertSuccessful();

    $definition = app(JsonBreadSource::class)->find('make_bread_guard_articles');

    expect($definition)->not->toBeNull()
        ->and($definition->model)->toBe(MakeBreadGuardArticle::class);
});

test('make-bread honours an explicit slug', function () {
    $this->artisan('tardis:make:bread', ['model' => MakeBreadGuardArticle::class, 'slug' => 'articles'])
        ->assertSuccessful();

    expect(app(JsonBreadSource::class)->has('articles'))->toBeTrue();
});

test('make-bread derives the required flag from column nullability', function () {
    $this->artisan('tardis:make:bread', ['model' => MakeBreadGuardArticle::class, 'slug' => 'articles'])
        ->assertSuccessful();

    $fields = app(JsonBreadSource::class)->find('articles')->toArray()['fields'];
    $fields = collect($fields)->keyBy('name');

    expect($fields['title']['required'])->toBeTrue()
        ->and($fields['summary']['required'])->toBeFalse();
});

test('make-bread fails for a model class that does not exist', function () {
    $this->artisan('tardis:make:bread', ['model' => 'App\\Models\\DoesNotExist'])
        ->assertFailed();
});

test('make-bread provisions the five BREAD permissions for the new resource', function () {
    $this->artisan('migrate');

    $this->artisan('tardis:make:bread', ['model' => MakeBreadGuardArticle::class, 'slug' => 'articles'])
        ->assertSuccessful();

    expect(Permission::where('group', 'BREAD')->pluck('slug')->sort()->values()->all())
        ->toBe(['add articles', 'browse articles', 'delete articles', 'edit articles', 'read articles']);
});

class MakeBreadNamedModel extends Model
{
    protected $table = 'make_bread_named';

    protected $guarded = [];

    protected $fillable = ['name', 'status', 'avatar', 'draft_code'];

    protected $casts = ['draft_code' => 'string'];
}

test('make-bread picks the first label column as search_key instead of id', function () {
    Schema::dropIfExists('make_bread_named');
    Schema::create('make_bread_named', function ($table) {
        $table->id();
        $table->string('name');
        $table->string('status')->default('draft');
        $table->string('avatar')->nullable();
        $table->string('draft_code')->nullable();
    });

    $this->artisan('tardis:make:bread', ['model' => MakeBreadNamedModel::class, 'slug' => 'named'])
        ->assertSuccessful();

    $definition = app(JsonBreadSource::class)->find('named');

    expect($definition->searchKey)->toBe('name');

    Schema::dropIfExists('make_bread_named');
});

test('make-bread does not mark a NOT NULL column with a default as required', function () {
    Schema::dropIfExists('make_bread_named');
    Schema::create('make_bread_named', function ($table) {
        $table->id();
        $table->string('name');
        $table->string('status')->default('draft');
        $table->string('avatar')->nullable();
        $table->string('draft_code')->nullable();
    });

    $this->artisan('tardis:make:bread', ['model' => MakeBreadNamedModel::class, 'slug' => 'named'])
        ->assertSuccessful();

    $fields = collect(app(JsonBreadSource::class)->find('named')->toArray()['fields'])->keyBy('name');

    expect($fields['name']['required'])->toBeTrue()
        ->and($fields['status']['required'])->toBeFalse();

    Schema::dropIfExists('make_bread_named');
});

test('make-bread keeps the registered image type instead of mapping it to file', function () {
    Schema::dropIfExists('make_bread_named');
    Schema::create('make_bread_named', function ($table) {
        $table->id();
        $table->string('name');
        $table->string('status')->default('draft');
        $table->string('avatar')->nullable();
        $table->string('draft_code')->nullable();
    });

    $this->artisan('tardis:make:bread', ['model' => MakeBreadNamedModel::class, 'slug' => 'named'])
        ->assertSuccessful();

    $fields = collect(app(JsonBreadSource::class)->find('named')->toArray()['fields'])->keyBy('name');

    expect($fields['avatar']['type'])->toBe('image');

    Schema::dropIfExists('make_bread_named');
});

test('make-bread uses a real position column and writes no order column when there is none', function () {
    Schema::dropIfExists('make_bread_positioned_items');
    Schema::create('make_bread_positioned_items', function ($table) {
        $table->id();
        $table->string('title');
        $table->integer('position')->default(0);
    });

    try {
        $this->artisan('tardis:make:bread', ['model' => MakeBreadPositionedItem::class, 'slug' => 'positioned-items'])
            ->assertSuccessful();

        expect(app(JsonBreadSource::class)->find('positioned-items')->orderColumn)->toBe('position');
    } finally {
        Schema::dropIfExists('make_bread_positioned_items');
    }

    $this->artisan('tardis:make:bread', ['model' => MakeBreadGuardArticle::class, 'slug' => 'plain-articles'])
        ->assertSuccessful();

    $definition = app(JsonBreadSource::class)->find('plain-articles');

    expect($definition->orderColumn)->toBeNull()
        ->and((new BreadQuery($definition))->build()->getQuery()->orders)
        ->toBe([['column' => 'make_bread_articles.id', 'direction' => 'asc']]);
});
