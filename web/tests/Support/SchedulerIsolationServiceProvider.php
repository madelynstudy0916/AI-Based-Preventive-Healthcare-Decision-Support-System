<?php

namespace Tests\Support;

use Illuminate\Cache\ArrayStore;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Queue\SyncQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class SchedulerIsolationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $arguments = implode(' ', array_map('strval', $_SERVER['argv'] ?? []));
        $label = match (true) {
            str_contains($arguments, 'health-reminders:send') => 'health-reminders:send',
            str_contains($arguments, 'notifications:generate') => 'notifications:generate',
            str_contains($arguments, 'notifications:deliver') => 'notifications:deliver',
            str_contains($arguments, 'article-feedback:deliver-replies') => 'article-feedback:deliver-replies',
            default => null,
        };

        // The independent preflight boots the same cached app but does not run a scheduled command.
        if ($label === null) {
            return;
        }

        $expectedDatabase = getenv('CAREPULSE_SCHEDULER_TEST_DB');
        $proofPath = getenv('CAREPULSE_SCHEDULER_TEST_PROOF');
        $expectedDelivery = getenv('CAREPULSE_SCHEDULER_EXPECT_DELIVERY');
        $expectedEmail = getenv('CAREPULSE_SCHEDULER_EXPECT_EMAIL');
        $testNow = getenv('CAREPULSE_SCHEDULER_TEST_NOW');

        if (! is_string($expectedDatabase) || ! is_file($expectedDatabase)
            || ! is_string($proofPath) || $proofPath === ''
            || ! in_array($expectedDelivery, ['0', '1'], true)
            || ! in_array($expectedEmail, ['0', '1'], true)
            || ! is_string($testNow) || $testNow === '') {
            throw new RuntimeException('Scheduler subprocess isolation parameters are missing.');
        }

        // Refuse unsafe configuration before resolving any database connection.
        if (! $this->app->environment('testing') || ! $this->app->configurationIsCached()
            || $this->app['config_loaded_from_cache'] !== true
            || config('database.default') !== 'sqlite'
            || array_keys(config('database.connections')) !== ['sqlite']) {
            throw new RuntimeException('Scheduler subprocess did not load isolated testing configuration.');
        }

        $connectionConfig = config('database.connections.sqlite');
        $expectedPath = realpath($expectedDatabase);
        if (! is_array($connectionConfig)
            || ($connectionConfig['driver'] ?? null) !== 'sqlite'
            || realpath((string) ($connectionConfig['database'] ?? '')) !== $expectedPath
            || ! empty($connectionConfig['url'])
            || ! empty($connectionConfig['read'])
            || ! empty($connectionConfig['write'])) {
            throw new RuntimeException('Scheduler subprocess rejected database settings before connection.');
        }

        $connection = DB::connection();
        $pdo = $connection->getPdo();
        $databaseFile = $pdo->query('PRAGMA database_list')->fetch(\PDO::FETCH_ASSOC)['file'] ?? null;
        $actualPath = is_string($databaseFile) ? realpath($databaseFile) : false;
        $transport = Mail::mailer()->getSymfonyTransport();
        $cacheStore = Cache::store()->getStore();
        $queue = Queue::connection();

        $safe = $connection->getDriverName() === 'sqlite'
            && $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite'
            && $expectedPath !== false
            && $actualPath !== false
            && strcasecmp($expectedPath, $actualPath) === 0
            && config('mail.default') === 'array'
            && $transport instanceof ArrayTransport
            && config('cache.default') === 'array'
            && $cacheStore instanceof ArrayStore
            && config('queue.default') === 'sync'
            && $queue instanceof SyncQueue
            && (bool) config('notifications.routine_delivery_enabled') === ($expectedDelivery === '1')
            && (bool) config('notifications.routine_email_enabled') === ($expectedEmail === '1');

        if (! $safe) {
            throw new RuntimeException('Scheduler subprocess isolation verification failed; scheduled command was not run.');
        }

        Carbon::setTestNow(Carbon::parse($testNow));
        if (file_put_contents($proofPath, json_encode([
            'label' => $label,
            'verified' => true,
            'test_now' => Carbon::now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR).PHP_EOL, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException('Scheduler subprocess could not record its isolation proof.');
        }
    }
}
