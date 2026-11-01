<?php

namespace Tests\Support;

use DateTimeImmutable;
use RuntimeException;
use SensitiveParameter;

// Pure validation only: no network, database, Dotenv, or application configuration access.
final class ApprovedSupabaseTestTarget
{
    public const LIBPQ_OVERRIDES = ['PGSERVICE', 'PGSERVICEFILE', 'PGSYSCONFDIR', 'PGHOST', 'PGHOSTADDR', 'PGPORT',
        'PGDATABASE', 'PGUSER', 'PGPASSWORD', 'PGPASSFILE', 'PGOPTIONS', 'PGSSLMODE', 'PGREQUIRESSL', 'PGSSLROOTCERT',
        'PGSSLCRL', 'PGSSLCRLDIR', 'PGSSLCERT', 'PGSSLKEY', 'PGSSLNEGOTIATION', 'PGCHANNELBINDING', 'PGGSSENCMODE',
        'PGKRBSRVNAME', 'PGREALM', 'PGTARGETSESSIONATTRS', 'PGLOADBALANCEHOSTS'];

    public static function assertNoLibpqDefaults(array $presentNames): void
    {
        self::require($presentNames === []);
    }

    public static function validate(#[SensitiveParameter] array $target, array $approval, DateTimeImmutable $now, bool $writes): array
    {
        $allowed = ['version', 'status', 'approval_id', 'approved_by', 'approved_at', 'expires_at', 'test_project_ref',
            'protected_project_refs', 'dashboard_url', 'organization_id', 'connection_mode', 'host', 'port', 'database',
            'schema', 'role', 'tls_root_certificate_sha256', 'fixture_token', 'confirmed_separate_project',
            'confirmed_synthetic_only', 'confirmed_restricted_role', 'allow_database_connection', 'allow_fixture_writes'];
        self::require(array_diff(array_keys($approval), $allowed) === []);
        $ref = $approval['test_project_ref'] ?? null;
        $protected = $approval['protected_project_refs'] ?? null;
        $role = $approval['role'] ?? null;
        $mode = $approval['connection_mode'] ?? null;
        self::require(
            ($approval['version'] ?? null) === 1 && ($approval['status'] ?? null) === 'approved'
            && ($target['mode'] ?? null) === 'supabase'
            && ($target['ack'] ?? null) === 'approved-separate-supabase-test-project'
            && ($approval['allow_database_connection'] ?? null) === true
            && (! $writes || ($approval['allow_fixture_writes'] ?? null) === true)
            && ($approval['confirmed_separate_project'] ?? null) === true
            && ($approval['confirmed_synthetic_only'] ?? null) === true
            && ($approval['confirmed_restricted_role'] ?? null) === true,
        );
        self::require(is_array($approval['approved_by'] ?? null)
            && in_array('Yap Ern Tong', $approval['approved_by'], true)
            && in_array('Lee Wei Quan', $approval['approved_by'], true));
        self::require(self::projectRef($ref) && is_array($protected) && $protected !== []);
        foreach ($protected as $productionRef) {
            self::require(self::projectRef($productionRef) && $ref !== $productionRef);
        }
        self::require(is_string($approval['approval_id'] ?? null)
            && preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/', $approval['approval_id']) === 1
            && ($target['approval_id'] ?? null) === $approval['approval_id']
            && ($target['project_ref'] ?? null) === $ref
            && ($approval['dashboard_url'] ?? null) === 'https://supabase.com/dashboard/project/'.$ref
            && is_string($approval['organization_id'] ?? null) && trim($approval['organization_id']) !== '');
        $approvedAt = self::utcTime($approval['approved_at'] ?? null);
        $expiresAt = self::utcTime($approval['expires_at'] ?? null);
        self::require($approvedAt <= $now && $expiresAt > $now && $expiresAt > $approvedAt
            && $expiresAt->getTimestamp() - $approvedAt->getTimestamp() <= 86400);
        self::require(is_string($role) && preg_match('/\Acarepulse_test_[a-z0-9_]{1,40}\z/', $role) === 1);
        self::require(($approval['database'] ?? null) === 'postgres'
            && ($approval['schema'] ?? null) === 'carepulse_notification_tests'
            && ($target['database'] ?? null) === $approval['database']
            && ($target['schema'] ?? null) === $approval['schema']
            && (string) ($target['port'] ?? '') === '5432' && ($approval['port'] ?? null) === 5432
            && ($target['host'] ?? null) === ($approval['host'] ?? null));
        $host = $approval['host'] ?? null;
        if ($mode === 'direct') {
            self::require($host === 'db.'.$ref.'.supabase.co' && ($target['username'] ?? null) === $role);
        } elseif ($mode === 'session') {
            self::require(is_string($host) && preg_match('/\Aaws-[0-9]+-[a-z0-9-]+\.pooler\.supabase\.com\z/', $host) === 1
                && ($target['username'] ?? null) === $role.'.'.$ref);
        } else {
            self::require(false); // No transaction pooler, URL, arbitrary host, or automatic fallback.
        }
        self::require(is_string($target['password'] ?? null) && $target['password'] !== ''
            && ! str_contains($target['password'], "\0")
            && empty($target['url']) && empty($target['options'])
            && ($target['sslmode'] ?? null) === 'verify-full'
            && self::hash($approval['tls_root_certificate_sha256'] ?? null)
            && self::hash($approval['fixture_token'] ?? null));

        return [...$target, 'role' => $role, 'connection_mode' => $mode,
            'fixture_token' => $approval['fixture_token'], 'ca_sha256' => $approval['tls_root_certificate_sha256']];
    }

    public static function assertServer(#[SensitiveParameter] array $target, array $facts): void
    {
        self::require(($facts['database'] ?? null) === $target['database']
            && ($facts['current_user'] ?? null) === $target['role']
            && ($facts['session_user'] ?? null) === $target['role']
            && in_array($facts['server_tls'] ?? null, [true, 1, '1', 't'], true)
            && ($facts['transaction_isolation'] ?? null) === 'read committed'
            && in_array($facts['timezone'] ?? null, ['UTC', 'Etc/UTC', 'Etc/GMT', 'GMT'], true));
        foreach (['superuser', 'create_db', 'create_role', 'replication', 'bypass_rls', 'memberships',
            'database_create', 'schema_create', 'owns_schema', 'owns_tables', 'outside_privileges',
            'foreign_schema_references', 'marker_write', 'fixture_delete'] as $flag) {
            self::require(in_array($facts[$flag] ?? null, [false, 0, '0', 'f'], true));
        }
        self::require(($facts['purpose'] ?? null) === 'carepulse-notifications-disposable'
            && ($facts['project_ref'] ?? null) === $target['project_ref']
            && is_string($facts['fixture_token'] ?? null)
            && hash_equals($target['fixture_token'], $facts['fixture_token'])
            && filter_var($facts['user_id'] ?? null, FILTER_VALIDATE_INT) !== false && (int) $facts['user_id'] > 0
            && ($facts['fixture_user_id'] ?? null) === (int) $facts['user_id']
            && is_string($facts['fixture_email'] ?? null)
            && preg_match('/\A[a-z0-9._+-]+@example\.test\z/', $facts['fixture_email']) === 1);
    }

    public static function assertSafeInputFile(string $path, string $kind): void
    {
        $name = basename(str_replace('\\', '/', $path));
        self::require($path !== '' && ! preg_match('/\A\.env(?:\.|\z)/i', $name)
            && ! preg_match('/[;\x00-\x1f\x7f\x27\x22]/', $path)
            && ! str_starts_with($path, '\\\\') && ! str_starts_with($path, '//')
            && (preg_match('/\A[A-Za-z]:[\\\\\/]/', $path) === 1 || str_starts_with($path, '/'))
            && in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), $kind === 'approval' ? ['json'] : ['crt', 'pem'], true));
    }

    private static function projectRef(mixed $ref): bool
    {
        return is_string($ref) && preg_match('/\A[a-z0-9]{20}\z/', $ref) === 1;
    }

    private static function hash(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[0-9a-f]{64}\z/', $value) === 1;
    }

    private static function utcTime(mixed $value): DateTimeImmutable
    {
        self::require(is_string($value) && preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/', $value) === 1);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new \DateTimeZone('UTC'));
        self::require($date !== false && $date->format('Y-m-d\TH:i:s\Z') === $value);

        return $date;
    }

    private static function require(bool $condition): void
    {
        if (! $condition) {
            throw new RuntimeException('Supabase test target or approval rejected; no application connection fallback is permitted.');
        }
    }
}
