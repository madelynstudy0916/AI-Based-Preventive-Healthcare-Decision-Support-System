<?php

namespace Tests\Feature;

use App\Models\EducationalArticle;
use App\Models\HealthMeasurement;
use App\Models\User;
use App\Services\CdcAssessment;
use App\Services\CdcLifestyleAssessment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class UserChecklistTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    private function freeze(string $time = '2026-11-25 04:00:00'): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'UTC'));
    }

    private function measurement(User $user, string $type, array $values = []): mixed
    {
        return $user->healthMeasurements()->create(['measurement_type' => $type, 'value_primary' => 0,
            'value_secondary' => $type === 'blood_pressure' ? 0 : null, 'unit' => HealthMeasurement::UNITS[$type], 'measured_at' => now(), ...$values]);
    }

    private function state(): array
    {
        return $this->getJson(route('checklist.show'))->assertOk()->json();
    }

    private function items(array $state): array
    {
        return collect($state['groups'])->pluck('items')->flatten(1)->keyBy('id')->all();
    }

    private function assessment(User $user, string $date, array $values = []): mixed
    {
        $record = $user->healthRecords()->create(['assessment_type' => 'cdc', 'assessment_date' => $date, 'measured_at' => $date, 'bmi' => 27]);

        return $user->predictionResults()->create(['health_record_id' => $record->id, 'assessment_date' => $date, 'model_name' => CdcLifestyleAssessment::MODEL,
            'model_version' => CdcLifestyleAssessment::VERSION, 'predicted_outcome' => 0, 'model_score' => 0.25, 'probability_of_outcome_1' => 0.25, ...$values]);
    }

    #[TestWith(['blood_glucose', 'glucose'])]
    #[TestWith(['weight', 'body'])]
    #[TestWith(['blood_pressure', 'pressure'])]
    #[TestWith(['heart_rate', 'heart'])]
    public function test_daily_categories_complete_independently_including_valid_zero_values(string $type, string $key): void
    {
        $this->freeze();
        $user = User::factory()->create();
        $this->measurement($user, $type);
        $this->actingAs($user);

        $state = $this->state();

        foreach (['glucose', 'body', 'pressure', 'heart'] as $id) {
            $this->assertSame($id === $key, $this->items($state)[$id]['completed']);
        }
        $this->assertSame('Today: 1 of 4 completed.', $state['groups'][0]['summary']);
        $this->assertSame('This week: 0 of 2 completed.', $state['groups'][1]['summary']);
        $this->assertStringContainsString('12:00 PM MYT', $this->items($state)[$key]['status']);
    }

    public function test_one_explicit_manual_submission_can_complete_glucose_and_bmi_but_not_a_pressure_pair(): void
    {
        $this->freeze();
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('health-records.store'), ['glucose' => 110, 'bmi' => 28, 'blood_pressure' => 72, 'measured_at' => '2026-11-25T12:00'])->assertRedirect();

        $items = $this->items($this->state());

        $this->assertTrue($items['glucose']['completed']);
        $this->assertTrue($items['body']['completed']);
        $this->assertFalse($items['pressure']['completed']);
        $this->assertFalse($items['heart']['completed']);
        $this->assertSame(route('health-records.create', ['type' => 'weight']), $items['body']['url']);
    }

    public function test_historical_carried_assessment_invalid_partial_and_deleted_values_do_not_count(): void
    {
        $this->freeze();
        $user = User::factory()->create();
        $this->measurement($user, 'blood_glucose', ['measured_at' => now()->subDay()]);
        $this->measurement($user, 'blood_glucose', ['measured_at' => now()->addMinute()]);
        $this->measurement($user, 'weight', ['value_primary' => 1001]);
        $this->measurement($user, 'blood_pressure', ['value_primary' => 120, 'value_secondary' => null]);
        $this->measurement($user, 'heart_rate', ['unit' => 'kg']);
        $this->measurement($user, 'heart_rate')->delete();
        $user->healthRecords()->create(['assessment_type' => 'cdc', 'bmi' => 28, 'glucose' => 99, 'blood_pressure' => 70, 'measured_at' => now(), 'assessment_date' => now(), 'health_information_submitted_at' => now()]);
        $user->healthRecords()->create(['bmi' => 28, 'glucose' => 99, 'measured_at' => now()->subDay(), 'assessment_date' => now(), 'health_information_submitted_at' => now()]);
        $user->healthRecords()->create(['bmi' => 28, 'glucose' => 99, 'assessment_date' => now(), 'health_information_submitted_at' => now()]);
        $this->actingAs($user);

        $this->assertSame('Today: 0 of 4 completed.', $this->state()['groups'][0]['summary']);
        $valid = $this->measurement($user, 'blood_pressure', ['value_primary' => 120, 'value_secondary' => 80]);
        $this->assertTrue($this->items($this->state())['pressure']['completed']);
        $valid->delete();
        $this->assertFalse($this->items($this->state())['pressure']['completed']);
    }

    #[TestWith([CdcAssessment::MODEL])]
    #[TestWith([CdcLifestyleAssessment::MODEL])]
    public function test_only_successfully_saved_supported_assessments_complete_the_weekly_task(string $model): void
    {
        $this->freeze();
        $user = User::factory()->create();
        $this->assessment($user, '2026-11-22 15:59:59')->touch();
        $this->assessment($user, now()->toDateTimeString(), ['model_score' => null]);
        $this->assessment($user, now()->toDateTimeString(), ['predicted_outcome' => 2]);
        $this->assessment($user, now()->toDateTimeString(), ['model_name' => 'logistic_regression']);
        $this->actingAs($user)->withSession(['cdc_lifestyle_draft' => ['completed' => true]]);
        $this->assertFalse($this->items($this->state())['assessment']['completed']);

        $this->assessment($user, now()->toDateTimeString(), ['model_name' => $model]);

        $this->assertTrue($this->items($this->state())['assessment']['completed']);
        $this->assertFalse($this->items($this->state())['body']['completed']);
    }

    public function test_malaysia_day_and_monday_week_reset_separately_without_deleting_records(): void
    {
        $this->freeze('2026-11-25 15:59:59');
        $user = User::factory()->create();
        $this->measurement($user, 'blood_glucose', ['measured_at' => '2026-11-24 16:00:00']);
        $this->assessment($user, '2026-11-22 16:00:00');
        $this->actingAs($user);
        $this->assertTrue($this->items($this->state())['glucose']['completed']);
        $this->assertTrue($this->items($this->state())['assessment']['completed']);

        $this->travel(1)->seconds();
        $after = $this->state();
        $this->assertFalse($this->items($after)['glucose']['completed']);
        $this->assertTrue($this->items($after)['assessment']['completed']);
        $this->assertSame('2026-11-26|2026-11-23', $after['period_key']);
        $this->measurement($user, 'weight', ['measured_at' => '2026-11-25 16:00:00']);
        $this->assertTrue($this->items($this->state())['body']['completed']);
        $this->freeze('2026-11-29 16:00:00');
        $this->assertFalse($this->items($this->state())['assessment']['completed']);
        $this->assertSame('2026-11-30|2026-11-30', $this->state()['period_key']);
        $this->assessment($user, '2026-11-29 16:00:00');
        $this->assertTrue($this->items($this->state())['assessment']['completed']);
        $this->assertDatabaseCount('health_measurements', 2);
    }

    public function test_status_is_readonly_owned_and_controls_have_no_interactive_checkboxes(): void
    {
        $this->freeze();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        foreach (HealthMeasurement::TYPES as $type) {
            $this->measurement($other, $type);
        }
        $this->assessment($other, now()->toDateTimeString());
        $this->actingAs($owner);
        $state = $this->getJson(route('checklist.show', ['user_id' => $other->id, 'completed' => true]))->assertOk()->json();
        $this->assertSame('Today: 0 of 4 completed.', $state['groups'][0]['summary']);
        $this->postJson(route('checklist.show'), ['task' => 'glucose', 'completed' => true])->assertStatus(405);
        $response = $this->get(route('home'))->assertOk()->assertSee('Your checklist')->assertSee('Record blood glucose.')->assertSee('Record body measurements / BMI.');
        $this->assertSame(1, substr_count($response->getContent(), 'data-user-checklist '));
        $dom = new \DOMDocument;
        $dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(0, $xpath->query('//*[@data-user-checklist]//input | //*[@data-user-checklist]//*[@role="checkbox"]')->length);
        $this->assertSame(6, $xpath->query('//*[@data-checklist-item]//strong')->length);
        $this->assertSame(1, $xpath->query('//*[@id="user-checklist-panel" and @hidden]')->length);
        if ($directory = getenv('CHECKLIST_BROWSER_FIXTURES')) {
            if (! is_dir($directory)) {
                mkdir($directory, 0777, true);
            }
            file_put_contents($directory.'/checklist.html', $response->getContent());
            file_put_contents($directory.'/status.json', json_encode($state));
        }
    }

    public function test_controls_are_absent_from_public_authentication_admin_and_pdf_views(): void
    {
        $this->get('/')->assertOk()->assertDontSee('data-user-checklist');
        $this->get(route('login'))->assertOk()->assertDontSee('data-user-checklist');
        $this->getJson(route('checklist.show'))->assertUnauthorized();
        $article = EducationalArticle::forceCreate(['title' => 'Published article', 'summary' => 'Summary', 'body' => 'Body', 'published_at' => now()]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.education.show', $article))->assertOk()->assertDontSee('data-user-checklist');
        $this->getJson(route('checklist.show'))->assertRedirect(route('admin.dashboard'));
        $this->actingAs(User::factory()->create())->get(route('education.pdf', $article))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_unavailable_status_is_reported_without_fabricating_zero_progress(): void
    {
        $this->actingAs(User::factory()->create());
        Schema::drop('article_reading_activities');

        $this->getJson(route('checklist.show'))->assertStatus(503)->assertJsonStructure(['message'])->assertJsonMissingPath('groups');
        $this->get(route('home'))->assertOk()->assertSee('Your checklist is temporarily unavailable.')
            ->assertDontSee('Today: 0 of 4 completed.')->assertDontSee('This week: 0 of 2 completed.');
    }
}
