<?php

namespace Tests\Unit;

use App\Services\NotificationDeliveryStore;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NotificationReservationIsolationTest extends TestCase
{
    public function test_read_committed_is_accepted_without_connecting_or_changing_settings(): void
    {
        NotificationDeliveryStore::assertReservationIsolation('read committed');
        $this->addToAssertionCount(1);
    }

    #[DataProvider('unsupportedIsolationLevels')]
    public function test_unsupported_or_unknown_isolation_fails_closed_before_reservation(?string $isolation): void
    {
        $this->expectException(LogicException::class);
        NotificationDeliveryStore::assertReservationIsolation($isolation);
    }

    public static function unsupportedIsolationLevels(): array
    {
        return [['repeatable read'], ['serializable'], ['read uncommitted'], [''], [null]];
    }
}
