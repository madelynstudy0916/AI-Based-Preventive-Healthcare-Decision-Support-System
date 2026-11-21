<?php

namespace Tests\Support;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Support\Env;
use RuntimeException;

final class ProcessOnlyTestEnvironment extends LoadEnvironmentVariables
{
    public function bootstrap(Application $app): void
    {
        self::assertTestProcess(Env::get('APP_ENV'), $app->configurationIsCached());

        // Deliberately never call Dotenv, environmentPath(), or environmentFile().
        // The existing pre-provider database guard still validates and isolates configuration.
        $app->afterBootstrapping(LoadConfiguration::class, static function ($app): void {
            // A public synthetic key for isolated HTTP/session tests, never an application secret.
            $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('n', 32)));
        });
    }

    public static function assertTestProcess(mixed $environment, bool $cached): void
    {
        if ($environment !== 'testing' || $cached) {
            throw new RuntimeException('Process-only notification tests require uncached testing configuration; no environment file was loaded.');
        }
    }
}
