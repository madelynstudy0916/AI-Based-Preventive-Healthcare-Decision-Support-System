<?php

use App\Services\HealthUpdateReminderService;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('health-reminders:send {--user= : Restrict delivery to this user ID}', function (HealthUpdateReminderService $reminders) {
    $userId = $this->option('user');
    if ($userId !== null && (filter_var($userId, FILTER_VALIDATE_INT) === false || (int) $userId < 1)) {
        $this->error('The --user option must be a positive integer.');

        return Command::FAILURE;
    }

    $processed = $reminders->processDueReminders(
        userId: $userId === null ? null : (int) $userId,
    );
    $this->info("Processed {$processed} due health-update reminder cycle(s).");

    return Command::SUCCESS;
})->purpose('Deliver due health-update reminders');

Artisan::command('health-reminders:dry-run {--user= : Restrict the listing to this user ID}', function (HealthUpdateReminderService $reminders) {
    $userId = $this->option('user');
    if ($userId !== null && (filter_var($userId, FILTER_VALIDATE_INT) === false || (int) $userId < 1)) {
        $this->error('The --user option must be a positive integer.');

        return Command::FAILURE;
    }

    $due = $reminders->dueReminders(userId: $userId === null ? null : (int) $userId);

    if ($due->isEmpty()) {
        $this->info('No health-update reminders are due.');

        return Command::SUCCESS;
    }

    $this->table(
        ['User ID', 'Health record ID', 'Interval (days)', 'Cycle', 'Due at'],
        $due->map(fn (array $reminder): array => [
            $reminder['user']->id,
            $reminder['record']->id,
            $reminder['interval_days'],
            $reminder['cycle'],
            $reminder['due_at']->toDateTimeString(),
        ])->all(),
    );

    return Command::SUCCESS;
})->purpose('List due health-update reminders without delivering them');

Schedule::command('health-reminders:send')
    ->dailyAt('08:00')
    ->timezone(config('app.display_timezone'))
    ->withoutOverlapping();

// Preparation only: both scheduled entries fail their filters while activation is disabled.
Schedule::command('notifications:generate --limit=100')
    ->everyMinute()->timezone('Asia/Kuala_Lumpur')
    ->when(fn () => (bool) config('notifications.routine_delivery_enabled', false))
    ->withoutOverlapping(60);

Schedule::command('notifications:deliver --limit=100')
    ->everyMinute()->timezone('Asia/Kuala_Lumpur')
    ->when(fn () => (bool) config('notifications.routine_delivery_enabled', false)
        && (bool) config('notifications.routine_email_enabled', false))
    ->withoutOverlapping(60);
