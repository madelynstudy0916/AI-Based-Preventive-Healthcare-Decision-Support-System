<?php

namespace Tests\Feature;

use App\Models\HealthRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    private function record(User $user, string $measuredAt, array $values = []): HealthRecord
    {
        return $user->healthRecords()->create(array_merge([
            'assessment_date' => $measuredAt,
            'measured_at' => $measuredAt,
            'pregnancies' => 0,
            'glucose' => 117,
            'blood_pressure' => 72,
            'skin_thickness' => 20,
            'insulin' => 80,
            'bmi' => 27.5,
            'diabetes_pedigree_function' => 0.4,
            'age' => 35,
        ], $values));
    }

    public function test_home_welcomes_new_user_without_inventing_health_data(): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create(['name' => 'CarePulse Member']);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('CarePulse Member')
            ->assertSee('No saved health records yet')
            ->assertSee('Start an assessment')
            ->assertDontSee('Your saved measurement')
            ->assertViewHas('recordCount', 0)
            ->assertSee('class="site-brand" href="'.route('home').'"', false);

        Http::assertNothingSent();
    }

    public function test_home_uses_latest_measured_record_and_only_signed_in_users_data(): void
    {
        $user = User::factory()->create(['food_pattern' => 'vegetarian', 'movement_interest' => 'walking']);
        $latest = $this->record($user, '2026-10-25 10:00:00', ['glucose' => 132.5]);
        $older = $this->record($user, '2026-10-10 10:00:00', ['glucose' => 109]);
        $other = $this->record(User::factory()->create(), '2026-10-26 10:00:00', ['glucose' => 199.9]);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('132.5')
            ->assertSee('27.5')
            ->assertSee('Vegetarian')
            ->assertSee('Walking')
            ->assertSee('25 Oct 2026, 6:00 PM')
            ->assertDontSee('199.9')
            ->assertDontSee('Health record #'.$other->id.'<', false)
            ->assertViewHas('recordCount', 2)
            ->assertViewHas('latestRecord', fn (HealthRecord $record): bool => $record->is($latest))
            ->assertViewHas('recentRecords', fn ($records): bool => $records->modelKeys() === [$latest->id, $older->id]);
    }

    public function test_partial_record_keeps_missing_and_zero_measurements_explicit(): void
    {
        $user = User::factory()->create();
        $this->record($user, '2026-10-25 10:00:00', ['glucose' => null, 'bmi' => 0, 'blood_pressure' => 68]);

        $response = $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('Not recorded')
            ->assertSee('68')
            ->assertSee('mm Hg');

        $this->assertSame(2, substr_count($response->getContent(), 'class="snapshot-missing"'));
    }

    public function test_home_limits_recent_history_but_counts_all_owned_records(): void
    {
        $user = User::factory()->create();
        $first = $this->record($user, '2026-10-01 10:00:00');
        $this->record($user, '2026-10-02 10:00:00');
        $this->record($user, '2026-10-03 10:00:00');
        $last = $this->record($user, '2026-10-04 10:00:00', ['measured_at' => null]);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertViewHas('recordCount', 4)
            ->assertViewHas('latestRecord', fn (HealthRecord $record): bool => $record->is($last))
            ->assertViewHas('recentRecords', fn ($records): bool => $records->count() === 3)
            ->assertDontSee('Health record #'.$first->id.'<', false);
    }

    public function test_home_escapes_user_supplied_name(): void
    {
        $user = User::factory()->create(['name' => '<script>alert("name")</script>']);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee($user->name)
            ->assertDontSee($user->name, false);
    }
}
