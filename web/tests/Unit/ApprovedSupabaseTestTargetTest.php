<?php

namespace Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\ApprovedSupabaseTestTarget;
use Tests\Support\IsolatedPostgresTarget;

// Every value is synthetic. These tests never call PDO, DNS, HTTP or process credentials.
class ApprovedSupabaseTestTargetTest extends TestCase
{
    public function test_explicit_connection_does_not_inherit_any_libpq_defaults(): void
    {
        ApprovedSupabaseTestTarget::assertNoLibpqDefaults([]);
        $this->addToAssertionCount(1);
    }

    #[DataProvider('ambientDefaults')]
    public function test_ambient_service_host_credential_and_tls_overrides_are_rejected_without_reading_values(string $name): void
    {
        $this->expectException(RuntimeException::class);
        ApprovedSupabaseTestTarget::assertNoLibpqDefaults([$name]);
    }

    public static function ambientDefaults(): array
    {
        return array_map(fn ($name) => [$name], ApprovedSupabaseTestTarget::LIBPQ_OVERRIDES);
    }

    public function test_explicit_direct_project_approval_is_validated_without_connecting(): void
    {
        $validated = $this->validate();
        $this->assertSame('carepulse_test_notifications', $validated['role']);
        $this->assertSame('verify-full', $validated['sslmode']);
        $this->assertSame('postgres', $validated['database']);
    }

    public function test_checked_in_template_cannot_authorize_a_connection_or_fixture_write(): void
    {
        $template = json_decode(file_get_contents(dirname(__DIR__).'/Postgres/supabase-approval.example.json'), true, 32, JSON_THROW_ON_ERROR);
        $this->expectException(RuntimeException::class);
        ApprovedSupabaseTestTarget::validate($this->target(), $template, $this->now(), true);
    }

    public function test_approved_session_pooler_binds_the_custom_username_to_the_test_project(): void
    {
        $approval = array_replace($this->approval(), ['connection_mode' => 'session', 'host' => 'aws-0-example-region.pooler.supabase.com']);
        $target = array_replace($this->target(), ['host' => $approval['host'], 'username' => 'carepulse_test_notifications.'.str_repeat('a', 20)]);
        $this->assertSame('session', ApprovedSupabaseTestTarget::validate($target, $approval, $this->now(), true)['connection_mode']);
    }

    #[DataProvider('unsafeApprovals')]
    public function test_missing_mismatched_or_unsafe_approvals_fail_before_any_connection(array $approvalChanges, array $targetChanges): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no application connection fallback');
        ApprovedSupabaseTestTarget::validate(array_replace($this->target(), $targetChanges),
            array_replace($this->approval(), $approvalChanges), $this->now(), true);
    }

    public static function unsafeApprovals(): array
    {
        return [
            'template not approved' => [['status' => 'not-approved'], []],
            'connection not authorized' => [['allow_database_connection' => false], []],
            'fixture writes not authorized' => [['allow_fixture_writes' => false], []],
            'separation not confirmed' => [['confirmed_separate_project' => false], []],
            'synthetic-only not confirmed' => [['confirmed_synthetic_only' => false], []],
            'restricted role not confirmed' => [['confirmed_restricted_role' => false], []],
            'partner confirmation missing' => [['approved_by' => ['Yap Ern Tong']], []],
            'protected project unknown' => [['protected_project_refs' => []], []],
            'test project is protected' => [['protected_project_refs' => [str_repeat('a', 20)]], []],
            'malformed protected reference' => [['protected_project_refs' => ['test']], []],
            'project reference mismatch' => [[], ['project_ref' => str_repeat('b', 20)]],
            'approval ID mismatch' => [[], ['approval_id' => 'different']],
            'dashboard identity mismatch' => [['dashboard_url' => 'https://supabase.com/dashboard/project/'.str_repeat('b', 20)], []],
            'organization unconfirmed' => [['organization_id' => ''], []],
            'expired approval' => [['expires_at' => '2026-11-01T10:00:00Z'], []],
            'future approval' => [['approved_at' => '2026-11-01T10:01:00Z'], []],
            'approval too broad in time' => [['expires_at' => '2026-11-03T11:00:00Z'], []],
            'invalid date' => [['approved_at' => '2026-02-30T09:00:00Z'], []],
            'certificate not pinned' => [['tls_root_certificate_sha256' => null], []],
            'fixture identity missing' => [['fixture_token' => null], []],
            'application role supplied' => [['role' => 'postgres'], ['username' => 'postgres']],
            'wrong database' => [[], ['database' => 'carepulse']],
            'public schema' => [[], ['schema' => 'public']],
            'transaction pooler port' => [['port' => 6543], ['port' => 6543]],
            'transaction pooler mode' => [['connection_mode' => 'transaction'], []],
            'wrong endpoint' => [[], ['host' => 'db.'.str_repeat('b', 20).'.supabase.co']],
            'protected endpoint disguised in approval' => [['host' => 'db.'.str_repeat('b', 20).'.supabase.co'], ['host' => 'db.'.str_repeat('b', 20).'.supabase.co']],
            'endpoint suffix spoof' => [['host' => 'db.'.str_repeat('a', 20).'.supabase.co.invalid'], ['host' => 'db.'.str_repeat('a', 20).'.supabase.co.invalid']],
            'project API hostname is not postgres' => [['host' => str_repeat('a', 20).'.supabase.co'], ['host' => str_repeat('a', 20).'.supabase.co']],
            'IP-only target' => [['host' => '127.0.0.1'], ['host' => '127.0.0.1']],
            'pooled role routed to protected project' => [['connection_mode' => 'session', 'host' => 'aws-0-example.pooler.supabase.com'],
                ['host' => 'aws-0-example.pooler.supabase.com', 'username' => 'carepulse_test_notifications.'.str_repeat('b', 20)]],
            'unapproved pooled host' => [['connection_mode' => 'session', 'host' => 'pooler.invalid'],
                ['host' => 'pooler.invalid', 'username' => 'carepulse_test_notifications.'.str_repeat('a', 20)]],
            'no TLS' => [[], ['sslmode' => 'disable']],
            'TLS without identity verification' => [[], ['sslmode' => 'require']],
            'password absent' => [[], ['password' => '']],
            'raw connection URI forbidden' => [[], ['url' => 'postgresql://unapproved.invalid/postgres']],
            'connection options forbidden' => [[], ['options' => 'sslmode=disable']],
            'credentials must not be stored in approval JSON' => [['password' => 'synthetic-test-value'], []],
            'unknown approval options rejected' => [['url' => 'postgresql://unapproved.invalid/postgres'], []],
            'implicit mode forbidden' => [[], ['mode' => '']],
        ];
    }

    public function test_local_target_guard_is_not_relaxed_for_a_cloud_database_named_postgres(): void
    {
        $this->expectException(RuntimeException::class);
        IsolatedPostgresTarget::validate($this->target());
    }

    public function test_server_fixture_and_privilege_identity_require_explicit_safe_facts(): void
    {
        ApprovedSupabaseTestTarget::assertServer($this->validate(), $this->facts());
        $this->addToAssertionCount(1);
    }

    #[DataProvider('unsafeServerFacts')]
    public function test_wrong_identity_privilege_or_fixture_facts_block_all_fixture_mutation(array $changes): void
    {
        $this->expectException(RuntimeException::class);
        ApprovedSupabaseTestTarget::assertServer($this->validate(), array_replace($this->facts(), $changes));
    }

    public static function unsafeServerFacts(): array
    {
        $cases = [];
        foreach (['superuser', 'create_db', 'create_role', 'replication', 'bypass_rls', 'memberships', 'database_create',
            'schema_create', 'owns_schema', 'owns_tables', 'outside_privileges', 'foreign_schema_references', 'marker_write', 'fixture_delete'] as $flag) {
            $cases[$flag] = [[$flag => 1]];
        }

        return $cases + [
            'unknown privileges' => [['superuser' => null]],
            'wrong database' => [['database' => 'carepulse']],
            'wrong current role' => [['current_user' => 'postgres']],
            'wrong session role' => [['session_user' => 'postgres']],
            'server TLS absent' => [['server_tls' => 0]],
            'repeatable read rejected' => [['transaction_isolation' => 'repeatable read']],
            'unknown isolation rejected' => [['transaction_isolation' => null]],
            'non UTC session rejected' => [['timezone' => 'Asia/Kuala_Lumpur']],
            'marker belongs to protected project' => [['project_ref' => str_repeat('b', 20)]],
            'fixture token mismatch' => [['fixture_token' => str_repeat('e', 64)]],
            'wrong purpose' => [['purpose' => 'application']],
            'invalid fixture user' => [['user_id' => 0]],
            'wrong fixture owner' => [['fixture_user_id' => 2]],
            'non-synthetic address' => [['fixture_email' => 'person@example.com']],
        ];
    }

    #[DataProvider('unsafeFiles')]
    public function test_unsafe_input_paths_are_rejected_without_opening_them(string $path, string $kind): void
    {
        $this->expectException(RuntimeException::class);
        ApprovedSupabaseTestTarget::assertSafeInputFile($path, $kind);
    }

    public static function unsafeFiles(): array
    {
        return [
            ['C:/private/.env', 'approval'], ['C:/private/.env.testing', 'certificate'], ['C:/private/.env.json', 'approval'],
            ['approval.json', 'approval'], ['//server/share/approval.json', 'approval'],
            ['C:/cert;sslmode=disable.crt', 'certificate'], ["C:/cert\nroot.crt", 'certificate'],
            ['C:/private/key.key', 'certificate'], ['https://example.test/approval.json', 'approval'],
        ];
    }

    public function test_explicit_non_environment_json_and_certificate_paths_are_accepted_without_reading(): void
    {
        ApprovedSupabaseTestTarget::assertSafeInputFile('C:/CarePulseTests/approval.json', 'approval');
        ApprovedSupabaseTestTarget::assertSafeInputFile('C:/CarePulse Tests/root.crt', 'certificate');
        $this->addToAssertionCount(2);
    }

    private function validate(): array
    {
        return ApprovedSupabaseTestTarget::validate($this->target(), $this->approval(), $this->now(), true);
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-11-01T10:00:00Z');
    }

    private function target(): array
    {
        return ['mode' => 'supabase', 'ack' => 'approved-separate-supabase-test-project',
            'approval_id' => '00000000-0000-4000-8000-000000000001', 'project_ref' => str_repeat('a', 20),
            'host' => 'db.'.str_repeat('a', 20).'.supabase.co', 'port' => 5432, 'database' => 'postgres',
            'schema' => 'carepulse_notification_tests', 'username' => 'carepulse_test_notifications',
            'password' => 'synthetic-test-value', 'sslmode' => 'verify-full'];
    }

    private function approval(): array
    {
        return ['version' => 1, 'status' => 'approved', 'approval_id' => '00000000-0000-4000-8000-000000000001',
            'approved_by' => ['Yap Ern Tong', 'Lee Wei Quan'], 'approved_at' => '2026-11-01T09:00:00Z', 'expires_at' => '2026-11-01T11:00:00Z',
            'test_project_ref' => str_repeat('a', 20), 'protected_project_refs' => [str_repeat('b', 20)],
            'dashboard_url' => 'https://supabase.com/dashboard/project/'.str_repeat('a', 20), 'organization_id' => 'synthetic-organization',
            'connection_mode' => 'direct', 'host' => 'db.'.str_repeat('a', 20).'.supabase.co', 'port' => 5432,
            'database' => 'postgres', 'schema' => 'carepulse_notification_tests', 'role' => 'carepulse_test_notifications',
            'tls_root_certificate_sha256' => str_repeat('c', 64), 'fixture_token' => str_repeat('d', 64),
            'confirmed_separate_project' => true, 'confirmed_synthetic_only' => true, 'confirmed_restricted_role' => true,
            'allow_database_connection' => true, 'allow_fixture_writes' => true];
    }

    private function facts(): array
    {
        $facts = ['database' => 'postgres', 'current_user' => 'carepulse_test_notifications', 'session_user' => 'carepulse_test_notifications',
            'server_tls' => 1, 'purpose' => 'carepulse-notifications-disposable', 'project_ref' => str_repeat('a', 20),
            'transaction_isolation' => 'read committed', 'timezone' => 'UTC',
            'fixture_token' => str_repeat('d', 64), 'user_id' => '1', 'fixture_user_id' => 1, 'fixture_email' => 'fixture@example.test'];
        foreach (['superuser', 'create_db', 'create_role', 'replication', 'bypass_rls', 'memberships', 'database_create',
            'schema_create', 'owns_schema', 'owns_tables', 'outside_privileges', 'foreign_schema_references', 'marker_write', 'fixture_delete'] as $flag) {
            $facts[$flag] = '0';
        }

        return $facts;
    }
}
