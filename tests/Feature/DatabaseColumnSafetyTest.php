<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Models\ActivityLog;

beforeEach(function () {
    Schema::dropIfExists('gizmos');
    Schema::create('gizmos', function ($table) {
        $table->id();
        $table->string('title');
        $table->boolean('active')->default(false);
    });

    // A type the editor has no exact name for: char is shown as string,
    // but re-declaring it would turn it into varchar.
    DB::statement("alter table gizmos add column level char(5) not null default 'x'");
});

afterEach(function () {
    Schema::dropIfExists('gizmos');
});

function gizmoColumn(string $name): array
{
    return collect(Schema::getColumns('gizmos'))->firstWhere('name', $name);
}

function gizmoRow(string $name): int
{
    return array_search($name, array_column(Schema::getColumns('gizmos'), 'name'), true);
}

/**
 * The editor only knows a short list of types and guesses the closest one for
 * an existing column (tinyint(1) reads as "integer"). Saving used to re-declare
 * the column from that guess, so pressing Save on an untouched row changed it.
 */
test('saving an untouched column leaves its definition alone', function () {
    $before = gizmoColumn('active');

    Livewire::test('tardis::pages.database.edit', ['table' => 'gizmos'])
        ->call('saveColumn', gizmoRow('active'))
        ->assertSet('error', null);

    expect(gizmoColumn('active')['type'])->toBe($before['type']);
});

test('renaming a column the editor cannot describe exactly only renames it', function () {
    $before = gizmoColumn('active');

    Livewire::test('tardis::pages.database.edit', ['table' => 'gizmos'])
        ->set('editColumns.'.gizmoRow('active').'.name', 'enabled')
        ->call('saveColumn', gizmoRow('active'))
        ->assertSet('error', null);

    expect(gizmoColumn('enabled')['type'])->toBe($before['type']);
});

test('changing a column the editor cannot describe exactly is refused', function () {
    $before = gizmoColumn('level');

    Livewire::test('tardis::pages.database.edit', ['table' => 'gizmos'])
        ->set('editColumns.'.gizmoRow('level').'.nullable', true)
        ->call('saveColumn', gizmoRow('level'))
        ->assertSet('error', __('tardis::database.column_not_editable', ['column' => 'level']));

    expect(gizmoColumn('level'))->toBe($before);
});

test('the primary key cannot be modified from the editor', function () {
    $before = gizmoColumn('id');

    Livewire::test('tardis::pages.database.edit', ['table' => 'gizmos'])
        ->set('editColumns.'.gizmoRow('id').'.nullable', true)
        ->call('saveColumn', gizmoRow('id'))
        ->assertSet('error', __('tardis::database.column_not_editable', ['column' => 'id']));

    expect(gizmoColumn('id'))->toBe($before);
});

test('a column the editor describes exactly can still be changed', function () {
    Livewire::test('tardis::pages.database.edit', ['table' => 'gizmos'])
        ->set('editColumns.'.gizmoRow('title').'.nullable', true)
        ->call('saveColumn', gizmoRow('title'))
        ->assertSet('error', null);

    expect(gizmoColumn('title')['nullable'])->toBeTrue();
});

test('outside the allowed environments the explorer does not change the schema', function () {
    app()->detectEnvironment(fn () => 'production');

    Livewire::test('tardis::pages.database.edit', ['table' => 'gizmos'])
        ->assertSet('readOnly', true)
        ->set('newColumn', ['name' => 'sku', 'type' => 'string', 'length' => '', 'nullable' => true, 'default' => '', 'primary' => false])
        ->call('addColumn')
        ->assertSet('error', __('tardis::database.schema_changes_disabled'))
        ->call('requestDropTable')
        ->call('dropTable');

    Livewire::test('tardis::pages.database.create')
        ->set('newTableName', 'sprockets')
        ->set('newTableColumns', [['name' => 'title', 'type' => 'string', 'length' => '', 'nullable' => false, 'default' => '', 'primary' => false]])
        ->call('createTable')
        ->assertSet('error', __('tardis::database.schema_changes_disabled'));

    expect(Schema::hasTable('gizmos'))->toBeTrue()
        ->and(Schema::hasColumn('gizmos', 'sku'))->toBeFalse()
        ->and(Schema::hasTable('sprockets'))->toBeFalse();
});

test('schema changes are written to the activity log', function () {
    $this->artisan('migrate');

    Livewire::test('tardis::pages.database.edit', ['table' => 'gizmos'])
        ->set('newColumn', ['name' => 'sku', 'type' => 'string', 'length' => '', 'nullable' => true, 'default' => '', 'primary' => false])
        ->call('addColumn')
        ->assertSet('error', null);

    $entry = ActivityLog::query()->where('model_type', 'tardis.schema')->latest('id')->first();

    expect($entry)->not->toBeNull()
        ->and($entry->action)->toBe('column_added')
        ->and($entry->new_values)->toMatchArray(['table' => 'gizmos', 'column' => 'sku']);
});

test('guessColumnType maps raw column types to the editor types and keeps them on save', function () {
    $driver = Schema::getConnection()->getDriverName();

    if ($driver !== 'sqlite') {
        $this->markTestSkipped('The raw-type table is created with SQLite type names.');
    }

    Schema::dropIfExists('column_kinds');
    DB::statement('create table column_kinds (
        id integer primary key autoincrement,
        ts timestamp null,
        flag tinyint(1) not null default 0,
        token uuid null,
        code char(5) null,
        status enum null,
        sm smallint null,
        md mediumint null
    )');

    $component = Livewire::test('tardis::pages.database.edit', ['table' => 'column_kinds']);
    $types = array_column($component->get('editColumns'), 'type', 'name');

    expect($types['ts'])->toBe('timestamp')
        ->and($types['flag'])->toBe('boolean')
        ->and($types['token'])->toBe('uuid')
        ->and($types['code'])->toBe('string')
        ->and($types['status'])->toBe('string')
        ->and($types['sm'])->toBe('integer')
        ->and($types['md'])->toBe('integer');

    $rawBefore = collect(Schema::getColumns('column_kinds'))->pluck('type', 'name')->all();

    foreach ($component->get('editColumns') as $index => $column) {
        if ($column['name'] === 'id') {
            continue;
        }

        $component->call('saveColumn', $index)
            ->assertSet('error', null)
            ->assertSet('message', __('tardis::database.column_unchanged'));
    }

    expect(collect(Schema::getColumns('column_kinds'))->pluck('type', 'name')->all())->toBe($rawBefore);
});

test('renaming or changing nullability of a known raw type keeps the raw type', function (string $column, string $renamed, string $expected, bool $nullable) {
    $driver = Schema::getConnection()->getDriverName();

    if ($driver !== 'sqlite') {
        $this->markTestSkipped('The raw-type table is created with SQLite type names.');
    }

    Schema::dropIfExists('column_kinds');
    DB::statement('create table column_kinds (
        id integer primary key autoincrement,
        ts timestamp null,
        flag tinyint(1) not null default 0,
        token uuid null,
        code char(5) null,
        status enum null,
        sm smallint null,
        md mediumint null
    )');

    $component = Livewire::test('tardis::pages.database.edit', ['table' => 'column_kinds']);
    $index = array_search($column, array_column($component->get('editColumns'), 'name'), true);

    $component->set("editColumns.$index.name", $renamed)
        ->set("editColumns.$index.nullable", $nullable)
        ->call('saveColumn', $index);

    if (in_array($column, ['code', 'status', 'sm', 'md'], true)) {
        $component->assertSet('error', __('tardis::database.column_not_editable', ['column' => $column]));
    } else {
        $component->assertSet('error', null);
    }

    $after = collect(Schema::getColumns('column_kinds'))->firstWhere('name', $renamed)
        ?? collect(Schema::getColumns('column_kinds'))->firstWhere('name', $column);

    // SQLite has no native timestamp/uuid storage classes; Laravel's schema
    // builder stores them as datetime/varchar there. Other drivers keep the
    // raw type because timestamp()/uuid() re-declare the same type.
    if ($driver === 'sqlite' && $column === 'ts') {
        $expected = 'datetime';
    }
    if ($driver === 'sqlite' && $column === 'token') {
        $expected = 'varchar';
    }

    expect($after['type'])->toBe($expected);

    if (! in_array($column, ['code', 'status', 'sm', 'md'], true)) {
        expect($after['nullable'])->toBe($nullable);
    }

    Schema::dropIfExists('column_kinds');
})->with([
    'timestamp' => ['ts', 'ts_renamed', 'timestamp', false],
    'tinyint(1)' => ['flag', 'flag_renamed', 'tinyint(1)', true],
    'uuid' => ['token', 'token_renamed', 'uuid', false],
    'char' => ['code', 'code_renamed', 'char(5)', false],
    'enum' => ['status', 'status_renamed', 'enum', false],
    'smallint' => ['sm', 'sm_renamed', 'smallint', false],
    'mediumint' => ['md', 'md_renamed', 'mediumint', false],
]);
