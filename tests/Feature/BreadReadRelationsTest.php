<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Bread\Sources\JsonBreadSource;
use Tardis\Contracts\Plugins\AuthorizationPlugin;
use Tardis\Plugins\PluginManager;

class ReadRelPost extends Model
{
    protected $table = 'read_rel_posts';

    protected $guarded = [];

    public $timestamps = false;

    public function tags()
    {
        return $this->belongsToMany(ReadRelTag::class, 'read_rel_post_tag', 'post_id', 'tag_id');
    }

    public function comments()
    {
        return $this->hasMany(ReadRelComment::class, 'post_id');
    }

    public function profile()
    {
        return $this->hasOne(ReadRelProfile::class, 'post_id');
    }
}

class ReadRelTag extends Model
{
    protected $table = 'read_rel_tags';

    protected $guarded = [];

    public $timestamps = false;

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('hidden', false);
    }
}

class ReadRelComment extends Model
{
    protected $table = 'read_rel_comments';

    protected $guarded = [];

    public $timestamps = false;
}

class ReadRelProfile extends Model
{
    protected $table = 'read_rel_profiles';

    protected $guarded = [];

    public $timestamps = false;
}

class ReadRelAuth implements AuthorizationPlugin
{
    /** @var list<string> */
    public static array $allowed = [];

    public function name(): string
    {
        return 'read-rel-auth';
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

beforeEach(function () {
    foreach (['read_rel_post_tag', 'read_rel_posts', 'read_rel_tags', 'read_rel_comments', 'read_rel_profiles'] as $table) {
        Schema::dropIfExists($table);
    }

    Schema::create('read_rel_posts', function (Blueprint $table) {
        $table->id();
        $table->string('title');
    });
    Schema::create('read_rel_tags', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->boolean('hidden')->default(false);
    });
    Schema::create('read_rel_post_tag', function (Blueprint $table) {
        $table->foreignId('post_id');
        $table->foreignId('tag_id');
    });
    Schema::create('read_rel_comments', function (Blueprint $table) {
        $table->id();
        $table->foreignId('post_id');
        $table->string('body');
    });
    Schema::create('read_rel_profiles', function (Blueprint $table) {
        $table->id();
        $table->foreignId('post_id');
        $table->string('name');
    });

    $this->path = sys_get_temp_dir().'/tardis-read-rel-'.uniqid();
    $source = new JsonBreadSource($this->path);
    app()->instance(JsonBreadSource::class, $source);

    $source->save([
        'slug' => 'read-rel-tags', 'model' => ReadRelTag::class, 'name' => 'Tag', 'name_plural' => 'Tags',
        'scope' => 'visible',
        'fields' => [['name' => 'name', 'type' => 'text']],
    ]);
    $source->save([
        'slug' => 'read-rel-comments', 'model' => ReadRelComment::class, 'name' => 'Comment', 'name_plural' => 'Comments',
        'fields' => [['name' => 'body', 'type' => 'text']],
    ]);
    $source->save([
        'slug' => 'read-rel-profiles', 'model' => ReadRelProfile::class, 'name' => 'Profile', 'name_plural' => 'Profiles',
        'fields' => [['name' => 'name', 'type' => 'text']],
    ]);
    $source->save([
        'slug' => 'read-rel-posts', 'model' => ReadRelPost::class, 'name' => 'Post', 'name_plural' => 'Posts',
        'fields' => [
            'title' => ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'browse' => true, 'read' => true],
            'tags' => ['name' => 'tags', 'type' => 'belongs_to_many', 'label' => 'Tags', 'relation' => 'tags', 'model' => ReadRelTag::class, 'label_column' => 'name', 'browse' => true, 'read' => true],
            'comments' => ['name' => 'comments', 'type' => 'has_many', 'label' => 'Comments', 'relation' => 'comments', 'model' => ReadRelComment::class, 'label_column' => 'body', 'browse' => true, 'read' => true],
            'profile' => ['name' => 'profile', 'type' => 'has_one', 'label' => 'Profile', 'relation' => 'profile', 'model' => ReadRelProfile::class, 'label_column' => 'name', 'browse' => true, 'read' => true],
        ],
        'layout' => ['read' => ['title', 'tags', 'comments', 'profile']],
    ]);

    $manager = app(PluginManager::class);
    $manager->register('read-rel-auth', ReadRelAuth::class);
    $manager->enable('read-rel-auth');
    ReadRelAuth::$allowed = [
        'browse read-rel-posts', 'read read-rel-posts',
        'browse read-rel-tags', 'browse read-rel-comments', 'browse read-rel-profiles',
    ];

    $this->post = ReadRelPost::create(['title' => 'Hello']);
    $public = ReadRelTag::create(['name' => 'Public tag']);
    $hidden = ReadRelTag::create(['name' => 'Hidden tag', 'hidden' => true]);
    $this->post->tags()->attach([$public->id, $hidden->id]);
    ReadRelComment::create(['post_id' => $this->post->id, 'body' => 'Nice comment']);
    ReadRelProfile::create(['post_id' => $this->post->id, 'name' => 'Ada profile']);
});

afterEach(function () {
    ReadRelAuth::$allowed = [];
    File::deleteDirectory($this->path);
});

test('the read page shows labels for belongs_to_many, has_many and has_one relations', function () {
    $html = Livewire::test('tardis::pages.bread.read', ['slug' => 'read-rel-posts', 'id' => $this->post->id])->html();

    expect($html)->toContain('Public tag')
        ->toContain('Nice comment')
        ->toContain('Ada profile')
        ->not->toContain('Hidden tag');
});

test('read relation labels obey the related BREAD browse ability', function () {
    ReadRelAuth::$allowed = array_values(array_filter(
        ReadRelAuth::$allowed,
        fn (string $ability) => $ability !== 'browse read-rel-comments'
    ));

    $html = Livewire::test('tardis::pages.bread.read', ['slug' => 'read-rel-posts', 'id' => $this->post->id])->html();

    expect($html)->toContain('Public tag')
        ->toContain('Ada profile')
        ->not->toContain('Nice comment');
});
