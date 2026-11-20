<?php

namespace App\Console\Commands;

use App\Services\RoutineNotificationRunner;

class GenerateRoutineNotifications extends RoutineNotificationCommand
{
    protected $signature = 'notifications:generate {--dry-run : Read eligibility only; never reserve or generate} {--user= : Restrict to a user ID} {--limit=100 : Maximum users per batch, up to 500} {--after= : Explicit user ID cursor; bypass automatic cursor}';

    protected $description = 'Generate eligible routine in-app notifications only after activation';

    public function handle(RoutineNotificationRunner $runner): int
    {
        return $this->batch($runner, 'generate');
    }
}
