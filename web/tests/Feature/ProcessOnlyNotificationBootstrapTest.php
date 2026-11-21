<?php

namespace Tests\Feature;

use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\Support\DatabaseFreeNotificationTestCase;
use Tests\Support\ProcessOnlyTestEnvironment;
use Tests\Support\TestEnvironmentSafety;

class ProcessOnlyNotificationBootstrapTest extends DatabaseFreeNotificationTestCase
{
    protected function setUp(): void
    {
        if (! defined('CAREPULSE_PROCESS_ONLY_TESTS') || CAREPULSE_PROCESS_ONLY_TESTS !== true) {
            $this->markTestSkipped('Run with tests/bootstrap-notifications.php to verify process-only bootstrapping.');
        }
        parent::setUp();
    }

    public function test_opt_in_bootstrap_uses_no_environment_loader_or_application_key(): void
    {
        $this->assertInstanceOf(ProcessOnlyTestEnvironment::class, $this->app->make(LoadEnvironmentVariables::class));
        $this->assertSame('base64:'.base64_encode(str_repeat('n', 32)), config('app.key'));
        $this->assertFalse(config('notifications.routine_delivery_enabled'));
        $this->assertFalse(config('notifications.routine_email_enabled'));
        TestEnvironmentSafety::assertSafeDatabase($this->app);
        $this->assertSame(['sqlite'], array_keys(config('database.connections')));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Mail::assertNothingOutgoing();
    }

    public function test_original_guard_still_rejects_an_unapproved_connection_before_setup(): void
    {
        $this->app['config']->set('database.default', 'pgsql');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Test database safety check failed');
        TestEnvironmentSafety::isolate($this->app);
    }
}
