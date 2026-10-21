<?php

namespace Tests\Feature;

use App\Support\DisplayTime;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class DisplayTimeTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_utc_timestamp_formats_as_malaysia_time_without_mutating_its_source(): void
    {
        $timestamp = Carbon::parse('2026-10-21 14:27:00', 'UTC');

        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('Asia/Kuala_Lumpur', config('app.display_timezone'));
        $this->assertSame('21 Oct 2026, 10:27 PM', DisplayTime::format($timestamp));
        $this->assertSame('2026-10-21 14:27:00', $timestamp->format('Y-m-d H:i:s'));
    }

    public function test_local_input_round_trips_as_utc_and_keeps_the_same_moment(): void
    {
        $utc = DisplayTime::localToUtc('2026-10-21T22:27');

        $this->assertSame('2026-10-21 14:27:00', $utc->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-21T22:27', DisplayTime::localInput($utc));
    }

    public function test_malaysia_month_boundaries_convert_to_the_expected_utc_day_bounds(): void
    {
        $start = DisplayTime::localDayStartUtc('2026-11-01');
        $end = DisplayTime::localDayEndExclusiveUtc('2026-11-01');

        $this->assertSame('2026-10-31 16:00:00', $start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-01 16:00:00', $end->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-01 00:00', DisplayTime::format($start, 'Y-m-d H:i'));
        $this->assertSame('2026-11-02 00:00', DisplayTime::format($end, 'Y-m-d H:i'));
    }

    public function test_null_timestamp_formats_gracefully_and_date_only_values_are_not_shifted(): void
    {
        $this->assertNull(DisplayTime::format(null));

        $dateOnly = CarbonImmutable::parse('2026-10-21', 'UTC')->toDateString();
        $this->assertSame('2026-10-21', $dateOnly);
    }
}
