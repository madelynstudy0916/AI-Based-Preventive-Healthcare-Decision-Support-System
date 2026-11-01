<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\IsolatedPostgresTarget;

class IsolatedPostgresTargetTest extends TestCase
{
    #[DataProvider('unsafeTargets')]
    public function test_unapproved_postgres_targets_are_rejected_without_connecting(array $overrides): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('rejected before connection');
        IsolatedPostgresTarget::validate(array_replace($this->target(), $overrides));
    }

    public static function unsafeTargets(): array
    {
        return [
            [['ack' => null]], [['host' => 'unapproved.supabase.co']], [['host' => 'localhost']],
            [['database' => 'postgres']], [['database' => 'carepulse']], [['schema' => 'public']],
            [['username' => 'postgres']], [['port' => '5432;host=remote']], [['password' => '']],
            [['url' => 'pgsql://unapproved.invalid/example']], [['options' => ['search_path' => 'public']]],
        ];
    }

    public function test_only_the_explicit_local_disposable_target_is_accepted_without_connecting(): void
    {
        $this->assertSame($this->target(), IsolatedPostgresTarget::validate($this->target()));
    }

    private function target(): array
    {
        return ['ack' => 'local-disposable-only', 'host' => '127.0.0.1', 'port' => 5432,
            'database' => 'carepulse_notifications_test', 'schema' => 'carepulse_notification_tests',
            'username' => 'carepulse_test_notifications', 'password' => 'synthetic-test-value'];
    }
}
