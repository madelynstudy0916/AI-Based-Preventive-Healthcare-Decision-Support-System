<?php

namespace Tests\Support;

use App\Models\HealthRecord;
use App\Models\User;
use App\Services\NotificationDeliveryService;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Mockery;
use RuntimeException;
use Tests\TestCase;

abstract class DatabaseFreeNotificationTestCase extends TestCase
{
    protected InMemoryNotificationDeliveryStore $shared;

    protected NotificationDeliveryService $generic;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->app['db']->extend('sqlite', static fn () => throw new RuntimeException('SQL is disabled in notification coordination tests.'));
        $resolver = Mockery::mock(DatabaseManager::class);
        $resolver->shouldNotReceive('connection');
        Model::setConnectionResolver($resolver);
        $this->travelTo(Carbon::parse('2026-11-01 00:30:00', 'UTC'));
        $this->shared = new InMemoryNotificationDeliveryStore;
        $this->generic = new NotificationDeliveryService($this->shared);
        $this->user = $this->notificationUser(1);
    }

    protected function tearDown(): void
    {
        if ($this->app === null) {
            parent::tearDown();

            return;
        }

        try {
            Http::assertNothingSent();
            Notification::assertNothingSent();
            $this->assertSame([], $this->app['db']->getConnections());
            $this->assertSame('array', config('mail.default'));
            $this->assertSame(['array'], array_keys(config('mail.mailers')));
        } finally {
            Model::setConnectionResolver($this->app['db']);
            parent::tearDown();
        }
    }

    protected function notificationUser(int $id): User
    {
        $user = new User;
        $user->setDateFormat('Y-m-d H:i:s');
        $user->forceFill(['id' => $id, 'role' => 'user', 'is_active' => true, 'email' => 'notification'.$id.'@example.test', 'email_verified_at' => now(),
            'health_update_reminders_enabled' => true, 'health_update_reminder_interval_days' => 7,
            'daily_activity_reminders_enabled' => true, 'daily_activity_reminder_time' => '00:00', 'daily_activity_reminders_enabled_at' => '2026-09-01 00:00:00',
            'monthly_summaries_enabled' => true, 'monthly_summaries_enabled_at' => '2026-09-01 00:00:00',
            'education_notifications_enabled' => false, 'assessment_followups_enabled' => false]);
        $this->shared->users[$id] = $user;

        return $user;
    }

    protected function healthRecord(int $id, User $user, Carbon $at): HealthRecord
    {
        $record = new HealthRecord;
        $record->setDateFormat('Y-m-d H:i:s');
        $record->forceFill(['id' => $id, 'user_id' => $user->id, 'created_at' => $at,
            'assessment_date' => $at, 'health_information_submitted_at' => $at]);
        $this->shared->records[$id] = $record;

        return $record;
    }
}
