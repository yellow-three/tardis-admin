<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tardis\Bread\Import\CsvImporter;
use Tardis\Bread\Sources\JsonBreadSource;
use Tardis\Contracts\Plugins\AuthorizationPlugin;
use Tardis\Plugins\PluginManager;

class EntryPointPost extends Model
{
    protected $table = 'entry_point_posts';

    protected $guarded = [];

    public $timestamps = false;
}

class EntryPointUser extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];
}

class EntryPointAuthorization implements AuthorizationPlugin
{
    public function name(): string
    {
        return 'entry-point-authz';
    }

    public function can(string $ability, mixed $model = null): bool
    {
        return true;
    }

    public function authorize(string $ability, mixed $model = null): void
    {
        //
    }
}

beforeEach(function () {
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name')->nullable();
        $table->timestamps();
    });
    Schema::create('entry_point_posts', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->string('email')->nullable();
    });

    $this->artisan('migrate');
    config()->set('auth.providers.users.model', EntryPointUser::class);
    config()->set('tardis.api.enabled', true);
    config()->set('tardis.api.middleware', ['api']);
    Route::group([], __DIR__.'/../../routes/api.php');
    app('router')->getRoutes()->refreshNameLookups();

    $manager = app(PluginManager::class);
    $manager->register('entry-point-authz', EntryPointAuthorization::class);
    $manager->enable('entry-point-authz');

    $this->breadPath = sys_get_temp_dir().'/tardis-entry-point-'.uniqid();
    app()->instance(JsonBreadSource::class, $this->source = new JsonBreadSource($this->breadPath));
    $this->source->save([
        'slug' => 'posts',
        'model' => EntryPointPost::class,
        'name' => 'Post',
        'name_plural' => 'Posts',
        'search_key' => 'title',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'label' => 'Başlık', 'validation' => ['nullable']],
            ['name' => 'email', 'type' => 'text', 'label' => 'E-posta', 'validation' => ['nullable', 'unique:entry_point_posts,email']],
        ],
    ]);

    $this->user = EntryPointUser::create(['name' => 'Ada']);
});

afterEach(fn () => File::deleteDirectory($this->breadPath));

test('API update ignores the edited record for a unique rule and uses the field label in errors', function () {
    $post = EntryPointPost::create(['title' => 'First', 'email' => 'same@example.com']);

    $this->actingAs($this->user)
        ->putJson("/api/tardis/posts/{$post->id}", ['title' => 'Changed', 'email' => 'same@example.com'])
        ->assertOk()
        ->assertJsonPath('data.title', 'Changed');

    expect($post->fresh()->email)->toBe('same@example.com');

    $this->actingAs($this->user)
        ->postJson('/api/tardis/posts', ['title' => 'Another', 'email' => 'same@example.com'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', fn (string $message) => str_contains($message, 'E-posta'));
});

test('API and CSV report a missing NOT NULL column instead of throwing', function () {
    $post = EntryPointPost::create(['title' => 'Keep', 'email' => 'keep@example.com']);

    $this->actingAs($this->user)
        ->putJson("/api/tardis/posts/{$post->id}", ['title' => null, 'email' => 'keep@example.com'])
        ->assertUnprocessable();

    expect($post->fresh()->title)->toBe('Keep');

    $file = tempnam(sys_get_temp_dir(), 'tardis-csv-');
    file_put_contents($file, "id,title,email\n{$post->id},,keep@example.com\n");

    try {
        $result = (new CsvImporter('posts', $this->source->find('posts')))->import($file);
    } finally {
        @unlink($file);
    }

    expect($result->updated)->toBe(0)
        ->and($result->errors)->not->toBeEmpty();
});

test('CSV update ignores the updated record for a unique rule', function () {
    $post = EntryPointPost::create(['title' => 'First', 'email' => 'same@example.com']);

    $file = tempnam(sys_get_temp_dir(), 'tardis-csv-');
    file_put_contents($file, "id,title,email\n{$post->id},Changed,same@example.com\n");

    try {
        $result = (new CsvImporter('posts', $this->source->find('posts')))->import($file);
    } finally {
        @unlink($file);
    }

    expect($result->updated)->toBe(1)
        ->and($result->errors)->toBe([])
        ->and($post->fresh()->title)->toBe('Changed');
});
