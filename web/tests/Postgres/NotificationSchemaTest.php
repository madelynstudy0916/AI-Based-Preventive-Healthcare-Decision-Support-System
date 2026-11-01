<?php

namespace Tests\Postgres;

use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Tests\Support\ApprovedSupabaseTestConnection;
use Tests\Support\IsolatedPostgresTarget;

// Prepared only. Not part of phpunit.xml's Unit/Feature suites. Never provisions schema.
#[Group('isolated-postgres')]
class NotificationSchemaTest extends TestCase
{
    private array $connections = [];

    private array $target;

    private int $userId;

    private ?ApprovedSupabaseTestConnection $cloud = null;

    protected function setUp(): void
    {
        if (getenv('CAREPULSE_PG_TEST_MODE') === 'supabase') {
            $this->cloud = ApprovedSupabaseTestConnection::fromProcess();
            $this->connect();

            return;
        }
        if (getenv('CAREPULSE_PG_TEST_MODE') !== 'local' || getenv('CAREPULSE_PG_TEST_ACK') !== 'local-disposable-only') {
            $this->markTestSkipped('Requires an explicit local/cloud test mode, approved target and synthetic fixture.');
        }
        $this->target = IsolatedPostgresTarget::validate([
            'ack' => getenv('CAREPULSE_PG_TEST_ACK'), 'host' => getenv('CAREPULSE_PG_TEST_HOST'),
            'port' => getenv('CAREPULSE_PG_TEST_PORT'), 'database' => getenv('CAREPULSE_PG_TEST_DATABASE'),
            'schema' => getenv('CAREPULSE_PG_TEST_SCHEMA'), 'username' => getenv('CAREPULSE_PG_TEST_USERNAME'),
            'password' => getenv('CAREPULSE_PG_TEST_PASSWORD'),
        ]);
        $connection = $this->connect();
        $fixture = $connection->query("select user_id from carepulse_notification_tests.notification_test_environment where purpose = 'carepulse-notifications-disposable'")->fetchColumn();
        $this->assertNotFalse($fixture, 'A separately provisioned disposable fixture marker is required.');
        $this->userId = (int) $fixture;
        $this->assertGreaterThan(0, $this->userId);
    }

    private function connect(): PDO
    {
        if ($this->cloud !== null) {
            [$connection, $userId] = $this->cloud->connect();
            $this->userId = $userId;
            $this->connections[] = $connection;

            return $connection;
        }
        try {
            $connection = new PDO('pgsql:host=127.0.0.1;port='.(int) $this->target['port'].';dbname=carepulse_notifications_test;sslmode=disable',
                $this->target['username'], $this->target['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $identity = $connection->query('select current_database() as db, current_user as role, inet_server_addr()::text as address')->fetch(PDO::FETCH_ASSOC);
            $this->assertSame('carepulse_notifications_test', $identity['db']);
            $this->assertSame($this->target['username'], $identity['role']);
            $this->assertSame('127.0.0.1', $identity['address']);
            $connection->exec('set search_path to carepulse_notification_tests, pg_catalog');
            $this->assertSame('carepulse_notification_tests', $connection->query('select current_schema()')->fetchColumn());
        } catch (PDOException) {
            $this->fail('Disposable PostgreSQL fixture connection failed; no application connection fallback is allowed.');
        }
        $this->connections[] = $connection;

        return $connection;
    }

    protected function tearDown(): void
    {
        foreach ($this->connections as $connection) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
        }
        $this->connections = [];
    }

    public function test_schema_declares_event_day_and_foreign_key_constraints(): void
    {
        $sql = "select pg_get_constraintdef(oid) from pg_constraint where conrelid = 'carepulse_notification_tests.notification_deliveries'::regclass";
        $definitions = implode("\n", $this->connections[0]->query($sql)->fetchAll(PDO::FETCH_COLUMN));
        $this->assertStringContainsString('UNIQUE (user_id, type, deduplication_key)', $definitions);
        $this->assertStringContainsString('UNIQUE (user_id, email_slot_date)', $definitions);
        $this->assertStringNotContainsString('NULLS NOT DISTINCT', $definitions);
        $this->assertStringContainsString('ON DELETE CASCADE', $definitions);
        $this->assertStringContainsString('ON DELETE SET NULL', $definitions);
    }

    public function test_multiple_null_slots_are_permitted_but_duplicate_events_are_rejected(): void
    {
        $connection = $this->connections[0];
        $connection->beginTransaction();
        $key = 'pg:'.bin2hex(random_bytes(8));
        $this->insert($connection, $key, null);
        $this->insert($connection, $key.':other', null);
        try {
            $this->insert($connection, $key, null);
            $this->fail('Duplicate event must be rejected by PostgreSQL.');
        } catch (PDOException $exception) {
            $this->assertSame('23505', $exception->getCode());
        }
    }

    public function test_two_distinct_events_cannot_reserve_the_same_user_date(): void
    {
        $connection = $this->connections[0];
        $connection->beginTransaction();
        $key = 'pg:'.bin2hex(random_bytes(8));
        $this->insert($connection, $key, '2000-01-01');
        try {
            $this->insert($connection, $key.':other', '2000-01-01');
            $this->fail('Duplicate day must be rejected by PostgreSQL.');
        } catch (PDOException $exception) {
            $this->assertSame('23505', $exception->getCode());
        }
    }

    public function test_a_user_lock_conflicts_on_a_separate_postgres_connection(): void
    {
        $first = $this->connections[0];
        $second = $this->connect();
        $first->beginTransaction();
        $second->beginTransaction();
        $sql = 'select id from carepulse_notification_tests.users where id = ? for update nowait';
        $query = $first->prepare($sql);
        $query->execute([$this->userId]);
        $this->assertSame($this->userId, (int) $query->fetchColumn());
        try {
            $second->prepare($sql)->execute([$this->userId]);
            $this->fail('The second connection must not obtain the locked user.');
        } catch (PDOException $exception) {
            $this->assertSame('55P03', $exception->getCode());
        }
    }

    private function insert(PDO $connection, string $key, ?string $date): void
    {
        $sql = 'insert into carepulse_notification_tests.notification_deliveries (user_id,type,deduplication_key,email_slot_date,created_at,updated_at) values (?, ?, ?, ?, now(), now())';
        $this->assertTrue($connection->prepare($sql)->execute([$this->userId, 'daily_activity_reminder', $key, $date]));
    }
}
