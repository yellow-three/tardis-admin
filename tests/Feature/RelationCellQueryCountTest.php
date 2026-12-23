<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tardis\Bread\Sources\JsonBreadSource;

class QueryCountCategory extends Model
{
    protected $table = 'query_count_categories';

    protected $guarded = [];
}

class QueryCountTag extends Model
{
    protected $table = 'query_count_tags';

    protected $guarded = [];
}

class QueryCountComment extends Model
{
    protected $table = 'query_count_comments';

    protected $guarded = [];
}

class QueryCountPost extends Model
{
    use SoftDeletes;

    protected $table = 'query_count_posts';

    protected $guarded = [];

    public function category()
    {
        return $this->belongsTo(QueryCountCategory::class, 'category_id');
    }

    public function tags()
    {
        return $this->belongsToMany(
            QueryCountTag::class,
            'query_count_post_tag',
            'post_id',
            'tag_id'
        );
    }

    public function comments()
    {
        return $this->hasMany(QueryCountComment::class, 'post_id');
    }
}

function queryCountBread(array $overrides = []): array
{
    return $overrides + [
        'slug' => 'query-count-posts',
        'model' => QueryCountPost::class,
        'name' => 'Post',
        'name_plural' => 'Posts',
        'soft_delete' => true,
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'browse' => true, 'searchable' => true],
            ['name' => 'category_id', 'type' => 'belongs_to', 'label' => 'Category', 'browse' => true, 'relation' => 'category', 'label_column' => 'name'],
            ['name' => 'tags', 'type' => 'belongs_to_many', 'label' => 'Tags', 'browse' => true, 'relation' => 'tags', 'label_column' => 'name'],
            ['name' => 'comments', 'type' => 'has_many', 'label' => 'Comments', 'browse' => true, 'relation' => 'comments', 'label_column' => 'body', 'display_limit' => 3],
        ],
        'relationships' => [],
    ];
}

function relatedCountBread(string $slug, string $model, string $name): array
{
    return [
        'slug' => $slug,
        'model' => $model,
        'name' => $name,
        'name_plural' => $name.'s',
        'fields' => [
            ['name' => 'name', 'type' => 'text', 'label' => 'Name', 'browse' => true],
        ],
        'relationships' => [],
    ];
}

beforeEach(function () {
    Schema::create('query_count_categories', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });

    Schema::create('query_count_tags', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });

    Schema::create('query_count_posts', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->foreignId('category_id')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('query_count_post_tag', function (Blueprint $table) {
        $table->unsignedBigInteger('post_id');
        $table->unsignedBigInteger('tag_id');
        $table->primary(['post_id', 'tag_id']);
    });

    Schema::create('query_count_comments', function (Blueprint $table) {
        $table->id();
        $table->foreignId('post_id');
        $table->string('body');
        $table->timestamps();
    });

    $this->path = sys_get_temp_dir().'/tardis-query-count-'.uniqid();
    app()->instance(JsonBreadSource::class, new JsonBreadSource($this->path));

    $source = new JsonBreadSource($this->path);
    $source->save(queryCountBread());
    $source->save(relatedCountBread('query-count-categories', QueryCountCategory::class, 'Category'));
    $source->save(relatedCountBread('query-count-tags', QueryCountTag::class, 'Tag'));
    $source->save(relatedCountBread('query-count-comments', QueryCountComment::class, 'Comment'));
});

afterEach(function () {
    File::deleteDirectory($this->path);
    Schema::dropIfExists('query_count_post_tag');
    Schema::dropIfExists('query_count_comments');
    Schema::dropIfExists('query_count_posts');
    Schema::dropIfExists('query_count_tags');
    Schema::dropIfExists('query_count_categories');
});

function createCountData(int $postCount): void
{
    $category = QueryCountCategory::create(['name' => 'Cat 1']);
    $tag = QueryCountTag::create(['name' => 'Tag 1']);

    for ($i = 1; $i <= $postCount; $i++) {
        $post = QueryCountPost::create([
            'title' => "Post {$i}",
            'category_id' => $category->id,
        ]);
        $post->tags()->attach([$tag->id]);

        for ($j = 1; $j <= 2; $j++) {
            QueryCountComment::create(['post_id' => $post->id, 'body' => "Comment {$j} on post {$i}"]);
        }
    }
}

function countListPageQueries(int $postCount): int
{
    createCountData($postCount);

    // Warm the caches
    $page = Livewire::test('tardis::pages.bread.index', ['slug' => 'query-count-posts', 'perPage' => 100]);
    $page->assertOk()->assertSee('Cat 1')->assertSee('Tag 1')->assertSee('Comment 1 on post 1');

    DB::flushQueryLog();
    DB::enableQueryLog();

    $page->call('$refresh')->assertOk()->assertSee('Cat 1')->assertSee('Tag 1');

    return count(DB::getQueryLog());
}

/**
 * @return array{queries: int, content: string}
 */
function countExportQueries(int $postCount, string $format = 'csv'): array
{
    createCountData($postCount);

    // Warm the caches
    Livewire::test('tardis::pages.bread.index', ['slug' => 'query-count-posts', 'perPage' => 100])->call('export', $format);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $download = Livewire::test('tardis::pages.bread.index', ['slug' => 'query-count-posts', 'perPage' => 100])
        ->call('export', $format)
        ->effects['download'] ?? [];

    return [
        'queries' => count(DB::getQueryLog()),
        'content' => base64_decode((string) ($download['content'] ?? '')),
    ];
}

/** @return list<list<mixed>> the first sheet of a workbook */
function countXlsxRows(string $contents): array
{
    $path = (string) tempnam(sys_get_temp_dir(), 'tardis-query-count-xlsx-');
    file_put_contents($path, $contents);

    $reader = new Reader;
    $reader->open($path);
    $rows = [];

    try {
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }

            break;
        }
    } finally {
        $reader->close();
        unlink($path);
    }

    return $rows;
}

test('the list page query count is constant regardless of row count', function () {
    $countWithThree = countListPageQueries(3);
    $countWithThirty = countListPageQueries(30);

    expect($countWithThirty)->toBe($countWithThree)
        ->and($countWithThree)->toBeLessThan(25);
});

test('the CSV export query count is constant regardless of row count', function () {
    $three = countExportQueries(3, 'csv');
    $thirty = countExportQueries(30, 'csv');

    expect($thirty['content'])->toContain('Cat 1')->toContain('Tag 1')->toContain('Comment 1 on post 1')
        ->and($thirty['queries'])->toBe($three['queries'])
        ->and($three['queries'])->toBeLessThan(30);
});

test('the XLSX export query count is constant regardless of row count', function () {
    if (! class_exists(Writer::class)) {
        $this->markTestSkipped('openspout is not available');
    }

    $three = countExportQueries(3, 'xlsx');
    $thirty = countExportQueries(30, 'xlsx');
    $rows = countXlsxRows($thirty['content']);

    expect(json_encode($rows))->toContain('Cat 1')->toContain('Tag 1')->toContain('Comment 1 on post 1')
        ->and($thirty['queries'])->toBe($three['queries'])
        ->and($three['queries'])->toBeLessThan(30);
});
