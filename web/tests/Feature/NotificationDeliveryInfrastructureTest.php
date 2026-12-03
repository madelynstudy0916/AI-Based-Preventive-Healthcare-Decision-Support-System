<?php

namespace Tests\Feature;

use App\Mail\RoutineNotificationMail;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\NotificationDeliveryService;
use App\Support\NotificationContent;
use Closure;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Testing\Fakes\MailFake;
use InvalidArgumentException;
use LogicException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\InMemoryNotificationDeliveryStore;
use Tests\TestCase;

class NotificationDeliveryInfrastructureTest extends TestCase
{
    private InMemoryNotificationDeliveryStore $store;

    private PreparationTestDeliveryService $service;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->app['db']->extend('sqlite', static fn () => throw new RuntimeException('SQL is disabled in infrastructure tests.'));
        $resolver = Mockery::mock(DatabaseManager::class);
        $resolver->shouldNotReceive('connection');
        Model::setConnectionResolver($resolver);
        $this->travelTo(Carbon::parse('2026-10-31 16:30:00', 'UTC'));
        $this->store = new InMemoryNotificationDeliveryStore;
        $this->service = new PreparationTestDeliveryService($this->store);
        $this->user = $this->user(1);
    }

    protected function tearDown(): void
    {
        try {
            Http::assertNothingSent();
            Notification::assertNothingSent();
            $this->assertSame([], $this->app['db']->getConnections());
        } finally {
            Model::setConnectionResolver($this->app['db']);
            parent::tearDown();
        }
    }

    public function test_infrastructure_is_inactive_by_default_without_database_or_mail_access(): void
    {
        $this->assertFalse(config('notifications.routine_delivery_enabled'));
        $this->assertFalse(config('notifications.routine_email_enabled'));
        $this->assertNull($this->service->create($this->user, 'daily_activity_reminder', 'day:2026-11-01'));
        $this->assertSame('disabled', $this->service->sendEmail($this->user, 1));
        $this->assertSame(0, $this->store->operations);
        Mail::assertNothingOutgoing();
    }

    public function test_stable_keys_deduplicate_and_separate_notification_types_and_users(): void
    {
        $this->enable();
        $first = $this->service->create($this->user, 'daily_activity_reminder', 'event:1');
        $repeat = $this->service->create($this->user, 'daily_activity_reminder', 'event:1');
        $monthly = $this->service->create($this->user, 'monthly_health_summary', 'event:1');
        $other = $this->service->create($this->user(2), 'daily_activity_reminder', 'event:1');

        $this->assertSame($first->id, $repeat->id);
        $this->assertNotSame($first->id, $monthly->id);
        $this->assertNotSame($first->inAppKey(), $monthly->inAppKey());
        $this->assertNotSame($first->user_id, $other->user_id);
        $this->assertCount(3, $this->store->deliveries);
        $this->assertCount(3, $this->store->notifications);
        $this->assertSame('created', $repeat->in_app_state);
        $this->assertNull($first->prediction_result_id);
        Mail::assertNothingOutgoing();
    }

    public function test_in_app_and_email_activation_are_independent_gates(): void
    {
        config(['notifications.routine_delivery_enabled' => true]);
        $delivery = $this->create();
        $this->assertSame('created', $delivery->in_app_state);
        $this->assertSame('disabled', $this->service->sendEmail($this->user, $delivery->id));
        $this->assertSame('pending', $this->store->deliveries[$delivery->id]->email_state);
        $this->assertSame(0, $this->store->deliveries[$delivery->id]->email_attempts);
        Mail::assertNothingOutgoing();
    }

    #[DataProvider('preferences')]
    public function test_disabled_preferences_are_rechecked_on_the_fresh_user(string $type, string $preference): void
    {
        $this->enable();
        $stale = clone $this->user;
        $this->store->users[1]->setAttribute($preference, false);
        $this->assertNull($this->service->create($stale, $type, 'event:1'));
        $this->assertCount(0, $this->store->deliveries);
        Mail::assertNothingOutgoing();
    }

    public static function preferences(): array
    {
        return [
            ['daily_activity_reminder', 'daily_activity_reminders_enabled'],
            ['monthly_health_summary', 'monthly_summaries_enabled'],
            ['education_update', 'education_notifications_enabled'],
        ];
    }

    public function test_unverified_users_and_administrators_are_ineligible(): void
    {
        $this->enable();
        $this->user->email_verified_at = null;
        $this->assertNull($this->service->create($this->user, 'daily_activity_reminder', 'event:1'));
        $this->user->email_verified_at = now();
        $this->user->role = 'admin';
        $this->assertNull($this->service->create($this->user, 'daily_activity_reminder', 'event:1'));
        $this->assertCount(0, $this->store->deliveries);
    }

    #[DataProvider('invalidEvents')]
    public function test_invalid_events_are_rejected_before_persistence(string $type, string $key, ?string $sourceType, ?int $sourceId): void
    {
        $this->enable();
        $this->expectException(InvalidArgumentException::class);
        $this->service->create($this->user, $type, $key, $sourceType, $sourceId);
    }

    public static function invalidEvents(): array
    {
        return [
            ['assessment_completed', 'event:1', null, null],
            ['daily_activity_reminder', '', null, null],
            ['daily_activity_reminder', str_repeat('x', 191), null, null],
            ['daily_activity_reminder', 'email@example.test', null, null],
            ['education_update', 'article:1', 'educational_article', null],
            ['education_update', 'article:1', 'users', 1],
            ['education_update', 'article:1', 'educational_article', 0],
        ];
    }

    public function test_unavailable_or_unowned_sources_are_not_notified_and_keys_cannot_change_source(): void
    {
        $this->enable();
        $this->assertNull($this->service->create($this->user, 'education_update', 'article:1', 'educational_article', 1));
        $this->store->allowedSources = ['1:health_record:1', '1:health_record:2'];
        $this->service->create($this->user, 'monthly_health_summary', 'month:2026-10', 'health_record', 1);
        $this->expectException(InvalidArgumentException::class);
        $this->service->create($this->user, 'monthly_health_summary', 'month:2026-10', 'health_record', 2);
    }

    public function test_another_user_cannot_send_someone_elses_delivery(): void
    {
        $this->enable();
        $delivery = $this->create();
        $this->expectException(ModelNotFoundException::class);
        $this->service->sendEmail($this->user(2), $delivery->id);
    }

    public function test_successful_email_is_sent_once_outside_transactions_and_reserves_the_malaysia_day(): void
    {
        $this->enable();
        $delivery = $this->create();
        $this->service->beforePreparation = function (): void {
            $this->assertFalse($this->store->inTransaction());
        };
        $this->assertSame('sent', $this->service->sendEmail($this->user, $delivery->id));
        $this->assertSame('sent', $this->service->sendEmail($this->user, $delivery->id));
        $stored = $this->store->deliveries[$delivery->id];
        $this->assertSame(1, $stored->email_attempts);
        $this->assertSame('2026-11-01', $stored->email_slot_date->format('Y-m-d'));
        $this->assertNotNull($stored->email_sent_at);
        Mail::assertSentTimes(RoutineNotificationMail::class, 1);
        Mail::assertSent(RoutineNotificationMail::class, fn ($mail) => $mail->hasTo($this->user->email));
        $this->assertStringNotContainsString('probability', (new RoutineNotificationMail(route('notifications.index')))->render());
    }

    public function test_distinct_types_and_legacy_reminders_can_deliver_on_the_same_local_day(): void
    {
        $this->enable();
        $first = $this->create();
        $this->assertSame('sent', $this->service->sendEmail($this->user, $first->id));
        $second = $this->service->create($this->user, 'monthly_health_summary', 'month:2026-10');
        $this->assertSame('sent', $this->service->sendEmail($this->user, $second->id));
        $this->assertSame(1, $this->store->deliveries[$second->id]->email_attempts);

        $other = $this->user(2);
        $legacyBlocked = $this->service->create($other, 'education_update', 'article:1');
        $this->store->legacyEmailDates = ['2:2026-11-01'];
        $this->assertSame('sent', $this->service->sendEmail($other, $legacyBlocked->id));
        Mail::assertSentTimes(RoutineNotificationMail::class, 3);
    }

    public function test_preparation_failures_have_backoff_and_a_hard_three_attempt_limit(): void
    {
        $this->enable();
        $delivery = $this->create();
        $this->service->failPreparation = true;
        $this->assertSame('retryable', $this->service->sendEmail($this->user, $delivery->id));
        $this->assertSame('deferred', $this->service->sendEmail($this->user, $delivery->id));
        $this->travel(5)->minutes();
        $this->assertSame('retryable', $this->service->sendEmail($this->user, $delivery->id));
        $this->travel(30)->minutes();
        $this->assertSame('failed', $this->service->sendEmail($this->user, $delivery->id));
        $this->travel(2)->days();
        $this->assertSame('failed', $this->service->sendEmail($this->user, $delivery->id));
        $stored = $this->store->deliveries[$delivery->id];
        $this->assertSame(3, $stored->email_attempts);
        $this->assertSame('preparation_failed', $stored->failure_code);
        $this->assertNull($stored->next_attempt_at);
        $this->assertNull($stored->email_slot_date);
        $this->assertStringNotContainsString('PRIVATE_ERROR_DETAILS', json_encode($stored->getAttributes()));
        Mail::assertNothingOutgoing();
    }

    public function test_a_safe_retry_succeeds_without_another_in_app_notification(): void
    {
        $this->enable();
        $delivery = $this->create();
        $this->service->failPreparation = true;
        $this->assertSame('retryable', $this->service->sendEmail($this->user, $delivery->id));
        $this->travel(5)->minutes();
        $this->service->failPreparation = false;
        $this->assertSame('sent', $this->service->sendEmail($this->user, $delivery->id));
        $this->assertSame(2, $this->store->deliveries[$delivery->id]->email_attempts);
        $this->assertCount(1, $this->store->notifications);
        Mail::assertSentTimes(RoutineNotificationMail::class, 1);
    }

    public function test_preparation_failure_does_not_block_another_type_or_its_safe_retry(): void
    {
        $this->enable();
        $first = $this->create();
        $this->service->failPreparation = true;
        $this->assertSame('retryable', $this->service->sendEmail($this->user, $first->id));
        $this->assertNull($this->store->deliveries[$first->id]->email_slot_date);

        $this->service->failPreparation = false;
        $second = $this->service->create($this->user, 'monthly_health_summary', 'month:2026-10');
        $this->assertSame('sent', $this->service->sendEmail($this->user, $second->id));
        $this->travel(5)->minutes();
        $this->assertSame('sent', $this->service->sendEmail($this->user, $first->id));
        $this->assertSame(2, $this->store->deliveries[$first->id]->email_attempts);
        Mail::assertSentTimes(RoutineNotificationMail::class, 2);
    }

    #[DataProvider('abandonedStates')]
    public function test_abandoned_pending_and_retryable_events_expire_without_transport(string $state): void
    {
        $this->enable();
        $delivery = $this->create();
        $delivery->fill(['email_state' => $state, 'next_attempt_at' => now()->addDays(2)]);
        $this->store->save($delivery);
        $this->travel(24)->hours();

        $this->assertSame('expired', $this->service->sendEmail($this->user, $delivery->id));
        $this->travel(2)->days();
        $this->assertSame('expired', $this->service->sendEmail($this->user, $delivery->id));
        $stored = $this->store->deliveries[$delivery->id];
        $this->assertSame('event_expired', $stored->failure_code);
        $this->assertSame(0, $stored->email_attempts);
        $this->assertNull($stored->next_attempt_at);
        $this->assertNull($stored->email_slot_date);
        Mail::assertNothingOutgoing();
    }

    public static function abandonedStates(): array
    {
        return [['pending'], ['retryable']];
    }

    public function test_an_event_just_before_its_lifetime_boundary_can_still_send(): void
    {
        $this->enable();
        $delivery = $this->service->create($this->user, 'daily_activity_reminder', 'event:lifetime');
        $this->travel(24 * 60 * 60 - 1)->seconds();
        $this->assertSame('sent', $this->service->sendEmail($this->user, $delivery->id));
        Mail::assertSentTimes(RoutineNotificationMail::class, 1);
    }

    public function test_a_reservation_that_crosses_malaysia_midnight_cannot_send_using_yesterdays_slot(): void
    {
        $this->enable();
        $this->travelTo(Carbon::parse('2026-11-01 15:59:59', 'UTC'));
        $delivery = $this->create();
        $this->service->beforePreparation = fn () => $this->travel(1)->seconds();

        $this->assertSame('uncertain', $this->service->sendEmail($this->user, $delivery->id));
        $this->assertSame('2026-11-01', $this->store->deliveries[$delivery->id]->email_slot_date->format('Y-m-d'));
        Mail::assertNothingOutgoing();

        $this->service->beforePreparation = null;
        $today = $this->service->create($this->user, 'daily_activity_reminder', 'day:2026-11-02');
        $this->assertSame('sent', $this->service->sendEmail($this->user, $today->id));
        $this->assertSame('2026-11-02', $this->store->deliveries[$today->id]->email_slot_date->format('Y-m-d'));
        $this->assertSame('uncertain', $this->service->sendEmail($this->user, $delivery->id));
        Mail::assertSentTimes(RoutineNotificationMail::class, 1);
    }

    public function test_a_worker_that_takes_the_entire_lease_to_prepare_cannot_send_or_retry(): void
    {
        $this->enable();
        $delivery = $this->create();
        $this->service->beforePreparation = fn () => $this->travel(15)->minutes();
        $this->assertSame('uncertain', $this->service->sendEmail($this->user, $delivery->id));
        $this->assertSame('uncertain', $this->service->sendEmail($this->user, $delivery->id));
        $this->assertSame(1, $this->store->deliveries[$delivery->id]->email_attempts);
        $this->service->beforePreparation = null;
        $other = $this->service->create($this->user, 'monthly_health_summary', 'month:2026-10');
        $this->assertSame('sent', $this->service->sendEmail($this->user, $other->id));
        Mail::assertSentTimes(RoutineNotificationMail::class, 1);
    }

    public function test_disabling_email_during_preparation_cancels_and_releases_the_slot(): void
    {
        $this->enable();
        $delivery = $this->create();
        $this->service->beforePreparation = fn () => config(['notifications.routine_email_enabled' => false]);
        $this->assertSame('cancelled', $this->service->sendEmail($this->user, $delivery->id));
        $this->assertSame('delivery_disabled', $this->store->deliveries[$delivery->id]->failure_code);
        $this->assertNull($this->store->deliveries[$delivery->id]->email_slot_date);
        Mail::assertNothingOutgoing();
    }

    public function test_default_content_opens_the_centre_and_application_content_can_choose_a_destination(): void
    {
        $this->enable();
        $default = $this->service->create($this->user, 'daily_activity_reminder', 'event:default');
        $notice = $this->store->notifications['1:'.$default->inAppKey()];
        $this->assertSame(route('notifications.index'), $notice->action_url);
        $this->assertSame('Your CarePulse activity reminder', $notice->title);

        // Demonstrate the extension point without implementing a future notification type.
        $this->service->content = new NotificationContent('Review CarePulse', 'Sign in to review your information.', route('health-reports.index'));
        $custom = $this->service->create($this->user, 'monthly_health_summary', 'month:2026-10');
        $notice = $this->store->notifications['1:'.$custom->inAppKey()];
        $this->assertSame('Review CarePulse', $notice->title);
        $this->assertSame('Sign in to review your information.', $notice->message);
        $this->assertSame(route('health-reports.index'), $notice->action_url);
        $this->assertSame('sent', $this->service->sendEmail($this->user, $custom->id));
        Mail::assertSent(RoutineNotificationMail::class, fn ($mail) => $mail->notificationUrl === $notice->action_url);
    }

    public function test_transport_failure_is_uncertain_and_never_automatically_retried(): void
    {
        $this->enable();
        $delivery = $this->create();
        $transport = new class(new MailManager($this->app)) extends MailFake
        {
            public int $attempts = 0;

            public Closure $onSend;

            public function send($view, array $data = [], $callback = null): void
            {
                $this->attempts++;
                ($this->onSend)();
                throw new RuntimeException('PRIVATE_ERROR_DETAILS');
            }
        };
        $transport->onSend = function (): void {
            $this->assertFalse($this->store->inTransaction());
        };
        Mail::swap($transport);
        $this->assertSame('uncertain', $this->service->sendEmail($this->user, $delivery->id));
        $this->travel(2)->days();
        $this->assertSame('uncertain', $this->service->sendEmail($this->user, $delivery->id));
        $stored = $this->store->deliveries[$delivery->id];
        $this->assertSame(1, $stored->email_attempts);
        $this->assertSame('transport_uncertain', $stored->failure_code);
        $this->assertNotNull($stored->email_slot_date);
        $this->assertNull($stored->next_attempt_at);
        $this->assertStringNotContainsString('PRIVATE_ERROR_DETAILS', json_encode($stored->getAttributes()));
        $this->assertSame(1, $transport->attempts);
    }

    public function test_a_crash_after_reservation_is_not_reclaimed_for_resending(): void
    {
        $this->enable();
        $delivery = $this->create();
        $delivery->fill(['email_state' => 'sending', 'email_attempts' => 1, 'email_last_attempt_at' => now(), 'email_slot_date' => '2026-11-01']);
        $this->store->save($delivery);
        $this->assertSame('sending', $this->service->sendEmail($this->user, $delivery->id));
        $this->travel(16)->minutes();
        $this->assertSame('uncertain', $this->service->sendEmail($this->user, $delivery->id));
        $this->assertSame('interrupted', $this->store->deliveries[$delivery->id]->failure_code);
        Mail::assertNothingOutgoing();
    }

    #[DataProvider('eligibilityChanges')]
    public function test_eligibility_changes_during_preparation_cancel_before_transport(string $change): void
    {
        $this->enable();
        $this->store->allowedSources = ['1:health_record:1'];
        $delivery = $this->service->create($this->user, 'daily_activity_reminder', 'day:2026-11-01', 'health_record', 1);
        $this->service->beforePreparation = function () use ($change): void {
            match ($change) {
                'opt_out' => $this->user->daily_activity_reminders_enabled = false,
                'unverified' => $this->user->email_verified_at = null,
                'email' => $this->user->email = 'changed@example.test',
                'source' => $this->store->allowedSources = [],
            };
        };
        $this->assertSame('cancelled', $this->service->sendEmail($this->user, $delivery->id));
        $this->assertNull($this->store->deliveries[$delivery->id]->email_slot_date);
        Mail::assertNothingOutgoing();
    }

    public static function eligibilityChanges(): array
    {
        return [['opt_out'], ['unverified'], ['email'], ['source']];
    }

    public function test_state_changed_by_another_worker_is_preserved_after_preparation(): void
    {
        $this->enable();
        $delivery = $this->create();
        $this->service->beforePreparation = function () use ($delivery): void {
            $current = $this->store->find($this->user, $delivery->id);
            $current->email_state = 'uncertain';
            $this->store->save($current);
        };
        $this->assertSame('uncertain', $this->service->sendEmail($this->user, $delivery->id));
        $this->assertSame('uncertain', $this->store->deliveries[$delivery->id]->email_state);
        Mail::assertNothingOutgoing();
    }

    public function test_a_tracking_failure_after_transport_does_not_invoke_transport_again(): void
    {
        $this->enable();
        $delivery = $this->create();
        $this->store->beforeSave = static function (NotificationDelivery $row): void {
            if ($row->email_state === 'sent') {
                throw new RuntimeException('Simulated tracking failure.');
            }
        };
        try {
            $this->service->sendEmail($this->user, $delivery->id);
            $this->fail('Tracking failure must propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated tracking failure.', $exception->getMessage());
        }
        $this->assertSame('sending', $this->store->deliveries[$delivery->id]->email_state);
        $this->travel(16)->minutes();
        $this->assertSame('uncertain', $this->service->sendEmail($this->user, $delivery->id));
        Mail::assertSentTimes(RoutineNotificationMail::class, 1);
    }

    public function test_email_cannot_start_inside_an_outer_transaction(): void
    {
        $this->enable();
        $this->store->outerTransaction = true;
        $this->expectException(LogicException::class);
        $this->service->sendEmail($this->user, 1);
    }

    private function enable(): void
    {
        config(['notifications.routine_delivery_enabled' => true, 'notifications.routine_email_enabled' => true]);
    }

    private function create(): NotificationDelivery
    {
        return $this->service->create($this->user, 'daily_activity_reminder', 'day:2026-11-01');
    }

    private function user(int $id): User
    {
        $user = new User;
        $user->setDateFormat('Y-m-d H:i:s');
        $user->forceFill([
            'id' => $id, 'email' => 'user'.$id.'@example.test', 'email_verified_at' => now(), 'role' => 'user', 'is_active' => true,
            'daily_activity_reminders_enabled' => true, 'monthly_summaries_enabled' => true, 'education_notifications_enabled' => true,
            'daily_activity_reminders_enabled_at' => '2026-10-01 00:00:00', 'daily_activity_reminder_time' => '00:00',
            'monthly_summaries_enabled_at' => '2026-09-01 00:00:00', 'education_notifications_enabled_at' => '2026-10-01 00:00:00',
        ]);
        $this->store->users[$id] = $user;

        return $user;
    }
}

class PreparationTestDeliveryService extends NotificationDeliveryService
{
    public bool $failPreparation = false;

    public ?Closure $beforePreparation = null;

    public ?NotificationContent $content = null;

    protected function contentFor(NotificationDelivery $delivery): NotificationContent
    {
        return $this->content ?? parent::contentFor($delivery);
    }

    protected function prepareEmail(NotificationDelivery $delivery): RoutineNotificationMail
    {
        if ($this->beforePreparation !== null) {
            ($this->beforePreparation)();
        }
        if ($this->failPreparation) {
            throw new RuntimeException('PRIVATE_ERROR_DETAILS');
        }

        return parent::prepareEmail($delivery);
    }
}
