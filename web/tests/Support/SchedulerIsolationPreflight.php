<?php

use Illuminate\Cache\ArrayStore;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Queue\SyncQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$basePath = dirname(__DIR__, 2);
$app = require $basePath.'/bootstrap/app.php';
$app->instance(LoadEnvironmentVariables::class, new class extends LoadEnvironmentVariables
{
    public function bootstrap(Application $app): void
    {
        if (! $app->configurationIsCached() || ! is_file($app->getCachedConfigPath())) {
            throw new \RuntimeException('Isolated scheduler config cache is missing; no environment file was loaded.');
        }
    }
});
$app->make(Kernel::class)->bootstrap();

$expectedDatabase = getenv('CAREPULSE_SCHEDULER_TEST_DB');
$expectedDelivery = getenv('CAREPULSE_SCHEDULER_EXPECT_DELIVERY');
$expectedEmail = getenv('CAREPULSE_SCHEDULER_EXPECT_EMAIL');
$testNow = getenv('CAREPULSE_SCHEDULER_TEST_NOW');

if (! is_string($expectedDatabase) || ! is_file($expectedDatabase)
    || ! in_array($expectedDelivery, ['0', '1'], true)
    || ! in_array($expectedEmail, ['0', '1'], true)
    || ! is_string($testNow) || $testNow === '') {
    throw new \RuntimeException('Isolated scheduler preflight parameters are missing.');
}

// Reject unsafe configuration before resolving any connection or transport.
$configPath = realpath($app->getCachedConfigPath());
$expectedConfigPath = realpath($basePath.'/'.getenv('APP_CONFIG_CACHE'));
$configuredCache = (string) getenv('APP_CONFIG_CACHE');
$connectionConfig = config('database.connections.sqlite');
$expectedPath = realpath($expectedDatabase);
$checks = [
    'testing_environment' => $app->environment('testing'),
    'cached_config_loaded' => $app->configurationIsCached() && $app['config_loaded_from_cache'] === true,
    'config_cache_path_resolves' => $configPath !== false && $expectedConfigPath !== false,
    'config_cache_path_matches' => $configPath === $expectedConfigPath,
    'config_cache_is_in_test_cache_directory' => $configPath !== false
        && dirname($configPath) === realpath($basePath.'/bootstrap/cache'),
    'normal_config_cache_not_selected' => $configPath !== realpath($basePath.'/bootstrap/cache/config.php'),
    'sqlite_only' => config('database.default') === 'sqlite'
        && array_keys(config('database.connections')) === ['sqlite']
        && is_array($connectionConfig)
        && ($connectionConfig['driver'] ?? null) === 'sqlite'
        && realpath((string) ($connectionConfig['database'] ?? '')) === $expectedPath
        && empty($connectionConfig['url']) && empty($connectionConfig['read']) && empty($connectionConfig['write']),
    'array_mail_config' => config('mail.default') === 'array'
        && array_keys(config('mail.mailers')) === ['array']
        && (config('mail.mailers.array.transport') ?? null) === 'array',
    'array_cache' => config('cache.default') === 'array',
    'sync_queue' => config('queue.default') === 'sync',
    'routine_flags_match' => (bool) config('notifications.routine_delivery_enabled') === ($expectedDelivery === '1')
        && (bool) config('notifications.routine_email_enabled') === ($expectedEmail === '1'),
];
$failedChecks = array_keys(array_filter($checks, static fn (bool $passed): bool => ! $passed));
if ($failedChecks !== []) {
    throw new \RuntimeException('Isolated scheduler preflight rejected checks: '.implode(', ', $failedChecks).'; no scheduled command was run.');
}

$connection = DB::connection();
$pdo = $connection->getPdo();
$databaseFile = $pdo->query('PRAGMA database_list')->fetch(PDO::FETCH_ASSOC)['file'] ?? null;
$transport = Mail::mailer()->getSymfonyTransport();
$cacheStore = Cache::store()->getStore();
$queue = Queue::connection();

if ($connection->getDriverName() !== 'sqlite'
    || $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite'
    || ! is_string($databaseFile)
    || realpath($databaseFile) !== $expectedPath
    || ! $transport instanceof ArrayTransport
    || ! $cacheStore instanceof ArrayStore
    || ! $queue instanceof SyncQueue) {
    throw new \RuntimeException('Isolated scheduler preflight failed runtime verification; no scheduled command was run.');
}

try {
    $parsedTestNow = new DateTimeImmutable($testNow);
} catch (Throwable) {
    throw new \RuntimeException('Isolated scheduler preflight rejected the test clock; no scheduled command was run.');
}
if ($parsedTestNow->format(DateTimeImmutable::ATOM) === '') {
    throw new RuntimeException('Isolated scheduler preflight rejected the test clock; no scheduled command was run.');
}

echo "SCHEDULER_ISOLATION_PREFLIGHT_OK\n";
