<?php

declare(strict_types=1);

use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tardis\Support\SchemaState;

test('it reads the table list once for several hasTable calls', function () {
    $this->artisan('migrate');

    $state = app(SchemaState::class);
    $state->forget();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $state->hasTable('tardis_roles');
    $queriesForFirstCall = count(DB::getQueryLog());

    expect($state->hasTable('tardis_roles'))->toBeTrue()
        ->and($state->hasTable('tardis_permissions'))->toBeTrue()
        ->and($state->hasTable('definitely_missing_table'))->toBeFalse();

    expect(count(DB::getQueryLog()))->toBe($queriesForFirstCall);
});

test('forget makes a newly created table visible', function () {
    $this->artisan('migrate');

    $state = app(SchemaState::class);
    $state->forget();

    expect($state->hasTable('tmp_schema_state_test'))->toBeFalse();

    Schema::create('tmp_schema_state_test', function (Blueprint $table) {
        $table->id();
    });

    expect($state->hasTable('tmp_schema_state_test'))->toBeFalse();

    $state->forget();

    expect($state->hasTable('tmp_schema_state_test'))->toBeTrue();
});

test('a MigrationsEnded event clears the cached table list', function () {
    $this->artisan('migrate');

    $state = app(SchemaState::class);
    $state->forget();
    $state->hasTable('tardis_roles');

    Schema::create('tmp_schema_state_migrated', function (Blueprint $table) {
        $table->id();
    });

    expect($state->hasTable('tmp_schema_state_migrated'))->toBeFalse();

    Event::dispatch(new MigrationsEnded('up'));

    expect($state->hasTable('tmp_schema_state_migrated'))->toBeTrue();
});

test('a table of another database on the same server does not count', function () {
    // SQLite calls it an attached database, PostgreSQL a schema.
    [$create, $drop] = match (DB::getDriverName()) {
        'sqlite' => ["ATTACH DATABASE ':memory:' AS tardis_other", 'DETACH DATABASE tardis_other'],
        'pgsql' => ['CREATE SCHEMA tardis_other', 'DROP SCHEMA tardis_other CASCADE'],
        default => ['CREATE DATABASE tardis_other', 'DROP DATABASE tardis_other'],
    };

    DB::statement($create);

    try {
        DB::statement('CREATE TABLE tardis_other.tmp_other_application (id INTEGER)');

        $state = app(SchemaState::class);
        $state->forget();

        expect($state->hasTable('tmp_other_application'))->toBeFalse();
    } finally {
        DB::statement($drop);
    }
});

test('a prefixed connection does not count the table without its prefix', function () {
    Schema::create('tmp_prefix_probe', fn (Blueprint $table) => $table->id());

    try {
        DB::connection()->setTablePrefix('app_');

        $state = app(SchemaState::class);
        $state->forget();

        expect($state->hasTable('tmp_prefix_probe'))->toBeFalse();

        Schema::create('tmp_prefix_probe', fn (Blueprint $table) => $table->id());
        $state->forget();

        expect($state->hasTable('tmp_prefix_probe'))->toBeTrue();
    } finally {
        Schema::dropIfExists('tmp_prefix_probe');
        DB::connection()->setTablePrefix('');
        Schema::dropIfExists('tmp_prefix_probe');
    }
});
