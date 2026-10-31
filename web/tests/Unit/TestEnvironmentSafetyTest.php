<?php

namespace Tests\Unit;

use Illuminate\Config\Repository;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\TestEnvironmentSafety;

class TestEnvironmentSafetyTest extends TestCase
{
    #[DataProvider('unsafeConfigurations')]
    public function test_unsafe_database_configuration_is_rejected_without_resolving_a_database(array $overrides): void
    {
        $app = $this->application($overrides);
        $app->bind('db', static fn () => throw new RuntimeException('Database resolution must not occur.'));

        try {
            TestEnvironmentSafety::isolate($app);
            $this->fail('Unsafe database configuration was accepted.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Test database safety check failed', $exception->getMessage());
            $this->assertFalse($app->resolved('db'));
        }
    }

    public static function unsafeConfigurations(): array
    {
        return [
            'shared PostgreSQL default' => [['database.default' => 'pgsql']],
            'PostgreSQL disguised as sqlite' => [['database.connections.sqlite.driver' => 'pgsql']],
            'persistent sqlite file' => [['database.connections.sqlite.database' => 'database.sqlite']],
            'named memory URI' => [['database.connections.sqlite.database' => 'file:shared?mode=memory&cache=shared']],
            'connection URL override' => [['database.connections.sqlite.url' => 'pgsql://unapproved.invalid/example']],
            'read connection override' => [['database.connections.sqlite.read' => ['database' => 'unapproved']]],
            'write connection override' => [['database.connections.sqlite.write' => ['database' => 'unapproved']]],
            'missing connection' => [['database.connections.sqlite' => null]],
            'non-test environment' => [['app.env' => 'local']],
        ];
    }

    public function test_cached_configuration_is_rejected(): void
    {
        $app = $this->application();
        $app->instance('config_loaded_from_cache', true);

        $this->expectException(RuntimeException::class);
        TestEnvironmentSafety::isolate($app);
    }

    public function test_an_already_resolved_unapproved_connection_is_rejected_without_querying_it(): void
    {
        $app = $this->application();
        $database = $this->createMock(DatabaseManager::class);
        $database->expects($this->once())->method('getConnections')->willReturn(['pgsql' => new \stdClass]);
        $database->expects($this->never())->method('connection');
        $app->instance('db', $database);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('an unapproved connection is already resolved');
        TestEnvironmentSafety::isolate($app);
    }

    public function test_safe_configuration_removes_external_connections_and_mail_transports_without_connecting(): void
    {
        $app = $this->application([
            'database.connections.pgsql' => ['driver' => 'pgsql', 'database' => 'unapproved'],
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => ['transport' => 'smtp'],
            'cache.default' => 'database',
            'session.driver' => 'database',
            'queue.default' => 'database',
        ]);
        $app->bind('db', static fn () => throw new RuntimeException('Database resolution must not occur.'));

        TestEnvironmentSafety::isolate($app);

        $this->assertFalse($app->resolved('db'));
        $this->assertSame(['sqlite'], array_keys($app['config']->get('database.connections')));
        $this->assertSame(':memory:', $app['config']->get('database.connections.sqlite.database'));
        $this->assertSame('array', $app['config']->get('mail.default'));
        $this->assertSame(['array' => ['transport' => 'array']], $app['config']->get('mail.mailers'));
        $this->assertSame('array', $app['config']->get('cache.default'));
        $this->assertSame('array', $app['config']->get('session.driver'));
        $this->assertSame('sync', $app['config']->get('queue.default'));
    }

    public function test_guard_stops_refresh_database_before_its_setup_method_runs(): void
    {
        $probe = new DatabaseRefreshSafetyProbe('test_probe');

        try {
            $probe->setUpTraitsFor($this->application(['database.default' => 'pgsql']));
            $this->fail('Unsafe trait setup was accepted.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Test database safety check failed', $exception->getMessage());
            $this->assertFalse($probe->refreshAttempted);
        }
    }

    private function application(array $overrides = []): Application
    {
        $app = new Application(dirname(__DIR__, 2));
        $config = new Repository([
            'app' => ['env' => 'testing'],
            'database' => [
                'default' => 'sqlite',
                'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'url' => null]],
            ],
        ]);
        $config->set($overrides);
        $app->instance('config', $config);
        $app->instance('env', $config->get('app.env'));

        return $app;
    }
}

class DatabaseRefreshSafetyProbe extends \Tests\TestCase
{
    use RefreshDatabase;

    public bool $refreshAttempted = false;

    public function setUpTraitsFor(Application $app): void
    {
        $this->app = $app;
        $this->setUpTraits();
    }

    public function refreshDatabase(): void
    {
        $this->refreshAttempted = true;
    }

    public function test_probe(): void {}
}
