<?php

use App\Services\EducationalArticleReplyService;
use App\Services\HealthUpdateReminderService;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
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

Artisan::command('article-feedback:deliver-replies {--limit=100 : Maximum delivery attempts per batch, up to 500}', function (EducationalArticleReplyService $replies) {
    $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
    if ($limit === false || $limit < 1 || $limit > 500) {
        $this->error('The --limit option must be between 1 and 500.');

        return Command::FAILURE;
    }

    try {
        $processed = $replies->processPendingEmails($limit);
    } catch (Throwable $exception) {
        Log::warning('Article feedback reply delivery batch failed.', ['exception' => $exception::class]);
        $this->error('Article feedback reply delivery could not be completed. No exception details were printed.');

        return Command::FAILURE;
    }

    $this->info("Processed {$processed} article feedback reply email delivery(s).");

    return Command::SUCCESS;
})->purpose('Retry safe article feedback reply email failures and resolve abandoned attempts');

Schedule::command('health-reminders:send')
    ->dailyAt('08:00')
    ->timezone(config('app.display_timezone'))
    ->withoutOverlapping();

// Preparation only: both scheduled entries remain inactive until separately approved.
Schedule::command('notifications:generate --limit=100')
    ->everyMinute()->timezone('Asia/Kuala_Lumpur')
    ->when(fn () => (bool) config('notifications.routine_delivery_enabled', false))
    ->withoutOverlapping(60);

Schedule::command('notifications:deliver --limit=100')
    ->everyMinute()->timezone('Asia/Kuala_Lumpur')
    ->when(fn () => (bool) config('notifications.routine_delivery_enabled', false)
        && (bool) config('notifications.routine_email_enabled', false))
    ->withoutOverlapping(60);

Schedule::command('article-feedback:deliver-replies --limit=100')
    ->everyMinute()->timezone('Asia/Kuala_Lumpur')
    ->withoutOverlapping(60);
