<?php

namespace Tests\Feature;

use App\Models\InAppNotification;
use App\Models\NotificationDelivery;
use App\Models\PredictionResult;
use App\Models\User;
use App\Services\AssessmentNotificationService;
use App\Services\NotificationDeliveryStore;
use App\Support\NotificationContent;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Mail;
use Mockery;
use RuntimeException;
use Tests\Support\DatabaseFreeNotificationTestCase;

class AssessmentNotificationRegressionTest extends DatabaseFreeNotificationTestCase
{
    private AssessmentNoticeUser $recipient;

    private PredictionResult $prediction;

    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->recipient = new AssessmentNoticeUser;
        $this->recipient->setDateFormat('Y-m-d H:i:s');
        $this->recipient->forceFill($this->user->getAttributes());
        $relation = Mockery::mock(HasMany::class);
        $relation->shouldReceive('firstOrCreate')->andReturnUsing(function (array $key, array $attributes): InAppNotification {
            $identifier = $key['deduplication_key'];
            if (isset($this->saved[$identifier])) {
                $notice = clone $this->saved[$identifier];
                $notice->wasRecentlyCreated = false;

                return $notice;
            }
            if (($attributes['prediction_result_id'] ?? null) !== null) {
                foreach ($this->saved as $existing) {
                    if ($existing->prediction_result_id === $attributes['prediction_result_id']) {
                        throw new RuntimeException('A prediction reference cannot be reused by another notice.');
                    }
                }
            }
            $notice = new InAppNotification;
            $notice->setDateFormat('Y-m-d H:i:s');
            $notice->forceFill(['id' => count($this->saved) + 1, 'user_id' => $this->recipient->id, ...$key, ...$attributes]);
            $notice->wasRecentlyCreated = true;
            $this->saved[$identifier] = clone $notice;

            return $notice;
        });
        $this->recipient->notices = $relation;
        $record = $this->healthRecord(1, $this->recipient, now());
        $this->prediction = new PredictionResult;
        $this->prediction->setDateFormat('Y-m-d H:i:s');
        $this->prediction->forceFill(['id' => 1, 'user_id' => 1, 'health_record_id' => 1, 'assessment_date' => now(),
            'predicted_outcome' => 1, 'probability_of_outcome_1' => 0.8, 'model_version' => 'v1']);
        $this->prediction->setRelation('user', $this->recipient);
        $this->prediction->setRelation('healthRecord', $record);
    }

    public function test_existing_assessment_notice_keeps_its_alert_decision_prediction_reference_and_deduplication(): void
    {
        $service = new AssessmentNotificationService;
        $this->assertTrue($service->assessmentCompleted($this->prediction, true, 0.5));
        $this->assertFalse($service->assessmentCompleted($this->prediction, true, 0.5));
        $this->assertCount(1, $this->saved);
        $notice = $this->saved['assessment-completed:1'];
        $this->assertSame(1, $notice->prediction_result_id);
        $this->assertTrue($notice->data['higher_estimated_likelihood']);
        $this->assertSame(0.5, $notice->data['threshold']);
        $this->assertStringContainsString('not a diagnosis', $notice->message);
        $this->assertSame(route('health-reports.index', ['start_date' => '2026-11-01', 'end_date' => '2026-11-01']), $notice->action_url);
        Mail::assertNothingOutgoing();
    }

    public function test_follow_up_persistence_keeps_the_existing_globally_unique_assessment_reference(): void
    {
        (new AssessmentNotificationService)->assessmentCompleted($this->prediction, true, 0.5);
        $delivery = new NotificationDelivery(['user_id' => 1, 'type' => 'assessment_follow_up',
            'deduplication_key' => 'prediction:1:follow-up', 'source_type' => 'prediction_result', 'source_id' => 1]);
        $delivery->id = 42;
        $content = new NotificationContent('Review your saved assessment', 'Review your information in CarePulse.', route('health-reports.index'));
        $store = new NotificationDeliveryStore;
        $first = $store->createInApp($this->recipient, $delivery, $content);
        $repeat = $store->createInApp($this->recipient, $delivery, $content);
        $this->assertSame($first->id, $repeat->id);
        $this->assertNull($first->prediction_result_id);
        $this->assertSame(1, $this->saved['assessment-completed:1']->prediction_result_id);
        $this->assertSame(['notification_delivery_id' => 42], $first->data);
        $this->assertCount(2, $this->saved);
        Mail::assertNothingOutgoing();
    }

    public function test_existing_health_update_notice_stays_independent_of_assessment_and_new_flags(): void
    {
        $service = new AssessmentNotificationService;
        $service->assessmentCompleted($this->prediction, false, 0.5);
        $record = $this->prediction->healthRecord;
        $this->assertTrue($service->reminder($this->recipient, $record, 2, 7));
        $this->assertFalse($service->reminder($this->recipient, $record, 2, 7));
        $notice = $this->saved['health-update-reminder:1:7:2'];
        $this->assertSame('Health update reminder', $notice->title);
        $this->assertSame(route('health-records.create'), $notice->action_url);
        $this->assertNull($notice->prediction_result_id);
        $this->assertFalse($this->saved['assessment-completed:1']->data['higher_estimated_likelihood']);
        $this->assertFalse(config('notifications.routine_delivery_enabled'));
        $this->assertCount(2, $this->saved);
        Mail::assertNothingOutgoing();
    }
}

class AssessmentNoticeUser extends User
{
    public HasMany $notices;

    public function inAppNotifications(): HasMany
    {
        return $this->notices;
    }
}
