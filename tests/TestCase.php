<?php

declare(strict_types=1);

namespace Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Illuminate\Cache\CacheServiceProvider;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Schema;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;
use Tardis\Assets\AssetManager;
use Tardis\State\StateStore;
use Tardis\TardisServiceProvider;

abstract class TestCase extends OrchestraTestCase
{
    protected string $tardisStorage = '';

    private static ?string $workerSkeleton = null;

    /**
     * With --parallel every worker boots from its own copy of the Testbench
     * skeleton. Tests write into it (a cached route file, app/Models, published
     * views and language files), and in a shared one another worker booting at
     * that moment would load them: a cached route file leaves it without routes.
     */
    public static function applicationBasePath()
    {
        $token = getenv('TEST_TOKEN');

        if (! is_string($token) || $token === '') {
            return parent::applicationBasePath();
        }

        return self::$workerSkeleton ??= self::copySkeleton(parent::applicationBasePath());
    }

    private static function copySkeleton(string $source): string
    {
        $files = new Filesystem;
        $target = sys_get_temp_dir().'/tardis-testbench-skeleton-'.uniqid(getmypid().'-');

        // Each test has its own storage path, and vendor may be a link to the
        // whole vendor directory: neither is needed in the copy.
        $files->ensureDirectoryExists($target.'/storage/framework/views');

        foreach ($files->directories($source) as $directory) {
            if (! in_array(basename($directory), ['storage', 'vendor'], true)) {
                $files->copyDirectory($directory, $target.'/'.basename($directory));
            }
        }

        foreach ($files->files($source, true) as $file) {
            $files->copy($file->getPathname(), $target.'/'.$file->getFilename());
        }

        register_shutdown_function(static fn () => (new Filesystem)->deleteDirectory($target));

        return $target;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // An in-memory SQLite database is new for every test; MySQL and
        // PostgreSQL keep their tables, so start each test from an empty one.
        if ((getenv('TARDIS_TEST_DB') ?: 'sqlite') !== 'sqlite') {
            Schema::connection('testing')->dropAllTables();
        }

        // TARDIS_TEST_STATE=database runs the whole suite on the database state
        // driver (CI does both); its table exists before anything is stored.
        if (getenv('TARDIS_TEST_STATE') === 'database') {
            (require __DIR__.'/../database/migrations/2026_11_25_000001_create_tardis_state_table.php')->up();

            // MySQL and PostgreSQL keep tables between tests: whatever the
            // app read while booting came from the previous test's rows.
            $this->app->forgetInstance(StateStore::class);
        }
    }

    protected function tearDown(): void
    {
        // Every test boots a new application with a new connection; on MySQL
        // and PostgreSQL they would pile up to the server's connection limit.
        if ((getenv('TARDIS_TEST_DB') ?: 'sqlite') !== 'sqlite' && isset($this->app)) {
            $this->app['db']->disconnect('testing');
        }

        parent::tearDown();

        if ($this->tardisStorage !== '') {
            (new Filesystem)->deleteDirectory($this->tardisStorage);
        }
    }

    protected function getPackageProviders($app): array
    {
        return [
            CacheServiceProvider::class,
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            LivewireServiceProvider::class,
            TardisServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        // Never let tests write plugin/settings/BREAD state into the shared skeleton.
        $this->tardisStorage = sys_get_temp_dir().'/tardis-testbench-storage-'.uniqid(getmypid().'-');
        $app->useStoragePath($this->tardisStorage);

        // The hot file switches every page to the Vite dev server: the tests that
        // write one must not reach other workers, nor a running `npm run dev`.
        (new Filesystem)->ensureDirectoryExists($this->tardisStorage);
        AssetManager::useHotPath($this->tardisStorage.'/vite-hot');

        // With --parallel the workers share the skeleton's compiled views, and a
        // test that runs view:clear would delete them under another worker.
        if (is_string($token = getenv('TEST_TOKEN')) && $token !== '') {
            $compiled = sys_get_temp_dir().'/tardis-testbench-views-'.md5(__DIR__).'-'.$token;
            (new Filesystem)->ensureDirectoryExists($compiled);
            $app['config']->set('view.compiled', $compiled);
        }

        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', self::testing_connection());

        // Most tests exercise pages as an anonymous caller; authorization has its
        // own tests (AdminAccessTest, BreadAuthorizationTest) that switch it on.
        $app['config']->set('tardis.authorization.enabled', false);

        $app['config']->set('tardis.state.driver', getenv('TARDIS_TEST_STATE') ?: 'file');

        // Migrations written by the Database screen go to the per-test storage,
        // never into the shared Testbench skeleton.
        $app['config']->set('tardis.database.migrations.path', $this->tardisStorage.'/migrations');

        $app['config']->set('cache.default', 'array');
        $app['config']->set('cache.stores.array', [
            'driver' => 'array',
        ]);
    }

    /**
     * SQLite in memory by default. CI also runs the suite on MySQL and
     * PostgreSQL: TARDIS_TEST_DB=mysql|pgsql with the usual DB_* variables.
     *
     * @return array<string, mixed>
     */
    private static function testing_connection(): array
    {
        $driver = (string) (getenv('TARDIS_TEST_DB') ?: 'sqlite');

        if ($driver === 'sqlite') {
            return ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''];
        }

        return [
            'driver' => $driver,
            'host' => getenv('DB_HOST') ?: '127.0.0.1',
            'port' => getenv('DB_PORT') ?: ($driver === 'pgsql' ? '5432' : '3306'),
            'database' => getenv('DB_DATABASE') ?: 'tardis_test',
            'username' => getenv('DB_USERNAME') ?: 'root',
            'password' => getenv('DB_PASSWORD') ?: '',
            'charset' => $driver === 'pgsql' ? 'utf8' : 'utf8mb4',
            'collation' => $driver === 'pgsql' ? null : 'utf8mb4_unicode_ci',
            'prefix' => '',
            'search_path' => 'public',
        ];
    }
}
