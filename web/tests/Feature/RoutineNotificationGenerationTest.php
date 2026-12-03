<?php

namespace Tests\Feature;

use App\Mail\RoutineNotificationMail;
use App\Models\EducationalArticle;
use App\Models\HealthRecord;
use App\Models\PredictionResult;
use App\Models\User;
use App\Services\CdcAssessment;
use App\Services\CdcLifestyleAssessment;
use App\Services\NotificationDeliveryService;
use App\Services\RoutineNotificationGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\InMemoryNotificationDeliveryStore;
use Tests\TestCase;

class RoutineNotificationGenerationTest extends TestCase
{
    private InMemoryNotificationDeliveryStore $store;

    private NotificationDeliveryService $delivery;

    private RoutineNotificationGenerator $generator;

    private User $user;

    private bool $mailAllowed = false;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->app['db']->extend('sqlite', static fn () => throw new RuntimeException('SQL is disabled in generation tests.'));
        $resolver = Mockery::mock(DatabaseManager::class);
        $resolver->shouldNotReceive('connection');
        Model::setConnectionResolver($resolver);
        $this->travelTo(CarbonImmutable::parse('2026-11-01 00:30:00', 'UTC')); // 08:30 Malaysia.
        $this->store = new InMemoryNotificationDeliveryStore;
        $this->delivery = new NotificationDeliveryService($this->store);
        $this->generator = new RoutineNotificationGenerator($this->store, $this->delivery);
        $this->user = new User;
        $this->user->setDateFormat('Y-m-d H:i:s');
        $this->user->forceFill([
            'id' => 1, 'role' => 'user', 'is_active' => true, 'email' => 'routine@example.test', 'email_verified_at' => now(),
            'daily_activity_reminders_enabled' => true, 'daily_activity_reminder_time' => '08:30',
            'daily_activity_reminders_enabled_at' => '2026-09-01 00:00:00',
            'monthly_summaries_enabled' => true, 'monthly_summaries_enabled_at' => '2026-09-01 00:00:00',
            'education_notifications_enabled' => true, 'education_notifications_enabled_at' => '2026-09-01 00:00:00',
            'assessment_followups_enabled' => true, 'assessment_followups_enabled_at' => '2026-09-01 00:00:00',
            'food_pattern' => 'vegetarian', 'movement_interest' => 'walking',
        ]);
        $this->store->users[1] = $this->user;
    }

    protected function tearDown(): void
    {
        try {
            if (! $this->mailAllowed) {
                Mail::assertNothingOutgoing();
            }
            Notification::assertNothingSent();
            Http::assertNothingSent();
            $this->assertSame([], $this->app['db']->getConnections());
        } finally {
            Model::setConnectionResolver($this->app['db']);
            parent::tearDown();
        }
    }

    public function test_all_generators_are_inactive_without_any_persistence_access(): void
    {
        $this->assertFalse(config('notifications.routine_delivery_enabled'));
        $this->assertFalse(config('notifications.routine_email_enabled'));
        foreach (['daily', 'monthly', 'followUps', 'education'] as $method) {
            $this->assertSame([], $this->generator->$method($this->user));
        }
        $this->assertSame(0, $this->store->operations);
    }

    public function test_daily_waits_until_the_selected_local_time_and_deduplicates_time_changes(): void
    {
        $this->enable();
        $this->travel(-1)->second();
        $this->assertSame([], $this->generator->daily($this->user));
        $this->travel(1)->second();
        $first = $this->generator->daily($this->user)[0];
        $this->assertSame('day:2026-11-01', $first->deduplication_key);
        $this->user->daily_activity_reminder_time = '09:00';
        $this->assertSame([], $this->generator->daily($this->user));
        $this->travel(30)->minutes();
        $this->assertSame($first->id, $this->generator->daily($this->user)[0]->id);
        $this->user->daily_activity_reminder_time = '07:00';
        $this->assertSame($first->id, $this->generator->daily($this->user)[0]->id);
        $this->assertCount(1, $this->store->notifications);
        $this->assertSame(route('home'), $this->notice($first)->action_url);
        $this->assertStringNotContainsString('walking', $this->notice($first)->message);
    }

    public function test_daily_uses_malaysia_midnight_and_never_backfills_a_missed_activation_time(): void
    {
        $this->enable();
        $this->travelTo(CarbonImmutable::parse('2026-11-01 15:59:59', 'UTC'));
        $this->user->daily_activity_reminder_time = '00:00';
        $old = $this->generator->daily($this->user)[0];
        $this->travel(1)->second();
        $new = $this->generator->daily($this->user)[0];
        $this->assertSame('day:2026-11-02', $new->deduplication_key);
        $this->assertNotSame($old->id, $new->id);
        $this->user->daily_activity_reminders_enabled_at = now()->addSecond();
        $this->assertSame([], $this->generator->daily($this->user));
        $this->travel(1)->hour();
        $this->assertSame([], $this->generator->daily($this->user));
    }

    public function test_daily_fails_closed_for_a_missing_activation_or_invalid_saved_time(): void
    {
        $this->enable();
        $this->user->daily_activity_reminders_enabled_at = null;
        $this->assertSame([], $this->generator->daily($this->user));
        $this->user->daily_activity_reminders_enabled_at = now()->subDay();
        foreach ([null, '24:00', 'aa:bb'] as $time) {
            $this->user->daily_activity_reminder_time = $time;
            $this->assertSame([], $this->generator->daily($this->user));
        }
    }

    #[DataProvider('generatorPreferences')]
    public function test_generators_recheck_disabled_missing_and_future_consent_on_the_locked_user(string $method, string $preference): void
    {
        $this->enable();
        $stale = clone $this->user;
        $this->user->setAttribute($preference, false);
        $this->assertSame([], $this->generator->$method($stale));
        $this->user->setAttribute($preference, true);
        $this->user->setAttribute($preference.'_at', null);
        $this->assertSame([], $this->generator->$method($stale));
        $this->user->setAttribute($preference.'_at', now()->addDay());
        $this->assertSame([], $this->generator->$method($stale));
        $this->assertCount(0, $this->store->deliveries);
    }

    public static function generatorPreferences(): array
    {
        return [
            ['daily', 'daily_activity_reminders_enabled'], ['monthly', 'monthly_summaries_enabled'],
            ['followUps', 'assessment_followups_enabled'], ['education', 'education_notifications_enabled'],
        ];
    }

    public function test_unverified_users_and_all_administrator_roles_are_excluded_from_every_generator(): void
    {
        $this->enable();
        foreach (['daily', 'monthly', 'followUps', 'education'] as $method) {
            $this->user->email_verified_at = null;
            $this->assertSame([], $this->generator->$method($this->user));
            $this->user->email_verified_at = now();
            $this->user->is_active = false;
            $this->assertSame([], $this->generator->$method($this->user));
            $this->user->is_active = true;
            foreach ([User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN] as $role) {
                $this->user->role = $role;
                $this->assertSame([], $this->generator->$method($this->user));
            }
            $this->user->role = User::ROLE_USER;
        }
    }

    public function test_monthly_summary_uses_previous_completed_local_month_and_owned_records_only(): void
    {
        $this->enable();
        $this->record(1, 1, '2026-09-30 16:00:00'); // October start inclusive.
        $this->record(2, 1, '2026-10-31 15:59:59');
        $this->record(3, 1, '2026-10-31 16:00:00'); // November start excluded.
        $this->record(4, 1, '2026-09-30 15:59:59');
        $this->record(5, 2, '2026-10-15 00:00:00');
        $this->prediction(1, 1, 1, '2026-10-01 00:00:00');
        $this->prediction(2, 2, 2, '2026-10-15 00:00:00'); // Foreign prediction on own record.
        $delivery = $this->generator->monthly($this->user)[0];
        $notice = $this->notice($delivery);
        $this->assertSame('month:2026-10', $delivery->deduplication_key);
        $this->assertStringContainsString('Take a moment to review your saved health information for October 2026.', $notice->message);
        $this->assertStringContainsString('Open CarePulse to see your available records and trends.', $notice->message);
        $this->assertSame(route('health-reports.index', ['start_date' => '2026-10-01', 'end_date' => '2026-10-31']), $notice->action_url);
        $this->assertSame($delivery->id, $this->generator->monthly($this->user)[0]->id);
        $this->assertCount(1, $this->store->notifications);
    }

    public function test_monthly_handles_zero_and_single_records_without_inventing_trends(): void
    {
        $this->enable();
        $empty = $this->generator->monthly($this->user)[0];
        $this->assertStringContainsString('Take a moment to review your saved health information for October 2026.', $this->notice($empty)->message);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC'));
        $this->record(1, 1, '2026-11-15 00:00:00');
        $single = $this->generator->monthly($this->user)[0];
        $this->assertNotSame($empty->id, $single->id);
        $this->assertStringContainsString('Take a moment to review your saved health information for November 2026.', $this->notice($single)->message);
    }

    public function test_monthly_requires_a_full_month_of_consent_and_handles_year_rollover(): void
    {
        $this->enable();
        $this->user->monthly_summaries_enabled_at = CarbonImmutable::parse('2026-10-01 00:00:01', 'Asia/Kuala_Lumpur');
        $this->assertSame([], $this->generator->monthly($this->user));
        $this->travelTo(CarbonImmutable::parse('2027-01-01 00:00:00', 'Asia/Kuala_Lumpur'));
        $this->assertSame('month:2026-12', $this->generator->monthly($this->user)[0]->deduplication_key);
    }

    public function test_monthly_leap_year_report_ends_on_february_29(): void
    {
        $this->enable();
        $this->travelTo(CarbonImmutable::parse('2028-02-29 16:00:00', 'UTC'));
        $delivery = $this->generator->monthly($this->user)[0];
        $this->assertSame('month:2028-02', $delivery->deduplication_key);
        $this->assertSame(route('health-reports.index', ['start_date' => '2028-02-01', 'end_date' => '2028-02-29']), $this->notice($delivery)->action_url);
    }

    public function test_daily_opt_out_and_reenable_do_not_repeat_an_existing_day(): void
    {
        $this->enable();
        $first = $this->generator->daily($this->user)[0];
        $this->user->daily_activity_reminders_enabled = false;
        $this->assertSame([], $this->generator->daily($this->user));
        $this->user->daily_activity_reminders_enabled = true;
        $this->user->daily_activity_reminders_enabled_at = now();
        $this->assertSame($first->id, $this->generator->daily($this->user)[0]->id);
        $this->assertCount(1, $this->store->notifications);
    }

    public function test_monthly_complete_records_do_not_claim_a_clinical_trend(): void
    {
        $this->enable();
        foreach ([1, 2] as $id) {
            $this->record($id, 1, '2026-10-15 00:00:00')->forceFill([
                'pregnancies' => 0, 'glucose' => 90, 'blood_pressure' => 70, 'skin_thickness' => 20,
                'insulin' => 80, 'bmi' => 22, 'diabetes_pedigree_function' => 0.5, 'age' => 30,
            ]);
        }
        $notice = $this->notice($this->generator->monthly($this->user)[0]);
        $this->assertStringContainsString('Take a moment to review your saved health information for October 2026.', $notice->message);
        $this->assertStringNotContainsString('90', $notice->message);
    }

    public function test_follow_up_uses_saved_current_model_output_after_seven_days_without_an_alert_notice(): void
    {
        $this->enable();
        $this->record(1, 1, '2026-10-25 00:30:00');
        $prediction = $this->prediction(1, 1, 1, '2026-10-25 00:30:00');
        $prediction->probability_of_outcome_1 = 0.01; // No threshold calculation in generation.
        $prediction->model_name = CdcAssessment::MODEL;
        $this->travel(-1)->second();
        $this->assertSame([], $this->generator->followUps($this->user));
        $this->travel(1)->second();
        $delivery = $this->generator->followUps($this->user)[0];
        $this->assertSame('prediction:1:follow-up', $delivery->deduplication_key);
        $this->assertNull($this->notice($delivery)->prediction_result_id);
        $this->assertSame('pending', $delivery->email_state);
        $delivery->email_state = 'in_app_only';
        $this->store->save($delivery);
        $this->mailAllowed = true;
        $this->assertSame('sent', $this->sendFakeEmail($delivery));
        Mail::assertSent(RoutineNotificationMail::class);
        $this->assertSame('sent', $this->store->deliveries[$delivery->id]->email_state);
        $this->assertSame($delivery->id, $this->generator->followUps($this->user)[0]->id);
        $this->assertStringContainsString('scheduled CarePulse check-in', $this->notice($delivery)->message);
        $this->assertSame(route('health-reports.index', ['start_date' => '2026-10-25', 'end_date' => '2026-10-25']), $this->notice($delivery)->action_url);
    }

    #[DataProvider('ineligibleFollowUps')]
    public function test_follow_up_rejects_unqualified_old_unowned_or_removed_sources(string $condition): void
    {
        $this->enable();
        $record = $this->record(1, 1, '2026-10-25 00:30:00');
        $prediction = $this->prediction(1, 1, 1, '2026-10-25 00:30:00');
        match ($condition) {
            'lower_outcome' => $prediction->predicted_outcome = 0,
            'unsupported_model' => $prediction->model_name = 'legacy_pima',
            'unowned_prediction' => $prediction->user_id = 2,
            'unowned_record' => $record->user_id = 2,
            'missing_record' => $this->store->records = [],
            'missing_prediction' => $this->store->predictions = [],
            'before_consent' => $this->user->assessment_followups_enabled_at = now()->subDay(),
            'demo' => $prediction->model_version = 'v1-demo',
            'too_old' => $this->travel(7)->days(),
        };
        $this->assertSame([], $this->generator->followUps($this->user));
        $this->assertCount(0, $this->store->notifications);
    }

    public function test_cdc_assessment_is_followed_up_without_alert_presentation_state(): void
    {
        $this->enable();
        $this->record(1, 1, '2026-10-25 00:30:00');
        $prediction = $this->prediction(1, 1, 1, '2026-10-25 00:30:00');
        $prediction->model_name = CdcLifestyleAssessment::MODEL;

        $this->assertCount(1, $this->generator->followUps($this->user));
        $this->assertCount(1, $this->store->notifications);
    }

    public static function ineligibleFollowUps(): array
    {
        return array_map(fn ($condition) => [$condition], ['lower_outcome', 'unsupported_model',
            'unowned_prediction', 'unowned_record', 'missing_record', 'missing_prediction', 'before_consent', 'demo', 'too_old']);
    }

    public function test_education_reuses_matching_publications_and_deduplicates_each_publication_event(): void
    {
        $this->enable();
        $article = $this->article(1, 'diet', 'vegetarian', now()->subHour());
        $this->article(2, 'activity', 'cycling', now()->subHour());
        $this->article(3, 'activity', null, null);
        $this->article(4, 'activity', null, now()->addHour());
        $this->article(5, 'activity', null, now()->subDays(8));
        $first = $this->generator->education($this->user);
        $this->assertCount(1, $first);
        $this->assertSame(route('education.show', ['article' => 1]), $this->notice($first[0])->action_url);
        $this->assertSame($first[0]->id, $this->generator->education($this->user)[0]->id);
        $article->published_at = null;
        $this->assertSame([], $this->generator->education($this->user));
        $article->published_at = now();
        $republished = $this->generator->education($this->user)[0];
        $this->assertNotSame($first[0]->id, $republished->id);
        $this->assertSame($republished->id, $this->generator->education($this->user)[0]->id);
        $this->assertSame('cancelled', $this->sendFakeEmail($first[0]));
    }

    public function test_education_does_not_backfill_publications_before_consent(): void
    {
        $this->enable();
        $this->article(1, 'diet', null, now()->subHour());
        $this->user->education_notifications_enabled_at = now();
        $this->assertSame([], $this->generator->education($this->user));
        $this->store->articles[1]->published_at = now();
        $this->assertCount(1, $this->generator->education($this->user));
    }

    public function test_education_uses_preference_groups_and_does_not_treat_restrictions_as_positive_matches(): void
    {
        $this->enable();
        $matchingFood = $this->article(1, null, null, now()->subHour(), ['food_pattern' => ['vegetarian']]);
        $this->article(2, null, null, now()->subHour(), ['movement_interest' => ['walking']]);
        $this->article(3, null, null, now()->subHour(), ['dietary_restrictions' => ['vegetarian']]);
        $this->article(4, null, null, now()->subHour(), ['food_pattern' => ['vegan']]);

        $deliveries = $this->generator->education($this->user);

        $this->assertCount(2, $deliveries);
        $this->assertSame([1, 2], array_map(fn ($delivery) => $delivery->source_id, $deliveries));
        $this->assertSame(route('education.show', ['article' => 1]), $this->notice($deliveries[0])->action_url);
        $this->assertNotNull($matchingFood);
    }

    public function test_education_publication_cutoff_excludes_older_events(): void
    {
        $this->enable();
        $cutoff = now()->subMinute();
        config(['notifications.education_delivery_not_before' => $cutoff->toIso8601String()]);
        $this->article(1, 'diet', null, $cutoff->copy()->subSecond());
        $this->article(2, 'diet', null, $cutoff->copy()->addSecond());

        $deliveries = $this->generator->education($this->user);

        $this->assertCount(1, $deliveries);
        $this->assertSame('article:2:published:'.$cutoff->copy()->addSecond()->utc()->format('YmdHis_u'), $deliveries[0]->deduplication_key);
    }

    #[DataProvider('educationRemoval')]
    public function test_education_eligibility_is_rechecked_before_email_without_sending(string $change): void
    {
        $this->enable();
        $article = $this->article(1, 'activity', 'walking', now()->subHour());
        $delivery = $this->generator->education($this->user)[0];
        match ($change) {
            'delete' => $this->store->articles = [],
            'unpublish' => $article->published_at = null,
            'preference' => $this->user->movement_interest = 'swimming',
            'opt_out' => $this->user->education_notifications_enabled = false,
        };
        $this->assertSame('cancelled', $this->sendFakeEmail($delivery));
    }

    public static function educationRemoval(): array
    {
        return [['delete'], ['unpublish'], ['preference'], ['opt_out']];
    }

    private function enable(): void
    {
        // In-process test configuration only. The committed activation flags remain false.
        config([
            'notifications.routine_delivery_enabled' => true,
            'notifications.education_delivery_not_before' => now()->subDays(30)->toIso8601String(),
        ]);
    }

    private function sendFakeEmail($delivery): string
    {
        config(['notifications.routine_email_enabled' => true]);

        return $this->delivery->sendEmail($this->user, $delivery->id);
    }

    private function notice($delivery)
    {
        return $this->store->notifications[$delivery->user_id.':'.$delivery->inAppKey()];
    }

    private function record(int $id, int $userId, string $date): HealthRecord
    {
        $record = new HealthRecord;
        $record->setDateFormat('Y-m-d H:i:s');
        $record->forceFill(['id' => $id, 'user_id' => $userId, 'assessment_date' => $date]);
        $this->store->records[$id] = $record;

        return $record;
    }

    private function prediction(int $id, int $userId, int $recordId, string $date): PredictionResult
    {
        $prediction = new PredictionResult;
        $prediction->setDateFormat('Y-m-d H:i:s');
        $prediction->forceFill(['id' => $id, 'user_id' => $userId, 'health_record_id' => $recordId,
            'assessment_date' => $date, 'model_name' => CdcAssessment::MODEL,
            'predicted_outcome' => 1, 'model_version' => 'v1']);
        $this->store->predictions[$id] = $prediction;

        return $prediction;
    }

    private function article(int $id, ?string $category, ?string $preference, $publishedAt, ?array $articlePreferences = null): EducationalArticle
    {
        $article = new EducationalArticle;
        $article->setDateFormat('Y-m-d H:i:s');
        $article->forceFill([
            'id' => $id, 'category' => $category, 'target_preference' => $preference, 'published_at' => $publishedAt,
            'article_preferences' => $articlePreferences,
        ]);
        $this->store->articles[$id] = $article;

        return $article;
    }
}
