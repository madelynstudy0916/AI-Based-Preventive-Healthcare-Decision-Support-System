<?php

namespace Tests\Support;

use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

final class ApprovedSupabaseTestConnection
{
    private function __construct(private readonly array $target, private readonly array $approval, private readonly string $certificate) {}

    // Reads only explicitly named test-process inputs and approved non-secret files.
    // This method validates preparation; it does not create a PDO connection.
    public static function fromProcess(): self
    {
        if (getenv('CAREPULSE_PG_TEST_MODE') !== 'supabase'
            || getenv('CAREPULSE_PG_TEST_ACK') !== 'approved-separate-supabase-test-project') {
            throw new RuntimeException('Explicit Supabase test-project connection approval is required.');
        }
        self::assertNoAmbientDefaults();
        $approvalFile = self::inputFile((string) getenv('CAREPULSE_PG_TEST_APPROVAL_FILE'), 'approval');
        $expectedHash = (string) getenv('CAREPULSE_PG_TEST_APPROVAL_SHA256');
        if (! preg_match('/\A[0-9a-f]{64}\z/', $expectedHash)
            || ! hash_equals($expectedHash, hash_file('sha256', $approvalFile))) {
            throw new RuntimeException('Reviewed Supabase test approval fingerprint is required.');
        }
        $approval = json_decode(file_get_contents($approvalFile), true, 32, JSON_THROW_ON_ERROR);
        if (! is_array($approval)) {
            throw new RuntimeException('Invalid Supabase test approval record.');
        }
        $target = [];
        foreach (['mode', 'ack', 'approval_id', 'project_ref', 'host', 'port', 'database', 'schema', 'username', 'password'] as $key) {
            $target[$key] = getenv('CAREPULSE_PG_TEST_'.strtoupper($key));
        }
        $target['sslmode'] = getenv('CAREPULSE_PG_TEST_SSLMODE') ?: 'verify-full';
        $target['url'] = getenv('CAREPULSE_PG_TEST_URL');
        $target['options'] = getenv('CAREPULSE_PG_TEST_OPTIONS');
        $target = ApprovedSupabaseTestTarget::validate($target, $approval, new DateTimeImmutable('now'), true);
        $certificate = self::inputFile((string) getenv('CAREPULSE_PG_TEST_SSLROOTCERT'), 'certificate');
        if (! hash_equals($target['ca_sha256'], hash_file('sha256', $certificate))) {
            throw new RuntimeException('Approved Supabase test certificate fingerprint is required.');
        }

        return new self($target, $approval, $certificate);
    }

    /** Future explicit execution only. All identity/privilege checks are read-only before fixture writes. */
    public function connect(): array
    {
        self::assertNoAmbientDefaults();
        $target = ApprovedSupabaseTestTarget::validate($this->target, $this->approval, new DateTimeImmutable('now'), true);
        if (! hash_equals($target['ca_sha256'], hash_file('sha256', $this->certificate))) {
            throw new RuntimeException('Supabase test certificate changed before connection.');
        }
        $connection = null;
        try {
            // Host/user are pinned; libpq verifies CA and hostname. Never use a URI or default connection.
            $certificate = str_replace('\\', '/', $this->certificate);
            $dsn = 'pgsql:host='.$target['host'].';port=5432;dbname=postgres;sslmode=verify-full;sslrootcert=\''.$certificate.'\';gssencmode=disable;connect_timeout=5';
            $connection = new PDO($dsn, $target['username'], $target['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $connection->beginTransaction();
            $connection->exec('SET TRANSACTION READ ONLY');
            $facts = $connection->query('SELECT pg_catalog.current_database() AS database, current_user AS "current_user", session_user AS "session_user", '
                .'COALESCE((SELECT ssl::int FROM pg_catalog.pg_stat_ssl WHERE pid = pg_catalog.pg_backend_pid()), 0) AS server_tls')->fetch(PDO::FETCH_ASSOC);
            $role = $connection->query('SELECT rolsuper::int AS superuser, rolcreatedb::int AS create_db, rolcreaterole::int AS create_role, '
                .'rolreplication::int AS replication, rolbypassrls::int AS bypass_rls FROM pg_catalog.pg_roles WHERE rolname = current_user')->fetch(PDO::FETCH_ASSOC);
            $membership = $connection->query('WITH RECURSIVE roles(oid) AS (SELECT oid FROM pg_catalog.pg_roles WHERE rolname = current_user '
                .'UNION SELECT m.roleid FROM pg_catalog.pg_auth_members m JOIN roles r ON m.member = r.oid) '
                .'SELECT COUNT(*)::int AS memberships FROM roles WHERE oid <> (SELECT oid FROM pg_catalog.pg_roles WHERE rolname = current_user)')->fetch(PDO::FETCH_ASSOC);
            $scope = $connection->query(self::scopeSql())->fetch(PDO::FETCH_ASSOC);
            $isolation = $connection->query('SHOW transaction_isolation')->fetchColumn();
            $timezone = $connection->query('SHOW TimeZone')->fetchColumn();
            $markers = $connection->query('SELECT purpose, project_ref, fixture_token, user_id FROM carepulse_notification_tests.notification_test_environment')->fetchAll(PDO::FETCH_ASSOC);
            if (count($markers) !== 1 || filter_var($markers[0]['user_id'], FILTER_VALIDATE_INT) === false) {
                throw new RuntimeException('One approved synthetic fixture marker is required.');
            }
            $query = $connection->prepare('SELECT id, email FROM carepulse_notification_tests.users WHERE id = ?');
            $query->execute([(int) $markers[0]['user_id']]);
            $fixture = $query->fetch(PDO::FETCH_ASSOC);
            ApprovedSupabaseTestTarget::assertServer($target, array_merge($facts, $role ?: [], $membership, $scope, $markers[0], [
                'fixture_user_id' => $fixture === false ? null : (int) $fixture['id'], 'fixture_email' => $fixture['email'] ?? null,
                'transaction_isolation' => $isolation, 'timezone' => $timezone,
            ]));
            $connection->rollBack();

            return [$connection, (int) $markers[0]['user_id']];
        } catch (Throwable) {
            if ($connection instanceof PDO && $connection->inTransaction()) {
                try {
                    $connection->rollBack();
                } catch (Throwable) {
                    // Close on failure; never retry another endpoint or application connection.
                }
            }
            throw new RuntimeException('Supabase test connection or read-only identity verification failed; no fixture write was authorized.');
        }
    }

    public function __debugInfo(): array
    {
        return ['mode' => 'supabase-test', 'credentials' => '[redacted]'];
    }

    private static function assertNoAmbientDefaults(): void
    {
        $present = [];
        foreach (ApprovedSupabaseTestTarget::LIBPQ_OVERRIDES as $name) {
            if (getenv($name) !== false) {
                $present[] = $name;
            }
        }
        ApprovedSupabaseTestTarget::assertNoLibpqDefaults($present);
    }

    private static function inputFile(string $path, string $kind): string
    {
        ApprovedSupabaseTestTarget::assertSafeInputFile($path, $kind);
        $resolved = realpath($path);
        if ($resolved === false || is_link($path)) {
            throw new RuntimeException('An explicit local Supabase test approval/certificate file is required.');
        }
        ApprovedSupabaseTestTarget::assertSafeInputFile($resolved, $kind);
        if (! is_file($resolved) || ! is_readable($resolved) || filesize($resolved) > 65536) {
            throw new RuntimeException('Invalid Supabase test approval/certificate file.');
        }

        return $resolved;
    }

    private static function scopeSql(): string
    {
        return <<<'SQL'
SELECT
    pg_catalog.has_database_privilege(current_user, pg_catalog.current_database(), 'CREATE')::int AS database_create,
    pg_catalog.has_schema_privilege(current_user, 'carepulse_notification_tests', 'CREATE')::int AS schema_create,
    (SELECT (nspowner = (SELECT oid FROM pg_catalog.pg_roles WHERE rolname = current_user))::int
        FROM pg_catalog.pg_namespace WHERE nspname = 'carepulse_notification_tests') AS owns_schema,
    EXISTS(SELECT 1 FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'carepulse_notification_tests' AND c.relowner = (SELECT oid FROM pg_catalog.pg_roles WHERE rolname = current_user))::int AS owns_tables,
    (EXISTS(SELECT 1 FROM pg_catalog.pg_namespace n WHERE n.nspname <> 'carepulse_notification_tests'
        AND n.nspname NOT IN ('pg_catalog', 'information_schema') AND n.nspname NOT LIKE 'pg_toast%'
        AND n.nspname NOT LIKE 'pg_temp_%' AND pg_catalog.has_schema_privilege(current_user, n.oid, 'CREATE'))
    OR EXISTS(SELECT 1 FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname <> 'carepulse_notification_tests' AND n.nspname NOT IN ('pg_catalog', 'information_schema')
        AND n.nspname NOT LIKE 'pg_toast%' AND n.nspname NOT LIKE 'pg_temp_%' AND c.relkind IN ('r','p','v','m','f')
        AND pg_catalog.has_table_privilege(current_user, c.oid, 'SELECT,INSERT,UPDATE,DELETE,TRUNCATE,REFERENCES,TRIGGER'))
    OR EXISTS(SELECT 1 FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname <> 'carepulse_notification_tests' AND n.nspname NOT IN ('pg_catalog', 'information_schema')
        AND n.nspname NOT LIKE 'pg_toast%' AND n.nspname NOT LIKE 'pg_temp_%' AND c.relkind = 'S'
        AND pg_catalog.has_sequence_privilege(current_user, c.oid, 'USAGE,SELECT,UPDATE')))::int AS outside_privileges,
    EXISTS(SELECT 1 FROM pg_catalog.pg_constraint k JOIN pg_catalog.pg_class s ON s.oid = k.conrelid
        JOIN pg_catalog.pg_namespace ns ON ns.oid = s.relnamespace JOIN pg_catalog.pg_class t ON t.oid = k.confrelid
        JOIN pg_catalog.pg_namespace nt ON nt.oid = t.relnamespace WHERE k.contype = 'f'
        AND ns.nspname = 'carepulse_notification_tests' AND nt.nspname <> 'carepulse_notification_tests')::int AS foreign_schema_references,
    pg_catalog.has_table_privilege(current_user, 'carepulse_notification_tests.notification_test_environment', 'INSERT,UPDATE,DELETE,TRUNCATE')::int AS marker_write,
    EXISTS(SELECT 1 FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'carepulse_notification_tests' AND c.relkind IN ('r','p','v','m','f')
        AND pg_catalog.has_table_privilege(current_user, c.oid, 'DELETE,TRUNCATE'))::int AS fixture_delete
SQL;
    }
}
