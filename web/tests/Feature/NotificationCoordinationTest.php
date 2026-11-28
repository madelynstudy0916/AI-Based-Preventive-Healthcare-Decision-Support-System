<?php

namespace Tests\Feature;

use App\Mail\HealthUpdateReminderMail;
use App\Mail\RoutineNotificationMail;
use App\Models\User;
use App\Services\AssessmentNotificationService;
use App\Services\EmailDeliveryService;
use App\Services\HealthUpdateReminderService;
use Closure;
use Illuminate\Support\Facades\Mail;
use LogicException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\DatabaseFreeNotificationTestCase;
use Tests\Support\InMemoryHealthUpdateReminderStore;

class NotificationCoordinationTest extends DatabaseFreeNotificationTestCase
{
    private InMemoryHealthUpdateReminderStore $legacyStore;

    private PreparationLegacyReminderService $legacy;

    private GuardedLegacyEmailService $mail;

    private array $notices = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->healthRecord(1, $this->user, now()->subDays(7));
        $this->legacyStore = new InMemoryHealthUpdateReminderStore($this->shared);
        $notifications = Mockery::mock(AssessmentNotificationService::class);
        $notifications->shouldReceive('reminder')->andReturnUsing(function ($user, $record, $cycle, $interval): bool {
            $key = $user->id.':'.$record->id.':'.$interval.':'.$cycle;
            $new = ! isset($this->notices[$key]);
            $this->notices[$key] = true;

            return $new;
        });
        $this->mail = new GuardedLegacyEmailService;
        $this->mail->beforeSend = function (): void {
            $this->assertFalse($this->shared->inTransaction());
            $this->assertSame(1, (int) $this->shared->legacyDeliveries[1]->email_attempts);
            $this->assertNotNull($this->shared->legacyDeliveries[1]->email_last_attempt_at);
        };
        $this->legacy = new PreparationLegacyReminderService($notifications, $this->mail, $this->shared, $this->legacyStore);
    }

    private function enableGeneric(): void
    {
        config(['notifications.routine_delivery_enabled' => true, 'notifications.routine_email_enabled' => true]);
    }

    public function test_existing_reminders_work_before_the_new_migration_and_both_gates_stay_closed(): void
    {
        $this->shared->ledgerAvailable = false;
        $this->assertFalse(config('notifications.routine_delivery_enabled'));
        $this->assertSame(1, $this->legacy->processDueReminders());
        $this->assertSame(1, $this->legacy->processDueReminders());
        $this->assertCount(1, $this->notices);
        $this->assertNotNull($this->shared->legacyDeliveries[1]->email_sent_at);
        Mail::assertSentTimes(HealthUpdateReminderMail::class, 1);
    }

    public function test_inactive_users_and_both_administrator_roles_are_excluded_from_health_reminders(): void
    {
        $this->user->is_active = false;
        $this->user->role = User::ROLE_USER;
        $this->assertCount(0, $this->legacy->dueReminders());
        $this->user->is_active = true;
        foreach ([User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN] as $role) {
            $this->user->role = $role;
            $this->assertCount(0, $this->legacy->dueReminders());
        }
        Mail::assertNothingOutgoing();
    }

    public function test_legacy_then_generic_can_send_both_distinct_notifications(): void
    {
        $this->enableGeneric();
        $this->legacy->processDueReminders();
        $event = $this->generic->create($this->user, 'daily_activity_reminder', 'day:2026-11-01');
        $this->assertSame('sent', $this->generic->sendEmail($this->user, $event->id));
        Mail::assertSentTimes(HealthUpdateReminderMail::class, 1);
        Mail::assertSentTimes(RoutineNotificationMail::class, 1);
    }

    public function test_generic_then_legacy_can_send_both_distinct_notifications(): void
    {
        $this->enableGeneric();
        $event = $this->generic->create($this->user, 'daily_activity_reminder', 'day:2026-11-01');
        $this->assertSame('sent', $this->generic->sendEmail($this->user, $event->id));
        $this->legacy->processDueReminders();
        $this->assertCount(1, $this->notices);
        $this->assertSame(1, (int) $this->shared->legacyDeliveries[1]->email_attempts);
        Mail::assertSentTimes(HealthUpdateReminderMail::class, 1);
        Mail::assertSentTimes(RoutineNotificationMail::class, 1);
    }

    public function test_a_second_worker_observing_the_durable_legacy_reservation_cannot_send(): void
    {
        $this->enableGeneric();
        $event = $this->generic->create($this->user, 'daily_activity_reminder', 'day:2026-11-01');
        $this->legacy->beforePreparation = function () use ($event): void {
            $this->assertFalse($this->shared->inTransaction());
            $this->assertSame('sent', $this->generic->sendEmail($this->user, $event->id));
            $this->legacy->beforePreparation = null;
            $this->legacy->processDueReminders();
        };
        $this->legacy->processDueReminders();
        $this->assertSame(1, $this->mail->attempts);
        Mail::assertSentTimes(RoutineNotificationMail::class, 1);
        Mail::assertSentTimes(HealthUpdateReminderMail::class, 1);
    }

    public function test_a_generic_reservation_does_not_block_the_distinct_legacy_reminder(): void
    {
        $this->enableGeneric();
        $event = $this->generic->create($this->user, 'daily_activity_reminder', 'event:reserved');
        $event->fill(['email_state' => 'sending', 'email_attempts' => 1, 'email_last_attempt_at' => now(), 'email_slot_date' => '2026-11-01']);
        $this->shared->save($event);
        config(['notifications.routine_email_enabled' => false, 'notifications.routine_delivery_enabled' => false]);
        $this->legacy->processDueReminders();
        $this->assertSame(1, (int) $this->shared->legacyDeliveries[1]->email_attempts);
        Mail::assertSentTimes(HealthUpdateReminderMail::class, 1);
    }

    public function test_preparation_failures_release_the_slot_and_have_bounded_backoff(): void
    {
        $this->legacy->failPreparation = true;
        $this->legacy->processDueReminders();
        $this->assertSame('preparation_failed', $this->shared->legacyDeliveries[1]->email_last_error);
        $this->assertFalse($this->shared->emailSlotTaken($this->user, '2026-11-01'));
        $this->legacy->processDueReminders();
        $this->assertSame(1, (int) $this->shared->legacyDeliveries[1]->email_attempts);
        $this->travel(5)->minutes();
        $this->legacy->processDueReminders();
        $this->travel(30)->minutes();
        $this->legacy->processDueReminders();
        $this->assertSame('preparation_exhausted', $this->shared->legacyDeliveries[1]->email_last_error);
        $this->legacy->failPreparation = false;
        $this->legacy->processDueReminders();
        $this->assertSame(3, (int) $this->shared->legacyDeliveries[1]->email_attempts);
        $this->assertCount(1, $this->notices);
        Mail::assertNothingOutgoing();
    }

    public function test_a_known_preparation_failure_can_retry_without_another_notice(): void
    {
        $this->legacy->failPreparation = true;
        $this->legacy->processDueReminders();
        $this->travel(5)->minutes();
        $this->legacy->failPreparation = false;
        $this->mail->beforeSend = fn () => $this->assertFalse($this->shared->inTransaction());
        $this->legacy->processDueReminders();
        $this->assertSame(2, (int) $this->shared->legacyDeliveries[1]->email_attempts);
        $this->assertCount(1, $this->notices);
        Mail::assertSentTimes(HealthUpdateReminderMail::class, 1);
    }

    public function test_possible_acceptance_and_transport_failure_are_not_automatically_retried(): void
    {
        $this->enableGeneric();
        $this->mail->failAfterSend = true;
        $this->legacy->processDueReminders();
        $this->legacy->processDueReminders();
        $this->assertSame('transport_uncertain', $this->shared->legacyDeliveries[1]->email_last_error);
        $this->assertSame(1, $this->mail->attempts);
        $event = $this->generic->create($this->user, 'daily_activity_reminder', 'event:uncertain');
        $this->assertSame('sent', $this->generic->sendEmail($this->user, $event->id));
        Mail::assertSentTimes(HealthUpdateReminderMail::class, 1);
        Mail::assertSentTimes(RoutineNotificationMail::class, 1);
    }

    public function test_tracking_failure_after_smtp_leaves_a_durable_non_retryable_attempt(): void
    {
        $this->legacyStore->beforeUpdate = static function (array $changes): void {
            if (isset($changes['email_sent_at'])) {
                throw new RuntimeException('Simulated post-transport tracking failure.');
            }
        };
        try {
            $this->legacy->processDueReminders();
            $this->fail('Tracking failure must propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated post-transport tracking failure.', $exception->getMessage());
        }
        $this->legacyStore->beforeUpdate = null;
        $this->travel(16)->minutes();
        $this->legacy->processDueReminders();
        $this->assertSame(1, $this->mail->attempts);
        $this->assertNull($this->shared->legacyDeliveries[1]->email_sent_at);
        Mail::assertSentTimes(HealthUpdateReminderMail::class, 1);
    }

    #[DataProvider('preparationChanges')]
    public function test_changes_and_abandoned_leases_during_preparation_stop_before_smtp(string $change): void
    {
        $this->legacy->beforePreparation = function () use ($change): void {
            match ($change) {
                'opt_out' => $this->user->health_update_reminders_enabled = false,
                'unverified' => $this->user->email_verified_at = null,
                'recipient' => $this->user->email = 'changed@example.test',
                'new_record' => $this->healthRecord(2, $this->user, now()),
                'interval' => $this->user->health_update_reminder_interval_days = 14,
                'lease' => $this->travel(15)->minutes(),
                'midnight' => $this->travelTo(now()->setTime(16, 0)),
            };
        };
        $this->legacy->processDueReminders();
        $expected = in_array($change, ['lease', 'midnight'], true) ? 'transport_uncertain' : 'cancelled_before_transport';
        $this->assertSame($expected, $this->shared->legacyDeliveries[1]->email_last_error);
        Mail::assertNothingOutgoing();
    }

    public static function preparationChanges(): array
    {
        return array_map(fn ($change) => [$change], ['opt_out', 'unverified', 'recipient', 'new_record', 'interval', 'lease', 'midnight']);
    }

    public function test_prior_attempts_do_not_reserve_future_malaysia_days_indefinitely(): void
    {
        $this->mail->failAfterSend = true;
        $this->legacy->processDueReminders();
        $this->travelTo(now()->setTime(15, 59, 59));
        $this->assertTrue($this->shared->emailSlotTaken($this->user, '2026-11-01'));
        $this->travel(1)->second();
        $this->assertFalse($this->shared->emailSlotTaken($this->user, '2026-11-02'));
        $this->legacy->processDueReminders();
        $this->assertSame(1, $this->mail->attempts);
    }

    public function test_existing_interval_timing_and_read_only_due_listing_are_preserved(): void
    {
        $this->assertCount(1, $this->legacy->dueReminders());
        $this->assertSame(1, $this->legacy->dueReminders()[0]['cycle']);
        $this->assertCount(0, $this->shared->legacyDeliveries);
        $this->user->health_update_reminder_interval_days = 14;
        $this->assertCount(0, $this->legacy->dueReminders());
        $this->user->health_update_reminder_interval_days = 30;
        $this->assertCount(0, $this->legacy->dueReminders());
        Mail::assertNothingOutgoing();
    }

    public function test_legacy_delivery_rejects_an_outer_transaction(): void
    {
        $this->shared->outerTransaction = true;
        $this->expectException(LogicException::class);
        $this->legacy->processDueReminders();
    }
}

class PreparationLegacyReminderService extends HealthUpdateReminderService
{
    public bool $failPreparation = false;

    public ?Closure $beforePreparation = null;

    protected function prepareEmail(): void
    {
        if ($this->beforePreparation !== null) {
            ($this->beforePreparation)();
        }
        if ($this->failPreparation) {
            throw new RuntimeException('Private preparation details.');
        }
        parent::prepareEmail();
    }
}

class GuardedLegacyEmailService extends EmailDeliveryService
{
    public int $attempts = 0;

    public bool $failAfterSend = false;

    public Closure $beforeSend;

    public function healthUpdateReminder(User $user): void
    {
        ($this->beforeSend)();
        $this->attempts++;
        parent::healthUpdateReminder($user);
        if ($this->failAfterSend) {
            throw new RuntimeException('Simulated acceptance then transport failure.');
        }
    }
}
