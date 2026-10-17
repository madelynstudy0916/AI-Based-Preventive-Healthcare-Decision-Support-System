<?php

use App\Models\User;
use App\Services\AssessmentNotificationService;
use App\Services\EmailDeliveryService;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('health-reminders:send', function () {
    $intervalDays = (int) config('health_reminders.interval_days');
    if ($intervalDays < 1) {
        $this->error('HEALTH_UPDATE_REMINDER_INTERVAL_DAYS must be a positive integer.');

        return Command::FAILURE;
    }

    $now = now();
    $cutoff = $now->copy()->subDays($intervalDays);
    $created = 0;
    $notifications = app(AssessmentNotificationService::class);
    $emailDelivery = app(EmailDeliveryService::class);

    User::query()
        ->where('health_update_reminders_enabled', true)
        ->whereHas('healthRecords')
        ->chunkById(100, function ($users) use (
            $now,
            $cutoff,
            $intervalDays,
            $notifications,
            $emailDelivery,
            &$created,
        ): void {
            foreach ($users as $user) {
                $lastRecord = $user->healthRecords()
                    ->latest('created_at')
                    ->latest('id')
                    ->first();

                if ($lastRecord === null || $lastRecord->created_at->gt($cutoff)) {
                    continue;
                }

                $intervalNumber = (int) floor(
                    $lastRecord->created_at->diffInDays($now) / $intervalDays
                );
                if ($intervalNumber >= 1 && $notifications->reminder(
                    $user,
                    $lastRecord,
                    $intervalNumber,
                    $intervalDays,
                )) {
                    $created++;
                    $emailDelivery->healthUpdateReminder($user);
                }
            }
        });

    $this->info("Created {$created} health-update reminder(s).");

    return Command::SUCCESS;
})->purpose('Create due in-app health-update reminders');

Schedule::command('health-reminders:send')->daily();
