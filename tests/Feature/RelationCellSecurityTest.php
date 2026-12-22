<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Bread\RelatedRecords;
use Tardis\Bread\Sources\JsonBreadSource;
use Tardis\Contracts\Plugins\AuthorizationPlugin;
use Tardis\Plugins\PluginManager;

class SecurityTestUser extends Authenticatable
{
    protected $table = 'security_test_users';

    protected $guarded = [];
}

class SecurityCategory extends Model
{
    use SoftDeletes;

    protected $table = 'security_categories';

    protected $guarded = [];
}

class SecurityTag extends Model
{
    protected $table = 'security_tags';

    protected $guarded = [];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }
}

class SecurityComment extends Model
{
    protected $table = 'security_comments';

    protected $guarded = [];
}

class SecurityPost extends Model
{
    use SoftDeletes;

    protected $table = 'security_posts';

    protected $guarded = [];

    public function category()
    {
        return $this->belongsTo(SecurityCategory::class, 'category_id');
    }

    public function categoryAll()
    {
        return $this->belongsTo(SecurityCategory::class, 'category_id')->withTrashed();
    }

    public function tags()
    {
        return $this->belongsToMany(SecurityTag::class, 'security_post_tag', 'post_id', 'tag_id');
    }

    public function comments()
    {
        return $this->hasMany(SecurityComment::class, 'post_id');
    }

    public function subject()
    {
        return $this->morphTo();
    }
}

class SecurityTestAuthorization implements AuthorizationPlugin
{
    /** @var list<string> */
    public static array $allowed = [];

    public function name(): string
    {
        return 'security-test-authz';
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

function allowSecurityAbilities(array $abilities): void
{
    SecurityTestAuthorization::$allowed = $abilities;
}

function securityPostBread(array $overrides = []): array
{
    return $overrides + [
        'slug' => 'security-posts',
        'model' => SecurityPost::class,
        'name' => 'Post',
        'name_plural' => 'Posts',
        'soft_delete' => true,
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'browse' => true],
            ['name' => 'category_id', 'type' => 'belongs_to', 'label' => 'Category', 'browse' => true, 'relation' => 'category', 'label_column' => 'name'],
            ['name' => 'tags', 'type' => 'belongs_to_many', 'label' => 'Tags', 'browse' => true, 'relation' => 'tags', 'label_column' => 'name'],
            ['name' => 'comments', 'type' => 'has_many', 'label' => 'Comments', 'browse' => true, 'relation' => 'comments', 'label_column' => 'body', 'display_limit' => 3],
            ['name' => 'subject', 'type' => 'belongs_to', 'label' => 'Subject', 'browse' => true, 'relation' => 'subject', 'label_column' => 'name'],
        ],
        'relationships' => [],
    ];
}

function securityModelBread(string $slug, string $model, string $name, array $overrides = []): array
{
    return $overrides + [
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

function saveSecurityBreads(array $breads): void
{
    $source = app(JsonBreadSource::class);

    foreach ($breads as $bread) {
        $source->save($bread);
    }
}

beforeEach(function () {
    Schema::create('security_test_users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->nullable();
        $table->string('password')->nullable();
        $table->rememberToken();
        $table->timestamps();
    });

    Schema::create('security_categories', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->unsignedBigInteger('user_id')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('security_tags', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->boolean('active')->default(true);
        $table->timestamps();
    });

    Schema::create('security_posts', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->foreignId('category_id')->nullable();
        $table->string('subject_type')->nullable();
        $table->unsignedBigInteger('subject_id')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('security_post_tag', function (Blueprint $table) {
        $table->unsignedBigInteger('post_id');
        $table->unsignedBigInteger('tag_id');
        $table->primary(['post_id', 'tag_id']);
    });

    Schema::create('security_comments', function (Blueprint $table) {
        $table->id();
        $table->foreignId('post_id');
        $table->string('body');
        $table->timestamps();
    });

    config()->set('auth.providers.users.model', SecurityTestUser::class);

    $this->path = sys_get_temp_dir().'/tardis-security-'.uniqid();
    app()->instance(JsonBreadSource::class, new JsonBreadSource($this->path));

    $manager = app(PluginManager::class);
    $manager->register('security-test-authz', SecurityTestAuthorization::class);
    $manager->enableByDefault('security-test-authz');

    allowSecurityAbilities([]);
});

afterEach(function () {
    File::deleteDirectory($this->path);
    Schema::dropIfExists('security_post_tag');
    Schema::dropIfExists('security_comments');
    Schema::dropIfExists('security_posts');
    Schema::dropIfExists('security_tags');
    Schema::dropIfExists('security_categories');
    Schema::dropIfExists('security_test_users');
});

test('a related BREAD without the browse ability shows no labels', function () {
    saveSecurityBreads([
        securityPostBread(),
        securityModelBread('security-tags', SecurityTag::class, 'Tag'),
    ]);

    allowSecurityAbilities(['browse security-posts']);

    $tag = SecurityTag::create(['name' => 'Secret Tag']);
    $post = SecurityPost::create(['title' => 'Visible post']);
    $post->tags()->attach([$tag->id]);
    $post = SecurityPost::with('tags')->find($post->id);

    $map = RelatedRecords::visibleForRows([$post], 'tags');
    expect($map[$post] ?? collect())->toBeEmpty();

    Livewire::test('tardis::pages.bread.index', ['slug' => 'security-posts'])
        ->assertSee('Visible post')
        ->assertDontSee('Secret Tag');

    $csv = base64_decode(Livewire::test('tardis::pages.bread.index', ['slug' => 'security-posts'])
        ->call('export')->effects['download']['content']);

    expect($csv)->toContain('Visible post')->not->toContain('Secret Tag');
});

test('a related BREAD scope hides records outside it', function () {
    saveSecurityBreads([
        securityPostBread(),
        securityModelBread('security-tags', SecurityTag::class, 'Tag', ['scope' => 'active']),
    ]);

    allowSecurityAbilities(['browse security-posts', 'browse security-tags']);

    $active = SecurityTag::create(['name' => 'Active Tag', 'active' => true]);
    $hidden = SecurityTag::create(['name' => 'Hidden Tag', 'active' => false]);
    $post = SecurityPost::create(['title' => 'Scoped post']);
    $post->tags()->attach([$active->id, $hidden->id]);
    $post = SecurityPost::with('tags')->find($post->id);

    $map = RelatedRecords::visibleForRows([$post], 'tags');
    expect(($map[$post] ?? collect())->pluck('name')->all())->toBe(['Active Tag']);

    $csv = base64_decode(Livewire::test('tardis::pages.bread.index', ['slug' => 'security-posts'])
        ->call('export')->effects['download']['content']);

    expect($csv)->toContain('Active Tag')->not->toContain('Hidden Tag');
});

test('an owner-restricted related BREAD hides another owner\'s record', function () {
    saveSecurityBreads([
        securityPostBread(),
        securityModelBread('security-categories', SecurityCategory::class, 'Category', ['owner_column' => 'user_id']),
    ]);

    allowSecurityAbilities(['browse security-posts', 'browse security-categories']);

    $ada = SecurityTestUser::create(['name' => 'Ada']);
    $bob = SecurityTestUser::create(['name' => 'Bob']);

    $mine = SecurityCategory::create(['name' => 'My Cat', 'user_id' => $ada->id]);
    $theirs = SecurityCategory::create(['name' => 'Other Cat', 'user_id' => $bob->id]);
    $minePost = SecurityPost::create(['title' => 'Mine', 'category_id' => $mine->id]);
    $theirsPost = SecurityPost::create(['title' => 'Theirs', 'category_id' => $theirs->id]);

    $this->actingAs($ada);

    $minePost = SecurityPost::with('category')->find($minePost->id);
    $theirsPost = SecurityPost::with('category')->find($theirsPost->id);
    $map = RelatedRecords::visibleForRows([$minePost, $theirsPost], 'category');

    expect(($map[$minePost] ?? collect())->pluck('name')->all())->toBe(['My Cat'])
        ->and($map[$theirsPost] ?? collect())->toBeEmpty();

    $csv = base64_decode(Livewire::test('tardis::pages.bread.index', ['slug' => 'security-posts'])
        ->call('export')->effects['download']['content']);

    expect($csv)->toContain('My Cat')->not->toContain('Other Cat');
});

test('a row never shows a record attached only to another row', function () {
    saveSecurityBreads([
        securityPostBread(),
        securityModelBread('security-tags', SecurityTag::class, 'Tag'),
    ]);

    allowSecurityAbilities(['browse security-posts', 'browse security-tags']);

    $one = SecurityTag::create(['name' => 'Tag One']);
    $two = SecurityTag::create(['name' => 'Tag Two']);
    $first = SecurityPost::create(['title' => 'First']);
    $second = SecurityPost::create(['title' => 'Second']);
    $first->tags()->attach([$one->id]);
    $second->tags()->attach([$two->id]);

    $first = SecurityPost::with('tags')->find($first->id);
    $second = SecurityPost::with('tags')->find($second->id);
    $map = RelatedRecords::visibleForRows([$first, $second], 'tags');

    expect(($map[$first] ?? collect())->pluck('name')->all())->toBe(['Tag One'])
        ->and(($map[$second] ?? collect())->pluck('name')->all())->toBe(['Tag Two']);
});

test('a morphTo relation keeps two types apart even when they share an id', function () {
    saveSecurityBreads([
        securityPostBread(),
        securityModelBread('security-tags', SecurityTag::class, 'Tag'),
        securityModelBread('security-categories', SecurityCategory::class, 'Category'),
    ]);

    allowSecurityAbilities(['browse security-posts', 'browse security-tags', 'browse security-categories']);

    $tag = SecurityTag::create(['name' => 'Tag One']);
    $category = SecurityCategory::create(['name' => 'Cat One']);

    expect($tag->id)->toBe($category->id);

    $first = SecurityPost::create([
        'title' => 'Tagged post',
        'subject_type' => SecurityTag::class,
        'subject_id' => $tag->id,
    ]);
    $second = SecurityPost::create([
        'title' => 'Categorised post',
        'subject_type' => SecurityCategory::class,
        'subject_id' => $category->id,
    ]);

    $first = SecurityPost::with('subject')->find($first->id);
    $second = SecurityPost::with('subject')->find($second->id);
    $map = RelatedRecords::visibleForRows([$first, $second], 'subject');

    expect(($map[$first] ?? collect())->pluck('name')->all())->toBe(['Tag One'])
        ->and(($map[$second] ?? collect())->pluck('name')->all())->toBe(['Cat One']);
});

test('a soft deleted related category is excluded by its BREAD query', function () {
    saveSecurityBreads([
        securityPostBread([
            'fields' => [
                ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'browse' => true],
                ['name' => 'category_id', 'type' => 'belongs_to', 'label' => 'Category', 'browse' => true, 'relation' => 'categoryAll', 'label_column' => 'name'],
            ],
        ]),
        securityModelBread('security-categories', SecurityCategory::class, 'Category'),
    ]);

    allowSecurityAbilities(['browse security-posts', 'browse security-categories']);

    $gone = SecurityCategory::create(['name' => 'Gone Cat']);
    $gone->delete();

    $post = SecurityPost::create(['title' => 'Post', 'category_id' => $gone->id]);
    $post = SecurityPost::with('categoryAll')->find($post->id);

    expect($post->categoryAll)->not->toBeNull();

    $map = RelatedRecords::visibleForRows([$post], 'categoryAll');
    expect($map[$post] ?? collect())->toBeEmpty();

    $csv = base64_decode(Livewire::test('tardis::pages.bread.index', ['slug' => 'security-posts'])
        ->call('export')->effects['download']['content']);

    expect($csv)->toContain('Post')->not->toContain('Gone Cat');
});
