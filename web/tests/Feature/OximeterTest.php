<?php

namespace Tests\Feature;

use App\Models\HealthMeasurement;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class OximeterTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    public function test_scanner_only_appears_for_new_heart_rate_and_can_render_browser_fixtures(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        foreach (HealthMeasurement::TYPES as $type) {
            $response = $this->get(route('my-health', ['type' => $type, 'add' => 1]))->assertOk();
            if ($type === 'heart_rate') {
                $response->assertSee('data-oximeter-file', false)->assertSee('id="oxygen_saturation"', false)
                    ->assertSee('No image selected')->assertSee('Upload heart-rate image')
                    ->assertDontSee('name="oxygen_saturation"', false)
                    ->assertDontSee('save_oxygen_saturation', false);
            } else {
                $response->assertDontSee('data-oximeter-file', false);
            }
            if ($directory = getenv('OXIMETER_BROWSER_FIXTURES')) {
                if (! is_dir($directory)) {
                    mkdir($directory, 0777, true);
                }
                file_put_contents($directory.'/'.$type.'.html', $response->getContent());
            }
        }
        $record = $user->healthMeasurements()->create([
            'measurement_type' => 'heart_rate', 'value_primary' => 72, 'unit' => 'bpm', 'measured_at' => now(),
        ]);
        $this->get(route('health-measurements.edit', $record))->assertOk()->assertDontSee('data-oximeter-file', false);
    }

    #[TestWith([78, 97])]
    #[TestWith([124, 92])]
    #[TestWith([81, null])]
    #[TestWith([null, 99])]
    public function test_scan_returns_reviewable_independent_fields_without_saving(?int $pulse, ?int $oxygen): void
    {
        Http::preventStrayRequests();
        config(['services.ml_api.url' => 'http://127.0.0.1:5001']);
        Http::fake(['127.0.0.1:5001/ocr/pulse-oximeter' => Http::response([
            'success' => true, 'needs_review' => true, 'pulse_rate' => $pulse, 'oxygen_saturation' => $oxygen,
        ])]);

        $this->actingAs(User::factory()->create())->postJson(route('my-health.oximeter-ocr'), [
            'image' => UploadedFile::fake()->image('display.png'),
        ])->assertOk()->assertJsonPath('pulse_rate', $pulse)->assertJsonPath('oxygen_saturation', $oxygen)
            ->assertJsonPath('needs_review', true);
        Http::assertSentCount(1);
        $this->assertDatabaseCount('health_measurements', 0);
    }

    public function test_scan_handles_unavailable_service_without_saving(): void
    {
        $this->actingAs(User::factory()->create());
        config(['services.ml_api.url' => 'http://127.0.0.1:5001']);
        Http::preventStrayRequests();
        Http::fake(['127.0.0.1:5001/ocr/pulse-oximeter' => fn () => throw new ConnectionException('private detail')]);
        $this->postJson(route('my-health.oximeter-ocr'), ['image' => UploadedFile::fake()->image('display.jpg')])
            ->assertServiceUnavailable()->assertJsonPath('success', false)->assertDontSee('private detail');
        $this->assertDatabaseCount('health_measurements', 0);
    }

    public function test_scan_rejects_malformed_service_output_without_saving(): void
    {
        $this->actingAs(User::factory()->create());
        config(['services.ml_api.url' => 'http://127.0.0.1:5001']);
        Http::preventStrayRequests();
        Http::fake(['127.0.0.1:5001/ocr/pulse-oximeter' => Http::response([
            'success' => true, 'needs_review' => true, 'pulse_rate' => '97', 'oxygen_saturation' => 120,
        ])]);
        $this->postJson(route('my-health.oximeter-ocr'), ['image' => UploadedFile::fake()->image('display.png')])
            ->assertUnprocessable();
        $this->assertDatabaseCount('health_measurements', 0);
    }

    public function test_scan_validates_uploads_and_restricts_access(): void
    {
        Http::preventStrayRequests();
        $this->postJson(route('my-health.oximeter-ocr'))->assertUnauthorized();
        $this->actingAs(User::factory()->create(['email_verified_at' => null]))
            ->postJson(route('my-health.oximeter-ocr'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->postJson(route('my-health.oximeter-ocr'))->assertRedirect(route('admin.dashboard'));
        $this->actingAs(User::factory()->create());
        foreach ([[], ['image' => UploadedFile::fake()->create('fake.txt', 1, 'text/plain')],
            ['image' => UploadedFile::fake()->image('large.png')->size(2049)]] as $input) {
            $this->postJson(route('my-health.oximeter-ocr'), $input)->assertUnprocessable()->assertJsonValidationErrors('image');
        }
        Http::assertNothingSent();
    }

    public function test_save_ignores_temporary_oxygen_and_obsolete_pair_flags(): void
    {
        $this->travelTo('2026-11-30 04:00:00');
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('health-records.store'), $this->input([
            'oxygen_saturation' => 97, 'save_oxygen_saturation' => 1, 'user_id' => 999,
        ]))->assertRedirect()->assertSessionHas('treeGrowth', true);
        $this->assertDatabaseCount('health_measurements', 1);
        $this->assertDatabaseHas('health_measurements', [
            'user_id' => $user->id, 'measurement_type' => 'heart_rate', 'value_primary' => 79,
            'value_secondary' => null, 'unit' => 'bpm', 'measured_at' => '2026-11-30 03:00:00',
            'notes' => null, 'measurement_context' => null,
        ]);
        $this->get(route('health-trends'))->assertOk()->assertViewHas('charts', function (array $charts): bool {
            $heart = collect($charts)->firstWhere('type', 'heart_rate');

            return $heart['series'][0]['values'] === [79.0] && ! collect($charts)->contains('type', 'oxygen_saturation');
        });
    }

    public function test_standalone_oxygen_creation_is_disabled_without_deleting_historical_readings(): void
    {
        $this->travelTo('2026-11-30 04:00:00');
        $user = User::factory()->create();
        $legacy = $user->healthMeasurements()->create([
            'measurement_type' => 'oxygen_saturation', 'value_primary' => 96, 'unit' => '%', 'measured_at' => now()->subHour(),
        ]);
        $this->actingAs($user)->post(route('health-records.store'), $this->input([
            'measurement_type' => 'oxygen_saturation', 'value_primary' => 97,
        ]))->assertSessionHasErrors('measurement_type');
        $this->assertDatabaseCount('health_measurements', 1);
        $this->assertModelExists($legacy);
        $this->get(route('my-health', ['add' => 1]))->assertOk()
            ->assertDontSee('type=oxygen_saturation')->assertDontSee('data-measurement-type="oxygen_saturation"', false);
        $this->get(route('my-health', ['month' => '2026-11', 'date' => '2026-11-30']))
            ->assertOk()->assertSee('96.00')->assertSee('Oxygen saturation');
        $this->get(route('health-trends'))->assertOk()->assertDontSee('Oxygen Saturation Trend');
    }

    public function test_real_product_photos_forward_through_flask_then_save_only_corrected_heart_rate(): void
    {
        $directory = getenv('OXIMETER_PHOTO_DIR');
        $url = getenv('OXIMETER_FLASK_URL');
        if (! $directory || ! $url) {
            $this->markTestSkipped('Set OXIMETER_PHOTO_DIR and OXIMETER_FLASK_URL for actual product-photo forwarding.');
        }
        $this->travelTo('2026-11-30 04:00:00');
        config(['services.ml_api.url' => $url]);
        $user = User::factory()->create();
        $this->actingAs($user);
        $cases = [
            ['1_61wjDvbIGDL_desktop.webp', 73, 96], ['s-l1600.webp', 77, 97],
            ['images (3).jpg', 86, 98], ['2685477353_max.jpg', 75, 98],
        ];
        foreach ($cases as $index => [$name, $pulse, $oxygen]) {
            $path = $directory.DIRECTORY_SEPARATOR.$name;
            $this->assertFileExists($path);
            $before = $user->healthMeasurements()->count();
            $response = $this->postJson(route('my-health.oximeter-ocr'), ['image' => new UploadedFile($path, $name, test: true)])
                ->assertOk()->assertJsonPath('pulse_rate', $pulse)->assertJsonPath('oxygen_saturation', $oxygen)
                ->assertJsonPath('needs_review', true);
            $this->assertSame($before, $user->healthMeasurements()->count());
            $this->post(route('health-records.store'), $this->input([
                'value_primary' => $pulse + 1, 'measured_at' => '2026-11-30T11:0'.$index,
                'oxygen_saturation' => $oxygen, 'save_oxygen_saturation' => 1,
            ]))->assertRedirect();
            $this->assertDatabaseHas('health_measurements', [
                'user_id' => $user->id, 'measurement_type' => 'heart_rate', 'value_primary' => $pulse + 1,
            ]);
        }
        $this->assertDatabaseCount('health_measurements', 4);
        $this->assertDatabaseMissing('health_measurements', ['measurement_type' => 'oxygen_saturation']);
    }

    private function input(array $overrides = []): array
    {
        return [...[
            'measurement_type' => 'heart_rate', 'value_primary' => 79, 'measured_at' => '2026-11-30T11:00', 'return_to' => 'my-health',
        ], ...$overrides];
    }
}
