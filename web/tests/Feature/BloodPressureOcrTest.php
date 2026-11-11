<?php

namespace Tests\Feature;

use App\Models\HealthMeasurement;
use App\Models\User;
use App\Support\DisplayTime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class BloodPressureOcrTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    public function test_regular_user_can_open_the_blood_pressure_scan_ui(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('my-health', ['type' => 'blood_pressure', 'add' => 1]))
            ->assertOk()
            ->assertSee('Scan blood pressure monitor')
            ->assertSee('accept="image/jpeg,image/png,image/webp"', false)
            ->assertSee('capture="environment"', false)
            ->assertSee('OCR reads the values displayed by your monitor. It does not verify whether the blood pressure measurement itself was taken correctly.')
            ->assertSee('How to measure blood pressure');
    }

    public function test_guests_and_admins_cannot_access_the_ocr_endpoint(): void
    {
        $this->postJson(route('my-health.blood-pressure-ocr'), [
            'image' => UploadedFile::fake()->image('monitor.png'),
        ])->assertUnauthorized();

        Http::preventStrayRequests();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->post(route('my-health.blood-pressure-ocr'), [
                'image' => UploadedFile::fake()->image('monitor.png'),
            ])
            ->assertRedirect(route('admin.dashboard'));
        Http::assertNothingSent();
    }

    public function test_scan_returns_review_candidates_without_saving_a_measurement(): void
    {
        Http::fake([
            '127.0.0.1:5001/ocr/blood-pressure' => Http::response([
                'success' => true,
                'systolic' => 121,
                'diastolic' => 78,
                'pulse' => 74,
                'needs_review' => true,
            ]),
        ]);
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $otherUser->healthMeasurements()->create($this->attributes('weight', 68.5));

        $this->actingAs($user)
            ->postJson(route('my-health.blood-pressure-ocr'), [
                'image' => UploadedFile::fake()->image('monitor.png'),
            ])
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'systolic' => 121,
                'diastolic' => 78,
                'pulse' => 74,
                'needs_review' => true,
            ]);

        $this->assertDatabaseCount('health_measurements', 1);
        $this->assertDatabaseHas('health_measurements', ['user_id' => $otherUser->id, 'measurement_type' => 'weight']);
        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/ocr/blood-pressure'));
    }

    public function test_unsupported_and_oversized_images_are_rejected_before_forwarding(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());

        $this->postJson(route('my-health.blood-pressure-ocr'), [
            'image' => UploadedFile::fake()->create('monitor.gif', 30, 'image/gif'),
        ])->assertUnprocessable()->assertJsonValidationErrors('image');

        $this->postJson(route('my-health.blood-pressure-ocr'), [
            'image' => UploadedFile::fake()->image('large.png')->size(2049),
        ])->assertUnprocessable()->assertJsonValidationErrors('image');

        Http::assertNothingSent();
        $this->assertDatabaseCount('health_measurements', 0);
    }

    public function test_unreadable_or_malformed_ocr_results_show_manual_entry_fallback(): void
    {
        Http::fake([
            '127.0.0.1:5001/ocr/blood-pressure' => Http::sequence()
                ->push(['success' => false, 'message' => 'private upstream details'], 422)
                ->push(['success' => true, 'systolic' => '121', 'diastolic' => 78, 'pulse' => null, 'needs_review' => true], 200),
        ]);
        $this->actingAs(User::factory()->create());
        $image = fn () => UploadedFile::fake()->image('monitor.png');

        $this->postJson(route('my-health.blood-pressure-ocr'), ['image' => $image()])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', "We couldn't clearly read the monitor display.\nTry another photo with:\n- the full display visible\n- the camera directly in front of the screen\n- good lighting\n- minimal glare\n- sharp focus\nYou can also enter the values manually.")
            ->assertDontSee('private upstream details');

        $this->postJson(route('my-health.blood-pressure-ocr'), ['image' => $image()])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);
        $this->assertDatabaseCount('health_measurements', 0);
    }

    public function test_service_unavailable_has_friendly_fallback_and_no_measurement_is_saved(): void
    {
        Http::fake(['127.0.0.1:5001/ocr/blood-pressure' => Http::response(['error' => 'private details'], 503)]);
        $this->actingAs(User::factory()->create())
            ->postJson(route('my-health.blood-pressure-ocr'), [
                'image' => UploadedFile::fake()->image('monitor.png'),
            ])
            ->assertServiceUnavailable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Image scanning is temporarily unavailable. You can still enter the blood pressure values manually.')
            ->assertDontSee('private details');

        $this->assertDatabaseCount('health_measurements', 0);
    }

    public function test_user_can_correct_reviewed_candidates_and_save_through_the_existing_form(): void
    {
        Http::fake([
            '127.0.0.1:5001/ocr/blood-pressure' => Http::response([
                'success' => true,
                'systolic' => 123,
                'diastolic' => 78,
                'pulse' => 74,
                'needs_review' => true,
            ]),
        ]);
        $user = User::factory()->create();
        $this->actingAs($user)
            ->postJson(route('my-health.blood-pressure-ocr'), [
                'image' => UploadedFile::fake()->image('monitor.png'),
            ])
            ->assertOk();

        $this->assertDatabaseCount('health_measurements', 0);
        $localNow = now()->setTimezone(config('app.display_timezone'));
        $this->post(route('health-records.store'), [
            'measurement_type' => 'blood_pressure',
            'value_primary' => '121',
            'value_secondary' => '80',
            'measurement_context' => 'resting',
            'measured_date' => $localNow->format('Y-m-d'),
            'measured_time' => $localNow->format('H:i'),
            'return_to' => 'my-health',
        ])->assertRedirect(route('my-health', [
            'month' => $localNow->format('Y-m'),
            'date' => $localNow->format('Y-m-d'),
        ]));

        $this->assertDatabaseCount('health_measurements', 1);
        $this->assertDatabaseHas('health_measurements', [
            'user_id' => $user->id,
            'measurement_type' => 'blood_pressure',
            'value_primary' => '121.0000',
            'value_secondary' => '80.0000',
        ]);
        $this->assertDatabaseMissing('health_measurements', [
            'user_id' => $user->id,
            'measurement_type' => 'heart_rate',
        ]);
    }

    public function test_final_save_still_rejects_future_and_more_than_three_day_old_measurements(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $baseInput = [
            'measurement_type' => 'blood_pressure',
            'value_primary' => '121',
            'value_secondary' => '78',
            'measurement_context' => 'resting',
            'return_to' => 'my-health',
        ];

        $this->post(route('health-records.store'), $baseInput + [
            'measured_at' => DisplayTime::localInput(now()->addDay()),
        ])->assertSessionHasErrors('measured_at');

        $this->post(route('health-records.store'), $baseInput + [
            'measured_at' => DisplayTime::localInput(now()->subDays(4)),
        ])->assertSessionHasErrors('measured_at');

        $this->assertDatabaseCount('health_measurements', 0);
    }

    private function attributes(string $type, float $value): array
    {
        return [
            'measurement_type' => $type,
            'value_primary' => $value,
            'value_secondary' => null,
            'unit' => HealthMeasurement::UNITS[$type],
            'measurement_context' => null,
            'meal_context' => null,
            'measured_at' => now()->subHour(),
            'notes' => null,
        ];
    }
}
