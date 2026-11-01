<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\ProcessOnlyTestEnvironment;
use Tests\Support\TestEnvironmentSafety;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = require dirname(__DIR__).'/bootstrap/app.php';
        if (defined('CAREPULSE_PROCESS_ONLY_TESTS') && CAREPULSE_PROCESS_ONLY_TESTS === true) {
            // Test harness only: prevent any environment-file loading before the existing guards.
            $app->instance(LoadEnvironmentVariables::class, new ProcessOnlyTestEnvironment);
        }
        $this->traitsUsedByTest = class_uses_recursive(static::class);

        // Run after configuration loads, before providers or database test setup.
        $app->afterBootstrapping(LoadConfiguration::class, function ($app): void {
            TestEnvironmentSafety::isolate($app);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUpTraits()
    {
        // Recheck immediately before RefreshDatabase/DatabaseMigrations can run.
        TestEnvironmentSafety::isolate($this->app);
        Mail::fake();
        Notification::fake();

        return parent::setUpTraits();
    }
}
