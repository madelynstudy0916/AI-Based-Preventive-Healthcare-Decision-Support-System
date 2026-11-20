<?php

namespace Tests\Feature;

use App\Mail\RoutineNotificationMail;
use App\Services\RoutineNotificationGenerator;
use App\Services\RoutineNotificationRunner;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\DatabaseFreeNotificationTestCase;

class RoutineNotificationCommandTest extends DatabaseFreeNotificationTestCase
{
    private RoutineNotificationRunner $runner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->runner = new RoutineNotificationRunner($this->shared, new RoutineNotificationGenerator($this->shared, $this->generic), $this->generic);
        $this->app->instance(RoutineNotificationRunner::class, $this->runner);
    }

    public function test_disabled_commands_return_before_persistence_or_cursor_writes(): void
    {
        foreach (['generate', 'deliver'] as $action) {
            $this->artisan('notifications:'.$action)
                ->expectsOutput('disabled: examined 0, candidates 0, failures 0; next cursor 0.')->assertExitCode(0);
            $this->assertNull(Cache::get('carepulse:notifications:'.$action.':cursor'));
        }
        $this->assertSame(0, $this->shared->operations);
        $this->assertCount(0, $this->shared->deliveries);
        Mail::assertNothingOutgoing();
    }

    public function test_generation_dry_run_reads_eligibility_while_flags_stay_false_and_writes_nothing(): void
    {
        Cache::put('carepulse:notifications:generate:cursor', 91);
        $this->artisan('notifications:generate --dry-run --user=1')
            ->expectsOutput('dry_run: examined 1, candidates 2, failures 0; next cursor 0.')->assertExitCode(0);
        $this->assertFalse(config('notifications.routine_delivery_enabled'));
        $this->assertCount(0, $this->shared->deliveries);
        $this->assertCount(0, $this->shared->notifications);
        $this->assertSame(0, $this->shared->operations);
        $this->assertSame(91, Cache::get('carepulse:notifications:generate:cursor'));
        Mail::assertNothingOutgoing();
    }

    public function test_delivery_dry_run_does_not_reserve_render_recover_or_send(): void
    {
        config(['notifications.routine_delivery_enabled' => true]);
        $event = $this->generic->create($this->user, 'daily_activity_reminder', 'event:dry');
        $event->fill(['email_state' => 'sending', 'email_attempts' => 1, 'email_last_attempt_at' => now()->subMinutes(20), 'email_slot_date' => '2026-11-01']);
        $this->shared->save($event);
        config(['notifications.routine_delivery_enabled' => false]);
        $operations = $this->shared->operations;
        Cache::put('carepulse:notifications:deliver:cursor', 91);
        $this->artisan('notifications:deliver --dry-run')->assertExitCode(0);
        $this->assertSame('sending', $this->shared->deliveries[$event->id]->email_state);
        $this->assertSame($operations, $this->shared->operations);
        $this->assertSame(91, Cache::get('carepulse:notifications:deliver:cursor'));
        Mail::assertNothingOutgoing();
    }

    public function test_delivery_dry_run_reports_unapplied_schema_without_querying_the_ledger(): void
    {
        $this->shared->ledgerAvailable = false;
        $this->artisan('notifications:deliver --dry-run')
            ->expectsOutput('missing_schema: examined 0, candidates 0, failures 0; next cursor 0.')->assertExitCode(1);
        $this->assertSame(0, $this->shared->operations);
        Mail::assertNothingOutgoing();
    }

    #[DataProvider('invalidOptions')]
    public function test_invalid_options_are_rejected_before_accessing_persistence(string $options): void
    {
        foreach (['generate', 'deliver'] as $action) {
            $this->artisan('notifications:'.$action.' '.$options)->assertExitCode(1);
        }
        $this->assertSame(0, $this->shared->operations);
        Mail::assertNothingOutgoing();
    }

    public static function invalidOptions(): array
    {
        return [['--user=0'], ['--user=bad'], ['--limit=0'], ['--limit=501'], ['--after=-1'], ['--after=bad']];
    }

    public function test_automatic_generation_cursor_progresses_and_repeated_passes_deduplicate(): void
    {
        config(['notifications.routine_delivery_enabled' => true]);
        $this->notificationUser(2);
        $first = $this->runner->run('generate', false, null, 1);
        $second = $this->runner->run('generate', false, null, 1);
        $end = $this->runner->run('generate', false, null, 1);
        $this->assertSame(1, $first['next_cursor']);
        $this->assertSame(2, $second['next_cursor']);
        $this->assertSame(0, $end['next_cursor']);
        $this->assertSame(0, $first['failures'] + $second['failures']);
        $this->assertCount(4, $this->shared->deliveries);
        $this->runner->run('generate', false, null, 1);
        $this->assertCount(4, $this->shared->notifications);
        Mail::assertNothingOutgoing();
    }

    public function test_explicit_cursor_and_user_batches_do_not_change_the_automatic_cursor(): void
    {
        config(['notifications.routine_delivery_enabled' => true]);
        $this->notificationUser(2);
        Cache::put('carepulse:notifications:generate:cursor', 99);
        $result = $this->runner->run('generate', false, null, 1, 1);
        $this->assertSame(2, $result['next_cursor']);
        $this->assertSame(99, Cache::get('carepulse:notifications:generate:cursor'));
        $this->assertSame([2], array_values(array_unique(array_map(fn ($row) => $row->user_id, $this->shared->deliveries))));
        Mail::assertNothingOutgoing();
    }

    public function test_fake_delivery_is_bounded_and_repeated_runs_do_not_send_twice(): void
    {
        config(['notifications.routine_delivery_enabled' => true, 'notifications.routine_email_enabled' => true]);
        $this->generic->create($this->user, 'daily_activity_reminder', 'event:one');
        $this->generic->create($this->notificationUser(2), 'daily_activity_reminder', 'event:two');
        $first = $this->runner->run('deliver', false, null, 1);
        $this->assertSame(1, $first['examined']);
        $this->assertSame(0, $first['failures']);
        Mail::assertSentTimes(RoutineNotificationMail::class, 1);
        $second = $this->runner->run('deliver', false, null, 1);
        $this->assertSame(1, $second['examined']);
        $this->assertSame(0, $second['failures']);
        $this->runner->run('deliver', false, null, 1);
        $this->runner->run('deliver', false, null, 1);
        Mail::assertSentTimes(RoutineNotificationMail::class, 2);
    }

    public function test_the_runner_recovers_abandoned_attempts_and_expires_stale_work_without_sending(): void
    {
        config(['notifications.routine_delivery_enabled' => true, 'notifications.routine_email_enabled' => true]);
        $sending = $this->generic->create($this->user, 'daily_activity_reminder', 'event:sending');
        $sending->fill(['email_state' => 'sending', 'email_attempts' => 1, 'email_last_attempt_at' => now()->subMinutes(20), 'email_slot_date' => '2026-11-01']);
        $this->shared->save($sending);
        $expired = $this->generic->create($this->user, 'monthly_health_summary', 'event:expired');
        $expired->forceFill(['created_at' => now()->subDay(), 'next_attempt_at' => now()->addDays(2)]);
        $this->shared->save($expired);
        $result = $this->runner->run('deliver', false, null, 100);
        $this->assertSame(0, $result['failures']);
        $this->assertSame('uncertain', $this->shared->deliveries[$sending->id]->email_state);
        $this->assertSame('expired', $this->shared->deliveries[$expired->id]->email_state);
        Mail::assertNothingOutgoing();
    }

    public function test_tracking_failure_is_counted_without_exception_details_or_automatic_duplicate_send(): void
    {
        config(['notifications.routine_delivery_enabled' => true, 'notifications.routine_email_enabled' => true]);
        $event = $this->generic->create($this->user, 'daily_activity_reminder', 'event:failure');
        $this->shared->beforeSave = static function ($row): void {
            if ($row->email_state === 'sent') {
                throw new RuntimeException('PRIVATE_DETAILS');
            }
        };
        $this->artisan('notifications:deliver')->assertExitCode(1)->doesntExpectOutputToContain('PRIVATE_DETAILS');
        $this->assertSame('sending', $this->shared->deliveries[$event->id]->email_state);
        $this->travel(16)->minutes();
        $this->runner->run('deliver', false, null, 100);
        $this->assertSame('uncertain', $this->shared->deliveries[$event->id]->email_state);
        Mail::assertSentTimes(RoutineNotificationMail::class, 1);
    }

    public function test_schedules_use_malaysia_time_and_disabled_filters_without_executing_events(): void
    {
        Artisan::all(); // Register definitions only; do not run the scheduler.
        $events = collect($this->app->make(Schedule::class)->events());
        $routine = $events->filter(fn ($event) => str_contains($event->command, 'notifications:'));
        $this->assertCount(2, $routine);
        foreach ($routine as $event) {
            $this->assertSame('* * * * *', $event->expression);
            $this->assertSame('Asia/Kuala_Lumpur', $event->timezone);
            $this->assertTrue($event->withoutOverlapping);
            $this->assertFalse($event->filtersPass($this->app));
        }
        $legacy = $events->first(fn ($event) => str_contains($event->command, 'health-reminders:send'));
        $this->assertSame('0 8 * * *', $legacy->expression);
        Mail::assertNothingOutgoing();
    }

    public function test_initial_batch_failures_do_not_print_connection_or_exception_details(): void
    {
        $runner = Mockery::mock(RoutineNotificationRunner::class);
        $runner->shouldReceive('run')->once()->andThrow(new RuntimeException('PRIVATE_CONNECTION_DETAILS'));
        $this->app->instance(RoutineNotificationRunner::class, $runner);
        $this->artisan('notifications:generate --dry-run')
            ->expectsOutput('Notification batch failed safely. No connection or exception details were printed.')
            ->doesntExpectOutputToContain('PRIVATE_CONNECTION_DETAILS')->assertExitCode(1);
        Mail::assertNothingOutgoing();
    }
}
