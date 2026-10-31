<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\TestEnvironmentSafety;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = require dirname(__DIR__).'/bootstrap/app.php';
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
