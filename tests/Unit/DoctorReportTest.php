<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tardis\Bread\BreadManager;
use Tardis\Diagnostics\CheckResult;
use Tardis\Diagnostics\DoctorReport;
use Tardis\Support\SchemaState;

beforeEach(function () {
    File::ensureDirectoryExists(storage_path('framework'));

    $this->publicDir = sys_get_temp_dir().'/tardis-public-'.uniqid();
    File::ensureDirectoryExists($this->publicDir);
    app()->usePublicPath($this->publicDir);
});

afterEach(function () {
    File::deleteDirectory($this->publicDir);
});

function reportCheck(DoctorReport $report, string $name): CheckResult
{
    foreach ($report->checks as $check) {
        if ($check->name === $name) {
            return $check;
        }
    }

    throw new RuntimeException("No check named [{$name}].");
}

test('run returns thirteen checks', function () {
    expect(DoctorReport::run()->checks)->toHaveCount(13);
});

test('toArray exposes the ok flag and the check shape', function () {
    $array = DoctorReport::run()->toArray();

    expect($array)->toHaveKeys(['ok', 'checks'])
        ->and($array['checks'][0])->toHaveKeys(['name', 'status', 'message', 'hint']);
});

test('toJson produces valid json', function () {
    expect(json_decode(DoctorReport::run()->toJson(), true))->toBeArray();
});

test('the php version check passes on a supported runtime', function () {
    expect(reportCheck(DoctorReport::run(), 'PHP version')->isOk())->toBeTrue();
});

test('the storage check fails when a directory is missing', function () {
    File::deleteDirectory(storage_path('framework'));

    expect(reportCheck(DoctorReport::run(), 'Storage')->isFailure())->toBeTrue();
});

test('the tables check fails before migrating and passes after', function () {
    expect(reportCheck(DoctorReport::run(), 'Database tables')->isFailure())->toBeTrue();

    $this->artisan('migrate', ['--force' => true])->assertSuccessful();

    expect(reportCheck(DoctorReport::run(), 'Database tables')->isOk())->toBeTrue();
});

test('the route cache check warns when a cached route file exists', function () {
    $path = app()->getCachedRoutesPath();
    File::ensureDirectoryExists(dirname($path));
    File::put($path, '<?php return [];');

    try {
        expect(reportCheck(DoctorReport::run(), 'Route cache')->isWarning())->toBeTrue();
    } finally {
        File::delete($path);
    }
});

test('the assets check passes with nothing published: the package serves them', function () {
    expect(reportCheck(DoctorReport::run(), 'Core assets')->isOk())->toBeTrue();
});

test('the assets check warns about a copy left from publishing', function () {
    File::ensureDirectoryExists($this->publicDir.'/vendor/tardis/assets');

    expect(reportCheck(DoctorReport::run(), 'Core assets')->isWarning())->toBeTrue();
});

test('the themes check needs no build artefact: a fresh install passes it', function () {
    expect(reportCheck(DoctorReport::run(), 'Themes')->isOk())->toBeTrue();
});

test('the themes check warns about a corrupt themes.json', function () {
    File::ensureDirectoryExists(storage_path('tardis'));
    File::put(storage_path('tardis/themes.json'), '{not json');

    expect(reportCheck(DoctorReport::run(), 'Themes')->isWarning())->toBeTrue();
});

test('the bread check fails for a definition whose model is missing', function () {
    app(BreadManager::class)->save([
        'slug' => 'ghosts',
        'model' => 'App\\Models\\Ghost',
        'name' => 'Ghost',
        'name_plural' => 'Ghosts',
    ]);

    expect(reportCheck(DoctorReport::run(), 'BREAD definitions')->isFailure())->toBeTrue();
});

test('hasFailures is true when any check fails', function () {
    expect(DoctorReport::run()->hasFailures())->toBeTrue();
});

test('the API auth check ignores the default sanctum middleware while the API is off', function () {
    config()->set('tardis.api.enabled', false);
    config()->set('tardis.api.middleware', ['api', 'auth:sanctum', 'throttle:60,1']);

    expect(reportCheck(DoctorReport::run(), 'API auth')->isOk())->toBeTrue();
});

test('the API auth check fails for an unconfigured guard when the API is on', function () {
    config()->set('tardis.api.enabled', true);
    config()->set('tardis.api.middleware', ['api', 'auth:sanctum', 'throttle:60,1']);

    $check = reportCheck(DoctorReport::run(), 'API auth');

    expect($check->isFailure())->toBeTrue()
        ->and($check->message)->toContain('sanctum')
        ->and($check->hint)->toContain('Sanctum')
        ->and($check->hint)->toContain('tardis.api.middleware');
});

test('the API auth check passes for configured guards and reports every unknown one', function () {
    config()->set('tardis.api.enabled', true);
    config()->set('auth.guards.api', ['driver' => 'token', 'provider' => 'users']);
    config()->set('tardis.api.middleware', ['auth:api', 'auth:web']);

    expect(reportCheck(DoctorReport::run(), 'API auth')->isOk())->toBeTrue();

    config()->set('tardis.api.middleware', ['auth:api,missing-guard']);

    $check = reportCheck(DoctorReport::run(), 'API auth');

    expect($check->isFailure())->toBeTrue()
        ->and($check->message)->toContain('missing-guard');
});

test('a report does not run the same table check query twice', function () {
    $this->artisan('migrate', ['--force' => true])->assertSuccessful();

    app(SchemaState::class)->forget();

    DB::flushQueryLog();
    DB::enableQueryLog();

    DoctorReport::run();

    expect(tableListQueries(DB::getQueryLog()))->toHaveCount(1);
});
