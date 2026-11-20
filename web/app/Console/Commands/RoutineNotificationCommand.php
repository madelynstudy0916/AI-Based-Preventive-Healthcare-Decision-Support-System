<?php

namespace App\Console\Commands;

use App\Services\RoutineNotificationRunner;
use Illuminate\Console\Command;
use Throwable;

abstract class RoutineNotificationCommand extends Command
{
    protected function batch(RoutineNotificationRunner $runner, string $action): int
    {
        $user = $this->option('user');
        $after = $this->option('after');
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if (($user !== null && (filter_var($user, FILTER_VALIDATE_INT) === false || (int) $user < 1))
            || ($after !== null && (filter_var($after, FILTER_VALIDATE_INT) === false || (int) $after < 0))
            || $limit === false || $limit < 1 || $limit > 500) {
            $this->error('Use a positive --user, --limit from 1 to 500, and a nonnegative --after cursor.');

            return self::FAILURE;
        }
        try {
            $result = $runner->run($action, (bool) $this->option('dry-run'), $user === null ? null : (int) $user,
                $limit, $after === null ? null : (int) $after);
        } catch (Throwable) {
            $this->error('Notification batch failed safely. No connection or exception details were printed.');

            return self::FAILURE;
        }
        $this->info(sprintf('%s: examined %d, candidates %d, failures %d; next cursor %d.',
            $result['status'], $result['examined'], $result['candidates'], $result['failures'], $result['next_cursor']));

        return $result['failures'] > 0 || $result['status'] === 'missing_schema' ? self::FAILURE : self::SUCCESS;
    }
}
