<?php

namespace App\Console\Commands;

use App\Services\RoutineNotificationRunner;

class DeliverRoutineNotifications extends RoutineNotificationCommand
{
    protected $signature = 'notifications:deliver {--dry-run : Read candidates only; never reserve, recover or send} {--user= : Restrict to a user ID} {--limit=100 : Maximum deliveries per batch, up to 500} {--after= : Explicit delivery ID cursor; bypass automatic cursor}';

    protected $description = 'Attempt bounded routine email delivery only after both activation gates open';

    public function handle(RoutineNotificationRunner $runner): int
    {
        return $this->batch($runner, 'deliver');
    }
}
