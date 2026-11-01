<?php

namespace Tests\Support;

use RuntimeException;

// Separate opt-in harness. Does not load Laravel, Dotenv, or application DB settings.
final class IsolatedPostgresTarget
{
    public static function validate(array $target): array
    {
        if (($target['ack'] ?? null) !== 'local-disposable-only'
            || ($target['host'] ?? null) !== '127.0.0.1'
            || ($target['database'] ?? null) !== 'carepulse_notifications_test'
            || ($target['schema'] ?? null) !== 'carepulse_notification_tests'
            || ! is_string($target['username'] ?? null)
            || ! preg_match('/\Acarepulse_test_[a-z0-9_]+\z/', $target['username'])
            || ! is_string($target['password'] ?? null) || $target['password'] === ''
            || filter_var($target['port'] ?? null, FILTER_VALIDATE_INT) === false
            || (int) $target['port'] < 1024 || (int) $target['port'] > 65535
            || ! empty($target['url']) || ! empty($target['options'])) {
            throw new RuntimeException('Isolated PostgreSQL target rejected before connection.');
        }

        return $target;
    }
}
