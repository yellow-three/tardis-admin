<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tardis\Contracts\Plugins\AuthorizationPlugin;
use Tardis\Plugins\PluginManager;

class SystemPageQueryCountPlugin implements AuthorizationPlugin
{
    /** @var list<string> */
    public static array $allowed = [];

    public function name(): string
    {
        return 'system-page-query-count';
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

test('rendering the system page runs the table check query once', function () {
    $manager = app(PluginManager::class);
    $manager->register('system-page-query-count', SystemPageQueryCountPlugin::class);
    $manager->enableByDefault('system-page-query-count');
    SystemPageQueryCountPlugin::$allowed = ['view system'];

    Livewire::test('tardis::pages.system')->assertOk();

    DB::flushQueryLog();
    DB::enableQueryLog();

    Livewire::test('tardis::pages.system')->assertOk();

    $tableChecks = collect(DB::getQueryLog())
        ->filter(fn (array $query) => str_contains($query['query'], 'pragma_table_list')
            || (str_contains($query['query'], 'sqlite_master') && str_contains($query['query'], 'exists'))
            || str_contains($query['query'], 'information_schema.tables'))
        ->count();

    expect($tableChecks)->toBe(1);
});
