<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Bread\ForeignKeyViolation;
use Tardis\Bread\RecordInUseException;
use Tardis\Bread\Sources\JsonBreadSource;

class RestrictParent extends Model
{
    protected $table = 'restrict_parents';

    protected $guarded = [];

    public $timestamps = false;
}

class RestrictSoftParent extends Model
{
    use SoftDeletes;

    protected $table = 'restrict_soft_parents';

    protected $guarded = [];

    public $timestamps = false;
}

class RestrictChild extends Model
{
    protected $table = 'restrict_children';

    protected $guarded = [];

    public $timestamps = false;
}

class RestrictApiUser extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name')->nullable();
    });
    Schema::create('restrict_parents', function (Blueprint $table) {
        $table->id();
        $table->string('title');
    });
    Schema::create('restrict_soft_parents', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->softDeletes();
    });
    Schema::create('restrict_children', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->unsignedBigInteger('parent_id')->nullable();
        $table->unsignedBigInteger('soft_parent_id')->nullable();
        $table->foreign('parent_id')->references('id')->on('restrict_parents')->restrictOnDelete();
        $table->foreign('soft_parent_id')->references('id')->on('restrict_soft_parents')->restrictOnDelete();
    });

    DB::statement('PRAGMA foreign_keys = ON');

    $this->path = sys_get_temp_dir().'/tardis-restrict-'.uniqid();
    config()->set('tardis.bread.path', $this->path);
    $source = app(JsonBreadSource::class);

    $source->save([
        'slug' => 'parents',
        'model' => RestrictParent::class,
        'name' => 'Parent',
        'name_plural' => 'Parents',
        'fields' => [['name' => 'title', 'type' => 'text']],
    ]);
    $source->save([
        'slug' => 'soft-parents',
        'model' => RestrictSoftParent::class,
        'name' => 'Soft Parent',
        'name_plural' => 'Soft Parents',
        'soft_delete' => true,
        'fields' => [['name' => 'title', 'type' => 'text']],
    ]);
});

afterEach(fn () => File::deleteDirectory($this->path));

test('deleting a record referenced by a restrict foreign key shows a translated message and keeps it', function () {
    $parent = RestrictParent::create(['title' => 'Used']);
    $child = RestrictChild::create(['title' => 'Child', 'parent_id' => $parent->id]);

    Livewire::test('tardis::pages.bread.index', ['slug' => 'parents'])
        ->call('delete', $parent->id)
        ->assertSee(__('tardis::bread.delete_in_use'))
        ->assertDontSee('SQLSTATE');

    expect(RestrictParent::find($parent->id))->not->toBeNull()
        ->and(RestrictChild::find($child->id))->not->toBeNull();
});

test('a bulk delete stays all or nothing when one record is referenced', function () {
    $safe = RestrictParent::create(['title' => 'Free']);
    $used = RestrictParent::create(['title' => 'Used']);
    RestrictChild::create(['title' => 'Child', 'parent_id' => $used->id]);

    Livewire::test('tardis::pages.bread.index', ['slug' => 'parents'])
        ->set('selected', [$safe->id, $used->id])
        ->call('runBulk', 'delete')
        ->assertSee(__('tardis::bread.delete_in_use'));

    expect(RestrictParent::find($safe->id))->not->toBeNull()
        ->and(RestrictParent::find($used->id))->not->toBeNull();
});

test('permanently deleting a referenced trashed record is refused with the translated message', function () {
    $parent = RestrictSoftParent::create(['title' => 'Used']);
    RestrictChild::create(['title' => 'Child', 'soft_parent_id' => $parent->id]);
    $parent->delete();

    Livewire::test('tardis::pages.bread.index', ['slug' => 'soft-parents'])
        ->set('trashed', 'only')
        ->call('forceDelete', $parent->id)
        ->assertSee(__('tardis::bread.delete_in_use'));

    expect(RestrictSoftParent::withTrashed()->find($parent->id))->not->toBeNull();
});

test('the JSON API answers 409 when a delete violates a restrict foreign key', function () {
    config()->set('auth.providers.users.model', RestrictApiUser::class);
    config()->set('tardis.api.enabled', true);
    config()->set('tardis.api.middleware', ['api']);
    Route::group([], __DIR__.'/../../routes/api.php');
    app('router')->getRoutes()->refreshNameLookups();

    $user = RestrictApiUser::create(['name' => 'Ada']);
    $parent = RestrictParent::create(['title' => 'Used']);
    RestrictChild::create(['title' => 'Child', 'parent_id' => $parent->id]);

    $this->actingAs($user)->deleteJson('/api/tardis/parents/'.$parent->id)
        ->assertStatus(409)
        ->assertJsonPath('message', __('tardis::bread.delete_in_use'));

    expect(RestrictParent::find($parent->id))->not->toBeNull();
});

test('only a foreign key violation counts as a record in use', function () {
    $foreign = new QueryException('testing', 'delete from x', [], new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 FOREIGN KEY constraint failed', 23000));
    $notNull = new QueryException('testing', 'delete from x', [], new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 NOT NULL constraint failed: x.y', 23000));
    $restrict = new QueryException('testing', 'delete from x', [], new PDOException('SQLSTATE[23001]: Restrict violation: 7 ERROR: update or delete on table x violates RESTRICT', 23001));

    expect(ForeignKeyViolation::is($foreign))->toBeTrue()
        ->and(ForeignKeyViolation::is($restrict))->toBeTrue()
        ->and(ForeignKeyViolation::is($notNull))->toBeFalse();
});

test('guard turns only a foreign key refusal into a record-in-use error and rethrows the rest', function () {
    expect(ForeignKeyViolation::guard(fn () => 'deleted'))->toBe('deleted');

    $foreign = new QueryException('testing', 'delete from x', [], new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 FOREIGN KEY constraint failed', 23000));

    expect(fn () => ForeignKeyViolation::guard(fn () => throw $foreign))
        ->toThrow(RecordInUseException::class, __('tardis::bread.delete_in_use'));

    $other = new QueryException('testing', 'delete from x', [], new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 NOT NULL constraint failed: x.y', 23000));

    try {
        ForeignKeyViolation::guard(fn () => throw $other);
        $this->fail('The non-foreign-key error was swallowed.');
    } catch (QueryException $e) {
        expect($e)->toBe($other);
    }
});
