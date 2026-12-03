<?php

namespace Tests\Feature;

use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\SchedulerIsolationServiceProvider;
use Tests\TestCase;
use Throwable;

class RoutineNotificationSchedulerTest extends TestCase
{
    private string $databasePath;

    private string $proofPath;

    private string $configCachePath;

    private string $configCacheRelativePath;

    private array $ownedTemporaryFiles = [];

    private Carbon $schedulerNow;

    /** @var array<string, string|false> */
    private array $originalEnvironment = [];

    protected function setUp(): void
    {
        parent::setUp();
        try {
            $this->schedulerNow = Carbon::parse('2026-11-21 00:30:00', 'UTC');
            Carbon::setTestNow($this->schedulerNow);
            $this->databasePath = $this->temporaryFile(sys_get_temp_dir(), 'carepulse-scheduler-db-');
            $this->proofPath = $this->temporaryFile(sys_get_temp_dir(), 'carepulse-scheduler-proof-');
            $this->configCachePath = $this->temporaryFile(base_path('bootstrap/cache'), 'carepulse-scheduler-config-');
            $this->configCacheRelativePath = 'bootstrap/cache/'.basename($this->configCachePath);

            $this->app['config']->set([
                'database.default' => 'sqlite',
                'database.connections' => [
                    'sqlite' => [
                        'driver' => 'sqlite',
                        'database' => $this->databasePath,
                        'prefix' => '',
                        'foreign_key_constraints' => true,
                    ],
                ],
                'mail.default' => 'array',
                'mail.mailers' => ['array' => ['transport' => 'array']],
                'cache.default' => 'array',
                'cache.stores' => ['array' => ['driver' => 'array', 'serialize' => false]],
                'queue.default' => 'sync',
                'queue.connections' => ['sync' => ['driver' => 'sync']],
            ]);
            DB::purge();

            $this->createIsolatedSchema();
        } catch (Throwable $exception) {
            $cleanupFailures = [];
            try {
                Carbon::setTestNow();
            } catch (Throwable) {
                $cleanupFailures[] = 'test clock cleanup failed';
            }
            try {
                DB::purge();
            } catch (Throwable $cleanupException) {
                $cleanupFailures[] = 'database cleanup failed';
            }
            $cleanupFailures = [...$cleanupFailures, ...$this->removeOwnedTemporaryFiles()];
            if ($cleanupFailures !== []) {
                throw new RuntimeException('Scheduler test setup failed and temporary-file cleanup was incomplete: '.implode('; ', $cleanupFailures), 0, $exception);
            }
            throw $exception;
        }
    }

    protected function tearDown(): void
    {
        $cleanupFailures = [];
        try {
            Carbon::setTestNow();
        } catch (Throwable $exception) {
            $cleanupFailures[] = 'test clock cleanup failed: '.$exception->getMessage();
        }
        try {
            DB::purge();
        } catch (Throwable $exception) {
            $cleanupFailures[] = 'database cleanup failed: '.$exception->getMessage();
        }

        foreach ($this->originalEnvironment as $name => $value) {
            try {
                $restored = $value === false ? putenv($name) : putenv($name.'='.$value);
                if (! $restored) {
                    throw new RuntimeException('Environment restoration returned false.');
                }
                if ($value === false) {
                    unset($_ENV[$name], $_SERVER[$name]);
                } else {
                    $_ENV[$name] = $value;
                    $_SERVER[$name] = $value;
                }
            } catch (Throwable $exception) {
                $cleanupFailures[] = 'could not restore a test environment variable: '.$name;
            }
        }

        $cleanupFailures = [...$cleanupFailures, ...$this->removeOwnedTemporaryFiles()];

        try {
            parent::tearDown();
        } catch (Throwable $exception) {
            $cleanupFailures[] = 'Laravel test teardown failed: '.$exception->getMessage();
        }

        if ($cleanupFailures !== []) {
            throw new RuntimeException('Scheduler test cleanup failed: '.implode('; ', $cleanupFailures));
        }
    }

    public function test_sch_01_both_routine_flags_disabled_do_not_dispatch_routine_commands(): void
    {
        $this->createRoutineUser();

        $this->runScheduler(false, false);

        $this->assertDatabaseCount('notification_deliveries', 0);
        $this->assertDatabaseCount('in_app_notifications', 0);
        $labels = $this->proofLabels();
        $this->assertNotContains('notifications:generate', $labels);
        $this->assertNotContains('notifications:deliver', $labels);
        $this->assertContains('article-feedback:deliver-replies', $labels);
    }

    public function test_sch_02_delivery_enabled_without_email_generates_notices_without_attempting_mail(): void
    {
        $userId = $this->createRoutineUser();

        $this->runScheduler(true, false);

        $labels = $this->proofLabels();
        $this->assertContains('notifications:generate', $labels);
        $this->assertNotContains('notifications:deliver', $labels);
        $this->assertDatabaseCount('notification_deliveries', 1);
        $this->assertDatabaseCount('in_app_notifications', 1);
        $this->assertDatabaseHas('notification_deliveries', [
            'user_id' => $userId,
            'type' => 'daily_activity_reminder',
            'email_state' => 'pending',
            'email_attempts' => 0,
            'email_sent_at' => null,
        ]);
    }

    public function test_sch_03_both_flags_enabled_generate_and_deliver_through_array_transport(): void
    {
        $userId = $this->createRoutineUser();

        $this->runScheduler(true, true);

        $labels = $this->proofLabels();
        $this->assertContains('notifications:generate', $labels);
        $this->assertContains('notifications:deliver', $labels);
        $this->assertDatabaseCount('notification_deliveries', 1);
        $this->assertDatabaseCount('in_app_notifications', 1);
        $this->assertDatabaseHas('notification_deliveries', [
            'user_id' => $userId,
            'type' => 'daily_activity_reminder',
            'email_state' => 'sent',
            'email_attempts' => 1,
        ]);
        $this->assertNotNull(DB::table('notification_deliveries')->value('email_sent_at'));
    }

    public function test_sch_04_repeated_schedule_runs_do_not_duplicate_notices_or_email_attempts(): void
    {
        $userId = $this->createRoutineUser();
        $this->prepareScheduler(true, true);

        $this->runScheduleOnce();
        $this->runScheduleOnce();

        $this->assertSame([
            'notifications:generate', 'notifications:deliver', 'article-feedback:deliver-replies',
            'notifications:generate', 'notifications:deliver', 'article-feedback:deliver-replies',
        ], $this->proofLabels());
        $this->assertDatabaseCount('notification_deliveries', 1);
        $this->assertDatabaseCount('in_app_notifications', 1);
        $this->assertDatabaseHas('notification_deliveries', [
            'user_id' => $userId,
            'email_state' => 'sent',
            'email_attempts' => 1,
        ]);
    }

    public function test_sch_05_distinct_health_and_routine_reminders_both_deliver_without_duplicates(): void
    {
        $now = Carbon::parse('2026-11-21 00:00:00', 'UTC');
        $this->setSchedulerTime($now);
        $userId = $this->createRoutineUser([
            'health_update_reminders_enabled' => 1,
            'health_update_reminder_interval_days' => 7,
        ]);
        $recordId = DB::table('health_records')->insertGetId([
            'user_id' => $userId,
            'assessment_date' => $now->copy()->subDays(7)->toDateTimeString(),
            'health_information_submitted_at' => $now->copy()->subDays(7)->subMinute()->toDateTimeString(),
            'created_at' => $now->copy()->subDays(7)->toDateTimeString(),
            'updated_at' => $now->copy()->subDays(7)->toDateTimeString(),
        ]);
        $this->prepareScheduler(true, true);
        $this->runScheduleOnce();
        $this->runScheduleOnce();

        $this->assertSame([
            'health-reminders:send', 'notifications:generate', 'notifications:deliver', 'article-feedback:deliver-replies',
            'health-reminders:send', 'notifications:generate', 'notifications:deliver', 'article-feedback:deliver-replies',
        ], $this->proofLabels());
        $this->assertDatabaseCount('health_update_reminder_deliveries', 1);
        $this->assertDatabaseHas('health_update_reminder_deliveries', [
            'user_id' => $userId,
            'health_record_id' => $recordId,
            'cycle_number' => 1,
            'email_attempts' => 1,
        ]);
        $this->assertNotNull(DB::table('health_update_reminder_deliveries')->value('email_sent_at'));
        $this->assertDatabaseCount('notification_deliveries', 1);
        $this->assertDatabaseHas('notification_deliveries', [
            'user_id' => $userId,
            'email_state' => 'sent',
            'email_attempts' => 1,
        ]);
        $this->assertDatabaseCount('in_app_notifications', 2);
        $this->assertSame(1, DB::table('in_app_notifications')->where('type', 'health_update_reminder')->count());
        $this->assertSame(1, DB::table('in_app_notifications')->where('type', 'daily_activity_reminder')->count());
    }

    private function runScheduler(bool $deliveryEnabled, bool $emailEnabled): void
    {
        $this->prepareScheduler($deliveryEnabled, $emailEnabled);
        $this->runScheduleOnce();
    }

    private function prepareScheduler(bool $deliveryEnabled, bool $emailEnabled): void
    {
        $this->app['config']->set([
            'notifications.routine_delivery_enabled' => $deliveryEnabled,
            'notifications.routine_email_enabled' => $emailEnabled,
        ]);

        $providers = array_merge(
            ServiceProvider::defaultProviders()->toArray(),
            [AppServiceProvider::class, SchedulerIsolationServiceProvider::class],
        );
        $config = [
            'app' => [
                'name' => 'CarePulse Isolated Scheduler Tests',
                'env' => 'testing',
                'debug' => false,
                'url' => 'http://localhost',
                'asset_url' => null,
                'timezone' => 'UTC',
                'schedule_timezone' => 'Asia/Kuala_Lumpur',
                'display_timezone' => 'Asia/Kuala_Lumpur',
                'locale' => 'en',
                'fallback_locale' => 'en',
                'faker_locale' => 'en_US',
                'cipher' => 'AES-256-CBC',
                'key' => 'base64:'.base64_encode(str_repeat('s', 32)),
                'previous_keys' => [],
                'maintenance' => ['driver' => 'file', 'store' => 'file'],
                'providers' => $providers,
            ],
            'auth' => [
                'defaults' => ['guard' => 'web', 'passwords' => 'users'],
                'guards' => ['web' => ['driver' => 'session', 'provider' => 'users']],
                'providers' => ['users' => ['driver' => 'eloquent', 'model' => User::class]],
                'passwords' => ['users' => ['provider' => 'users', 'table' => 'password_reset_tokens', 'expire' => 60, 'throttle' => 60]],
                'password_timeout' => 10800,
            ],
            'broadcasting' => ['default' => 'null', 'connections' => []],
            'database' => [
                'default' => 'sqlite',
                'connections' => [
                    'sqlite' => [
                        'driver' => 'sqlite',
                        'database' => $this->databasePath,
                        'prefix' => '',
                        'foreign_key_constraints' => true,
                    ],
                ],
                'migrations' => ['table' => 'migrations', 'update_date_on_publish' => false],
            ],
            'mail' => [
                'default' => 'array',
                'mailers' => ['array' => ['transport' => 'array']],
                'from' => ['address' => 'scheduler-test@example.test', 'name' => 'CarePulse Test'],
                'markdown' => ['theme' => 'default', 'paths' => [resource_path('views/vendor/mail')]],
            ],
            'cache' => [
                'default' => 'array',
                'stores' => ['array' => ['driver' => 'array', 'serialize' => false]],
                'prefix' => 'carepulse-scheduler-test',
            ],
            'queue' => [
                'default' => 'sync',
                'connections' => ['sync' => ['driver' => 'sync']],
            ],
            'filesystems' => [
                'default' => 'local',
                'disks' => ['local' => ['driver' => 'local', 'root' => storage_path('app/private')]],
            ],
            'hashing' => [
                'driver' => 'bcrypt',
                'bcrypt' => ['rounds' => 4, 'verify' => true, 'limit' => null],
                'argon' => ['memory' => 65536, 'threads' => 1, 'time' => 4, 'verify' => true],
                'rehash_on_login' => true,
            ],
            'logging' => [
                'default' => 'null',
                'channels' => ['null' => ['driver' => 'monolog', 'handler' => Monolog\Handler\NullHandler::class]],
                'deprecations' => ['channel' => 'null', 'trace' => false],
            ],
            'notifications' => [
                'routine_delivery_enabled' => $deliveryEnabled,
                'routine_email_enabled' => $emailEnabled,
            ],
            'services' => [],
            'session' => [
                'driver' => 'array', 'lifetime' => 120, 'expire_on_close' => false, 'encrypt' => false,
                'files' => storage_path('framework/sessions'), 'connection' => null, 'table' => 'sessions',
                'store' => null, 'lottery' => [2, 100], 'cookie' => 'carepulse_test_session', 'path' => '/',
                'domain' => null, 'secure' => false, 'http_only' => true, 'same_site' => 'lax', 'partitioned' => false,
            ],
            'translation' => ['locale' => 'en', 'fallback_locale' => 'en', 'path' => lang_path()],
            'view' => ['paths' => [resource_path('views')], 'compiled' => storage_path('framework/views')],
        ];

        $source = '<?php return '.var_export($config, true).';'.PHP_EOL;
        if (file_put_contents($this->configCachePath, $source, LOCK_EX) === false) {
            $this->fail('Could not create the isolated scheduler config cache.');
        }

        foreach ([
            'APP_ENV' => 'testing',
            'APP_CONFIG_CACHE' => $this->configCacheRelativePath,
            'CAREPULSE_SCHEDULER_TEST_DB' => $this->databasePath,
            'CAREPULSE_SCHEDULER_TEST_PROOF' => $this->proofPath,
            'CAREPULSE_SCHEDULER_EXPECT_DELIVERY' => $deliveryEnabled ? '1' : '0',
            'CAREPULSE_SCHEDULER_EXPECT_EMAIL' => $emailEnabled ? '1' : '0',
            'CAREPULSE_SCHEDULER_TEST_NOW' => $this->schedulerNow->toIso8601String(),
        ] as $name => $value) {
            $this->setProcessEnvironment($name, $value);
        }
        $this->assertParentIsolation();
    }

    private function assertParentIsolation(): void
    {
        $this->assertTrue($this->app->environment('testing'));
        $this->assertFalse($this->app->configurationIsCached());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(['sqlite'], array_keys(config('database.connections')));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame('sqlite', DB::connection()->getPdo()->getAttribute(\PDO::ATTR_DRIVER_NAME));
        $databaseFile = DB::selectOne('PRAGMA database_list')->file ?? null;
        $this->assertSame(realpath($this->databasePath), realpath((string) $databaseFile));
        $this->assertSame('array', config('mail.default'));
        $this->assertSame(['array'], array_keys(config('mail.mailers')));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('sync', config('queue.default'));
    }

    private function runScheduleOnce(): void
    {
        $this->runIsolationPreflight();
        $this->artisan('schedule:run')->assertExitCode(0);
        $this->assertChildClocksMatch();
    }

    private function runIsolationPreflight(): void
    {
        $process = new Process([
            PHP_BINARY,
            base_path('tests/Support/SchedulerIsolationPreflight.php'),
        ], base_path());
        $process->run();

        if (! $process->isSuccessful() || trim($process->getOutput()) !== 'SCHEDULER_ISOLATION_PREFLIGHT_OK') {
            $diagnostic = trim($process->getErrorOutput().' '.$process->getOutput());
            throw new RuntimeException('Scheduler subprocess preflight failed; schedule:run was not invoked. '.substr($diagnostic, 0, 1200));
        }
    }

    private function setSchedulerTime(Carbon $time): void
    {
        $this->schedulerNow = $time->copy();
        Carbon::setTestNow($this->schedulerNow);
        $this->setProcessEnvironment('CAREPULSE_SCHEDULER_TEST_NOW', $this->schedulerNow->toIso8601String());
    }

    private function setProcessEnvironment(string $name, string $value): void
    {
        if (! array_key_exists($name, $this->originalEnvironment)) {
            $this->originalEnvironment[$name] = getenv($name);
        }
        if (! putenv($name.'='.$value)) {
            throw new RuntimeException('Could not configure an isolated scheduler process variable: '.$name);
        }
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }

    private function proofLabels(): array
    {
        return array_values(array_map(fn (array $proof): string => $proof['label'], $this->proofRecords()));
    }

    private function proofRecords(): array
    {
        if (! is_file($this->proofPath)) {
            return [];
        }

        return array_map(
            fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
            array_filter(file($this->proofPath, FILE_IGNORE_NEW_LINES) ?: []),
        );
    }

    private function assertChildClocksMatch(): void
    {
        foreach ($this->proofRecords() as $proof) {
            $this->assertTrue(Carbon::parse($proof['test_now'])->equalTo($this->schedulerNow));
        }
    }

    private function createRoutineUser(array $overrides = []): int
    {
        $now = now();

        return DB::table('users')->insertGetId([
            'name' => 'Synthetic Scheduler User',
            'email' => 'scheduler-user@example.test',
            'email_verified_at' => $now->toDateTimeString(),
            'password' => 'synthetic-test-password',
            'role' => 'user',
            'is_active' => 1,
            'health_update_reminders_enabled' => 0,
            'health_update_reminder_interval_days' => 30,
            'daily_activity_reminders_enabled' => 1,
            'daily_activity_reminders_enabled_at' => $now->copy()->subDay()->toDateTimeString(),
            'daily_activity_reminder_time' => '00:00:00',
            'monthly_summaries_enabled' => 0,
            'education_notifications_enabled' => 0,
            'assessment_followups_enabled' => 0,
            'created_at' => $now->toDateTimeString(),
            'updated_at' => $now->toDateTimeString(),
            ...$overrides,
        ]);
    }

    private function createIsolatedSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role')->default('user');
            $table->boolean('is_active')->default(true);
            $table->boolean('health_update_reminders_enabled')->default(false);
            $table->unsignedSmallInteger('health_update_reminder_interval_days')->default(30);
            $table->boolean('daily_activity_reminders_enabled')->default(false);
            $table->timestamp('daily_activity_reminders_enabled_at')->nullable();
            $table->time('daily_activity_reminder_time')->nullable();
            $table->boolean('monthly_summaries_enabled')->default(false);
            $table->timestamp('monthly_summaries_enabled_at')->nullable();
            $table->boolean('education_notifications_enabled')->default(false);
            $table->timestamp('education_notifications_enabled_at')->nullable();
            $table->boolean('assessment_followups_enabled')->default(false);
            $table->timestamp('assessment_followups_enabled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('health_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('assessment_date')->nullable();
            $table->timestamp('health_information_submitted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('in_app_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('health_record_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('prediction_result_id')->nullable();
            $table->string('type', 48);
            $table->string('deduplication_key', 190);
            $table->string('title', 160);
            $table->text('message');
            $table->string('action_url')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'deduplication_key']);
        });

        Schema::create('health_update_reminder_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('health_record_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('interval_days');
            $table->unsignedInteger('cycle_number');
            $table->timestamp('in_app_created_at')->nullable();
            $table->unsignedInteger('email_attempts')->default(0);
            $table->timestamp('email_last_attempt_at')->nullable();
            $table->timestamp('email_failed_at')->nullable();
            $table->string('email_last_error', 500)->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'health_record_id', 'interval_days', 'cycle_number']);
        });

        Schema::create('notification_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 48);
            $table->string('deduplication_key', 190);
            $table->string('source_type', 32)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('in_app_notification_id')->nullable()->constrained()->nullOnDelete();
            $table->string('in_app_state', 16)->default('pending');
            $table->timestamp('in_app_created_at')->nullable();
            $table->string('email_state', 16)->default('pending');
            $table->unsignedSmallInteger('email_attempts')->default(0);
            $table->timestamp('email_last_attempt_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->timestamp('email_failed_at')->nullable();
            $table->string('failure_code', 32)->nullable();
            $table->date('email_slot_date')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'type', 'deduplication_key']);
            $table->index(['user_id', 'email_slot_date']);
        });

        Schema::create('article_feedback_reply_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('review_id')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email_state', 16)->default('pending');
            $table->unsignedSmallInteger('email_attempts')->default(0);
            $table->timestamp('email_last_attempt_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->timestamp('email_failed_at')->nullable();
            $table->string('failure_code', 32)->nullable();
            $table->timestamps();
            $table->index(['email_state', 'next_attempt_at']);
            $table->index(['email_state', 'email_last_attempt_at']);
        });
    }

    private function temporaryFile(string $directory, string $prefix): string
    {
        $path = tempnam($directory, $prefix);
        if ($path === false) {
            throw new RuntimeException('Could not allocate an isolated scheduler test file.');
        }
        $this->ownedTemporaryFiles[] = $path;

        return $path;
    }

    /** @return list<string> */
    private function removeOwnedTemporaryFiles(): array
    {
        $failures = [];
        foreach (array_reverse($this->ownedTemporaryFiles) as $path) {
            if (! file_exists($path) && ! is_link($path)) {
                continue;
            }
            if ((! is_file($path) && ! is_link($path)) || ! unlink($path)) {
                $failures[] = 'could not remove a test-owned temporary file';
            }
        }
        $this->ownedTemporaryFiles = [];

        return $failures;
    }
}
