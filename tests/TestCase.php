<?php

namespace AbaAbdellah\TranslationManager\Tests;

use AbaAbdellah\TranslationManager\TranslationManagerServiceProvider;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected Application $app;

    protected Kernel $artisan;

    protected string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'translation-manager-test-'.bin2hex(random_bytes(8));
        foreach (['app', 'bootstrap/cache', 'database/migrations', 'lang', 'storage/framework/views'] as $path) {
            mkdir($this->directory.'/'.$path, 0777, true);
        }
        file_put_contents($this->directory.'/composer.json', json_encode([
            'autoload' => ['psr-4' => ['App\\' => 'app/']],
        ], JSON_THROW_ON_ERROR));

        Facade::clearResolvedInstances();
        $this->app = Application::configure($this->directory)
            ->withProviders([TranslationManagerServiceProvider::class, TestPanelProvider::class])
            ->withExceptions()
            ->create();
        $this->app->useLangPath($this->directory.'/lang');
        $this->app->afterBootstrapping(LoadConfiguration::class, function (Application $app) {
            $app['config']->set([
                'app.key' => 'base64:'.base64_encode(random_bytes(32)),
                'database.default' => 'sqlite',
                'database.connections.sqlite.database' => ':memory:',
                'cache.default' => 'array',
                'queue.default' => 'sync',
                'session.driver' => 'array',
            ]);

            // Disposable CI service containers. Each test gets its own table namespace.
            $driver = getenv('TRANSLATION_MANAGER_TEST_DB');
            if (getenv('GITHUB_ACTIONS') === 'true' && in_array($driver, ['mysql', 'pgsql'], true)) {
                $app['config']->set([
                    'database.default' => $driver,
                    "database.connections.$driver" => [
                        'driver' => $driver,
                        'host' => $driver,
                        'database' => 'translations_test',
                        'username' => 'translations',
                        'password' => 'test_only',
                        'prefix' => 'tm_'.bin2hex(random_bytes(4)).'_',
                        'prefix_indexes' => true,
                        'charset' => $driver === 'mysql' ? 'utf8mb4' : 'utf8',
                        'collation' => $driver === 'mysql' ? 'utf8mb4_bin' : 'default',
                    ],
                ]);
            }
        });
        $this->artisan = $this->app->make(Kernel::class);
        $this->artisan->bootstrap();
        restore_error_handler();
        restore_exception_handler();
    }

    protected function migratePackage(): void
    {
        self::assertSame(0, $this->artisan->call('vendor:publish', ['--tag' => 'translation-manager-migrations']));
        self::assertStringNotContainsString("Can't locate path", $this->artisan->output());
        self::assertSame(0, $this->artisan->call('migrate', ['--force' => true]));
    }

    protected function tearDown(): void
    {
        $this->app->flush();
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);

        (new Filesystem)->deleteDirectory($this->directory);
        parent::tearDown();
    }
}
