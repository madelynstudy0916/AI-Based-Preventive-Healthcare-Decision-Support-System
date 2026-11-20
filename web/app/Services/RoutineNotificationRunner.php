<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Throwable;

class RoutineNotificationRunner
{
    public function __construct(
        private readonly NotificationDeliveryStore $store,
        private readonly RoutineNotificationGenerator $generator,
        private readonly NotificationDeliveryService $delivery,
    ) {}

    public function run(string $action, bool $dryRun, ?int $userId, int $limit, ?int $after = null): array
    {
        if (! in_array($action, ['generate', 'deliver'], true) || $limit < 1 || $limit > 500
            || ($userId !== null && $userId < 1) || ($after !== null && $after < 0)) {
            throw new InvalidArgumentException('Use a valid notification batch and positive bounds.');
        }
        $result = ['status' => $dryRun ? 'dry_run' : 'complete', 'examined' => 0, 'candidates' => 0, 'failures' => 0, 'next_cursor' => 0];
        if (! $dryRun && (! config('notifications.routine_delivery_enabled', false)
            || ($action === 'deliver' && ! config('notifications.routine_email_enabled', false)))) {
            return [...$result, 'status' => 'disabled'];
        }
        if ($action === 'deliver' && ! $this->store->hasLedger()) {
            return [...$result, 'status' => 'missing_schema'];
        }
        $cursorKey = 'carepulse:notifications:'.$action.':cursor';
        $automaticCursor = ! $dryRun && $after === null && $userId === null;
        $cursor = $after ?? ($automaticCursor ? (int) Cache::get($cursorKey, 0) : 0);
        $rows = $action === 'generate' ? $this->store->routineUsers($userId, $cursor, $limit)
            : $this->store->pendingEmailDeliveries($userId, $cursor, $limit);
        foreach ($rows as $row) {
            $result['examined']++;
            $result['next_cursor'] = (int) $row->id;
            try {
                if ($action === 'generate') {
                    if ($dryRun) {
                        $result['candidates'] += count($this->generator->preview($row));
                    } else {
                        foreach (['daily', 'monthly', 'followUps', 'education'] as $method) {
                            $result['candidates'] += count($this->generator->$method($row));
                        }
                    }
                } else {
                    $result['candidates']++;
                    if (! $dryRun) {
                        $user = $this->store->user((int) $row->user_id);
                        if ($user !== null) {
                            $this->delivery->sendEmail($user, (int) $row->id);
                        }
                    }
                }
            } catch (Throwable) {
                // No exception text, recipient address or medical metadata in command output.
                $result['failures']++;
            }
        }
        if ($rows->count() < $limit) {
            $result['next_cursor'] = 0;
        }
        if ($automaticCursor) {
            Cache::put($cursorKey, $result['next_cursor'], now()->addDay());
        }

        return $result;
    }
}
