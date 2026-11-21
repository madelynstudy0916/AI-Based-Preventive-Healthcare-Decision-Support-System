<?php

namespace Tests\Support;

use Illuminate\Foundation\Application;
use RuntimeException;

final class TestEnvironmentSafety
{
    public static function assertSafeDatabase(Application $app): void
    {
        $connection = $app['config']->get('database.connections.sqlite');

        if (
            $app->configurationIsCached()
            || ($app->bound('config_loaded_from_cache') && $app['config_loaded_from_cache'])
            || ! $app->environment('testing')
            || $app['config']->get('database.default') !== 'sqlite'
            || ! self::isInMemorySqlite($connection)
        ) {
            throw new RuntimeException(
                'Test database safety check failed. Only uncached testing configuration with SQLite :memory: is allowed; no database setup was started.'
            );
        }

        // Inspect configuration only; never open a connection to verify safety.
        if ($app->resolved('db')) {
            foreach ($app['db']->getConnections() as $name => $resolvedConnection) {
                if ($name !== 'sqlite' || ! self::isInMemorySqlite($resolvedConnection->getConfig())) {
                    throw new RuntimeException('Test database safety check failed: an unapproved connection is already resolved.');
                }
            }
        }
    }

    public static function isolate(Application $app): void
    {
        self::assertSafeDatabase($app);

        // Discard alternate connection definitions and transport overrides in memory only.
        // Application configuration files and environment files remain untouched.
        $app['config']->set([
            'database.connections' => [
                'sqlite' => [
                    'driver' => 'sqlite',
                    'database' => ':memory:',
                    'prefix' => '',
                    'foreign_key_constraints' => true,
                ],
            ],
            'cache.default' => 'array',
            'cache.limiter' => 'array',
            'cache.stores' => ['array' => ['driver' => 'array', 'serialize' => false]],
            'session.driver' => 'array',
            'mail.default' => 'array',
            'mail.mailers' => ['array' => ['transport' => 'array']],
            'queue.default' => 'sync',
            'queue.connections' => ['sync' => ['driver' => 'sync']],
        ]);
    }

    private static function isInMemorySqlite(mixed $connection): bool
    {
        return is_array($connection)
            && ($connection['driver'] ?? null) === 'sqlite'
            && ($connection['database'] ?? null) === ':memory:'
            && empty($connection['url'])
            && empty($connection['read'])
            && empty($connection['write']);
    }
}
