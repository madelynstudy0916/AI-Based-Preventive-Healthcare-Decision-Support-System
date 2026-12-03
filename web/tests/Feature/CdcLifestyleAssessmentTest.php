<?php

namespace Tests\Feature;

use App\Models\Recommendation;
use App\Models\User;
use App\Services\CdcLifestyleAssessment;
use App\Services\PersonalisedRecommendationService;
use App\Support\DisplayTime;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class CdcLifestyleAssessmentTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cdc_assessment.driver' => 'lifestyle_rf']);
    }

    private function fixture(): array
    {
        return json_decode(file_get_contents(base_path('tests/Fixtures/cdc_lifestyle_contract.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    private function fakeService(?array $encoded = null, ?array $prediction = null): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['127.0.0.1:5001/encode/cdc/lifestyle' => Http::response($encoded ?? $this->fixture()['encoded']),
            '127.0.0.1:5001/predict/cdc/lifestyle' => Http::response($prediction ?? $this->fixture()['prediction'])]);
    }

    private function review(): string
    {
        $response = $this->post(route('prediction.review'), $this->fixture()['answers'])->assertOk();
        $this->preview('review', $response->getContent());

        return session('cdc_lifestyle_assessment.token');
    }

    private function preview(string $name, string $html): void
    {
        if (getenv('CAREPULSE_UI_PREVIEW') !== '1') {
            return;
        }
        $directory = storage_path('framework/testing/lifestyle-ui');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        $html = str_replace('http://127.0.0.1:8000', 'http://127.0.0.1:8766', $html);
        $html = preg_replace('/(<body[^>]*>)/', '$1<p class="notice">SOFTWARE TEST FIXTURE — synthetic answers and an isolated test account.</p>', $html, 1);
        file_put_contents($directory.'/'.$name.'.html', $html);
    }

    public function test_form_and_review_preserve_survey_categories_accessibility_and_feature_order(): void
    {
        $this->fakeService();
        $user = User::factory()->create();
        $this->actingAs($user);
        $response = $this->get(route('prediction.create'))->assertOk()->assertSee('Detailed Lifestyle Assessment')
            ->assertSee('data-rf-assessment', false)->assertSee('100% pure fruit juice')->assertSee('not serving sizes')
            ->assertSee('name="activities[1][code]"', false)->assertSee('value="88"', false)->assertSee('Walking for exercise')
            ->assertSee('aria-describedby', false)->assertDontSee('data-cdc-assessment', false)
            ->assertDontSee('Controlled FYP prototype')->assertSee('data-rf-progress-step', false)
            ->assertSee('data-rf-section-number', false)->assertSee('data-rf-select-glyph="check-circle"', false);
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(0, $xpath->query('//form[@id="rf-assessment"]//option[@value="unknown"]')->length);
        $this->assertSame(1, $xpath->query('//select[@id="rf-Sex"]/option[@value="0" and text()="Female"]')->length);
        $this->assertSame(1, $xpath->query('//select[@id="rf-HighBP"]/option[@value="0" and text()="No"]')->length);
        $this->preview('questionnaire', $response->getContent());
        $this->review();
        $draft = session('cdc_lifestyle_assessment');
        $this->assertSame($user->id, $draft['owner_id']);
        $this->assertSame(CdcLifestyleAssessment::FEATURES, array_keys($draft['features']));
        $this->assertSame(90, $draft['features']['ActivityMinutes']);
        $this->assertSame(1.64, $draft['features']['VegetableFrequency']);
        Http::assertSentCount(1);
        $this->assertDatabaseCount('prediction_results', 0);
    }

    public function test_confirmation_saves_encrypted_versioned_result_and_supports_reports_pdf_and_idempotency(): void
    {
        Mail::fake();
        $this->fakeService();
        $user = User::factory()->create();
        $this->actingAs($user);
        $token = $this->review();
        $this->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect();
        $saved = $user->predictionResults()->firstOrFail();
        $this->assertSame(CdcLifestyleAssessment::MODEL, $saved->model_name);
        $this->assertSame(CdcLifestyleAssessment::VERSION, $saved->model_version);
        $this->assertSame(CdcLifestyleAssessment::THRESHOLD, $saved->classification_threshold);
        $this->assertSame('not_available', $saved->explanation['method']);
        $this->assertSame(CdcLifestyleAssessment::SCHEMA, $saved->input_snapshot['_provenance']['schema_version']);
        $this->assertSame(CdcLifestyleAssessment::FEATURES, array_keys($saved->feature_snapshot));
        $this->assertStringNotContainsString('FRUITJU1', DB::table('prediction_results')->value('input_snapshot'));
        $this->assertStringNotContainsString('ActivityMinutes', DB::table('prediction_results')->value('feature_snapshot'));
        $this->assertDatabaseCount('health_records', 1);
        $this->assertDatabaseHas('in_app_notifications', ['prediction_result_id' => $saved->id, 'type' => 'assessment_completed']);
        $response = $this->get(route('prediction.show', $saved->id))->assertOk()->assertSee('CDC Detailed Lifestyle Random Forest')
            ->assertSee('Not a clinical probability')->assertSee('cannot rule out diabetes')->assertSee('90.00 moderate-equivalent min/week')
            ->assertSee('1.64 times/day')->assertDontSee('Strongest upward contributions')
            ->assertSee('data-guide-page="results"', false)
            ->assertSee('data-guide-target="assessment-result-summary"', false)
            ->assertSee('data-guide-target="assessment-explanation"', false)
            ->assertSee('data-guide-target="assessment-recommendations"', false)
            ->assertSee('data-guide-topic-url="'.route('prediction.show', $saved->id).'"', false);
        $this->preview('result', $response->getContent());
        $this->get(route('dashboard'))->assertOk()->assertSee('Latest health assessment')->assertDontSee('CDC Detailed Lifestyle Random Forest')->assertSee('Fruit frequency (including pure juice)')->assertSee('1.64')
            ->assertViewHas('latestCdcAssessment', fn ($item) => $item->id === $saved->id)
            ->assertViewHas('historyRows', fn ($rows) => $rows->every(fn ($row) => $row['selected_probability'] === null));
        $recommendationService = app(PersonalisedRecommendationService::class);
        $recommendation = $recommendationService->generateFor($user);

        $this->assertInstanceOf(Recommendation::class, $recommendation);
        $this->assertSame($user->id, $recommendation->user_id);
        $this->assertSame($saved->id, $recommendation->prediction_result_id);
        $this->assertSame('cdc_random_forest', $recommendation->predictionResult->model_name);

        $reusedRecommendation = $recommendationService->generateFor($user);
        $this->assertSame($recommendation->id, $reusedRecommendation->id);
        $this->assertDatabaseCount('recommendations', 1);
        config(['cdc_assessment.driver' => 'legacy_lr']);
        $this->get(route('prediction.show', $saved->id))->assertOk()->assertSee('CDC Detailed Lifestyle Random Forest');
        config(['cdc_assessment.driver' => 'lifestyle_rf']);
        $date = DisplayTime::format($saved->assessment_date, 'Y-m-d');
        $report = $this->get(route('health-reports.index', ['start_date' => $date, 'end_date' => $date]))->assertOk()
            ->assertSee('CDC Detailed Lifestyle Random Forest')->assertSee('1.64 times/day')
            ->assertSee('decision-support prototype')
            ->assertSee('This report is not a diagnosis or medical advice')
            ->assertSee('does not replace professional clinical assessment');
        $this->preview('report', $report->getContent());
        $pdf = $this->get(route('health-reports.pdf.period', [
            'start_date' => $date,
            'end_date' => $date,
            'report_type' => 'personal_summary',
        ]))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect(route('prediction.show', $saved->id));
        $this->assertDatabaseCount('prediction_results', 1);
        Http::assertSentCount(2);
    }

    public function test_unknown_and_partial_answers_are_rejected_without_api_requests(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        foreach (['HighChol' => 'unknown', 'age_years' => 100, 'activity_any' => 'unknown'] as $field => $value) {
            $answers = $this->fixture()['answers'];
            $answers[$field] = $value;
            $this->post(route('prediction.review'), $answers)->assertSessionHasErrors($field);
        }
        $answers = $this->fixture()['answers'];
        $answers['diet']['FRUIT1'] = ['mode' => 'unknown'];
        $this->post(route('prediction.review'), $answers)->assertSessionHasErrors('diet.FRUIT1.mode');
        Http::assertNothingSent();
        $this->assertDatabaseCount('prediction_results', 0);
    }

    public function test_known_no_and_never_skip_irrelevant_fields_while_known_diagnosis_routes_to_existing_care(): void
    {
        $answers = $this->fixture()['answers'];
        $answers['activity_any'] = 'no';
        $answers['diet']['FRUITJU1'] = ['mode' => 'never', 'count' => '99', 'period' => 'day'];
        $validated = app(CdcLifestyleAssessment::class)->validate($answers);
        $this->assertSame([], $validated['activities']);
        $this->assertSame(['mode' => 'never'], $validated['diet']['FRUITJU1']);
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create())->post(route('prediction.review'), ['diagnosed' => 'yes'])
            ->assertOk()->assertSee('Your existing care comes first');
        Http::assertNothingSent();
        $this->assertDatabaseCount('prediction_results', 0);
    }

    public function test_guest_unverified_admin_and_other_owner_access_remain_isolated(): void
    {
        $this->get(route('prediction.create'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())->get(route('prediction.create'))->assertRedirect(route('verification.notice'));
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('prediction.create'))->assertRedirect(route('admin.dashboard'));
        Mail::fake();
        $this->fakeService();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $token = $this->review();
        $this->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect();
        $saved = $owner->predictionResults()->firstOrFail();
        $this->actingAs(User::factory()->create())->get(route('prediction.show', $saved->id))->assertNotFound();
    }

    public function test_consent_and_expired_or_other_owner_drafts_cannot_trigger_prediction(): void
    {
        $this->fakeService();
        $this->actingAs(User::factory()->create());
        $token = $this->review();
        $this->post(route('prediction.store'), ['assessment_token' => $token])->assertSessionHasErrors('confirmed');
        $draft = session('cdc_lifestyle_assessment');
        $draft['created_at'] = now()->timestamp - 1801;
        $this->withSession(['cdc_lifestyle_assessment' => $draft])->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect(route('prediction.create'));
        $draft['created_at'] = now()->timestamp;
        $draft['owner_id'] += 1000;
        $this->withSession(['cdc_lifestyle_assessment' => $draft])->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect(route('prediction.create'));
        Http::assertSentCount(1);
        $this->assertDatabaseCount('prediction_results', 0);
    }

    public function test_equivalent_numeric_feature_types_are_accepted_but_changed_values_are_rejected(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->create());

        $encoded = $this->fixture()['encoded'];
        $prediction = $this->fixture()['prediction'];

        // Controlled synthetic values isolate the integer-versus-float contract.
        $encoded['features']['FruitFrequency'] = 2;
        $prediction['feature_values']['FruitFrequency'] = 2.0;

        $this->fakeService(encoded: $encoded, prediction: $prediction);
        $token = $this->review();

        $this->post(route('prediction.store'), [
            'assessment_token' => $token,
            'confirmed' => 1,
        ])->assertRedirect();

        $this->assertDatabaseCount('prediction_results', 1);

        // A genuinely different numerical value must still be rejected.
        $prediction['feature_values']['FruitFrequency'] = 3.0;

        $this->fakeService(encoded: $encoded, prediction: $prediction);
        $token = $this->review();

        $this->post(route('prediction.store'), [
            'assessment_token' => $token,
            'confirmed' => 1,
        ])->assertStatus(503)->assertSee('No assessment was saved');

        $this->assertDatabaseCount('prediction_results', 1);
    }

    public function test_invalid_model_contracts_fail_closed_without_saving_or_lr_fallback(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->create());
        foreach (['model_version' => 'cdc-lr-10-v2.0.0', 'threshold' => .5, 'artifact_id' => str_repeat('a', 64),
            'dataset_identifier' => 'sha256:'.str_repeat('a', 64), 'encoding_hash' => str_repeat('a', 64)] as $field => $value) {
            $prediction = $this->fixture()['prediction'];
            $prediction[$field] = $value;
            $this->fakeService(prediction: $prediction);
            $token = $this->review();
            $this->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertStatus(503)->assertSee('No assessment was saved');
            $this->assertDatabaseCount('prediction_results', 0);
            Http::assertSentCount(2);
        }
        $this->fakeService();
        $token = $this->review();
        Http::swap(new Factory);
        Http::fake(['127.0.0.1:5001/predict/cdc/lifestyle' => Http::response(['error' => 'Unavailable'], 503)]);
        $this->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertStatus(503);
        $this->assertSame($token, session('cdc_lifestyle_assessment.token'));
        $this->assertDatabaseCount('health_records', 0);
    }

    public function test_changed_raw_calculation_and_remote_service_hosts_are_rejected(): void
    {
        $encoded = $this->fixture()['encoded'];
        $encoded['encoder_signature'] = str_repeat('a', 64);
        $this->fakeService(encoded: $encoded);
        $this->actingAs(User::factory()->create())->post(route('prediction.review'), $this->fixture()['answers'])->assertStatus(503);
        $encoded = $this->fixture()['encoded'];
        $encoded['answers']['activity_any'] = 'no';
        $encoded['answers']['activities'] = [];
        $this->fakeService(encoded: $encoded);
        $this->actingAs(User::factory()->create())->post(route('prediction.review'), $this->fixture()['answers'])->assertStatus(503);
        config(['services.ml_api.url' => 'https://example.com']);
        $this->post(route('prediction.review'), $this->fixture()['answers'])->assertStatus(503)->assertSee('loopback');
        $this->assertDatabaseCount('prediction_results', 0);
    }

    public function test_configuration_rollback_and_production_guard_preserve_the_original_lr_form(): void
    {
        $this->actingAs(User::factory()->create());
        config(['cdc_assessment.driver' => 'legacy_lr']);
        $response = $this->get(route('prediction.create'))->assertOk()->assertSee('data-cdc-assessment', false)->assertDontSee('data-rf-assessment', false);
        $this->preview('legacy', $response->getContent());
        config(['cdc_assessment.driver' => 'lifestyle_rf']);
        $this->app->instance('env', 'production');
        try {
            $this->get(route('prediction.create'))->assertOk()->assertSee('data-cdc-assessment', false)->assertDontSee('data-rf-assessment', false);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_real_flask_encode_inference_persistence_and_result_when_enabled(): void
    {
        $url = getenv('CAREPULSE_CDC_LIVE_TEST_URL');
        if (! is_string($url) || $url === '') {
            $this->markTestSkipped('Enable the isolated local Flask test service for this integration check.');
        }
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Mail::fake();
        Http::swap(new Factory);
        config(['services.ml_api.url' => $url]);
        $user = User::factory()->create();
        $this->actingAs($user);
        $token = $this->review();
        $this->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect();
        $saved = $user->predictionResults()->firstOrFail();
        $this->assertSame(CdcLifestyleAssessment::VERSION, $saved->model_version);
        $this->assertSame(CdcLifestyleAssessment::ARTIFACT, $saved->artifact_id);
        $this->assertSame(CdcLifestyleAssessment::THRESHOLD, $saved->classification_threshold);
        $this->get(route('prediction.show', $saved->id))->assertOk()->assertSee('Review your saved lifestyle answers');
    }

    public function test_saved_result_attention_labels_normalize_answers_and_use_unrounded_snapshot_measurements(): void
    {
        Mail::fake();
        $this->fakeService();
        $user = User::factory()->create();
        $this->actingAs($user);
        $token = $this->review();
        $this->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect();
        $saved = $user->predictionResults()->firstOrFail();
        $inputs = $saved->input_snapshot;
        $inputs['HighBP'] = 'No';
        $inputs['HighChol'] = 'unknown';
        $inputs['Smoker'] = 1;
        $inputs['age_years'] = 19;
        $inputs['pregnant'] = 'no';
        $inputs['height_cm'] = 170;
        $inputs['weight_kg'] = 66.46;
        $saved->update(['predicted_outcome' => 0, 'input_snapshot' => $inputs, 'feature_snapshot' => [
            'HighBP' => 1, 'HighChol' => 0, 'BMI' => 23, 'Smoker' => 1, 'ActivityMinutes' => 149,
            'FruitFrequency' => .99, 'VegetableFrequency' => 1.00, 'GenHlth' => 3, 'Sex' => 0, 'Age' => 1,
        ]]);

        $this->get(route('prediction.show', $saved->id))->assertOk()
            ->assertSee('Diabetes not predicted')
            ->assertSee('Smoking history reported')
            ->assertSee('This does not establish whether you currently smoke.')
            ->assertSee('Non-work physical activity')
            ->assertSee('Less than once a day recorded.')
            ->assertSee('23.0 kg/m²')
            ->assertDontSee('High blood pressure reported')
            ->assertDontSee('High cholesterol reported')
            ->assertDontSee('Low vegetable frequency')
            ->assertDontSee('High BMI');

        $inputs['weight_kg'] = 66.47;
        $saved->update(['input_snapshot' => $inputs]);
        $this->get(route('prediction.show', $saved->id))->assertOk()->assertSee('Your calculated BMI meets or exceeds the adult review reference.');

        $features = $saved->feature_snapshot;
        $features['ActivityMinutes'] = 0;
        $features['FruitFrequency'] = 0;
        $features['VegetableFrequency'] = 0;
        $saved->update(['feature_snapshot' => $features]);
        $this->get(route('prediction.show', $saved->id))->assertOk()
            ->assertSee('No activity recorded')->assertSee('No fruit/juice consumption recorded.')
            ->assertSee('No vegetable consumption recorded.')->assertSee('0.00 moderate-equivalent min/week');

        unset($features['ActivityMinutes']);
        $saved->update(['feature_snapshot' => $features]);
        $this->get(route('prediction.show', $saved->id))->assertOk()
            ->assertSee('Some answers were not recorded.')->assertDontSee('No activity recorded');
    }

    public function test_history_links_require_compatible_calculation_and_calibration_identities(): void
    {
        Mail::fake();
        $this->fakeService();
        $user = User::factory()->create();
        $this->actingAs($user);
        $tokens = [];
        foreach ([1, 2] as $iteration) {
            $token = $this->review();
            $tokens[] = $token;
            $this->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect();
        }
        $this->assertNotSame($tokens[0], $tokens[1]);
        $this->assertDatabaseCount('prediction_results', 2);
        $first = $user->predictionResults()->oldest('id')->firstOrFail();
        $latest = $user->predictionResults()->latest('id')->firstOrFail();
        $this->get(route('prediction.show', $latest->id))->assertOk()->assertSee('Saved assessment comparison');
        $original = $first->input_snapshot;
        foreach (['calibration_status' => 'other-calibration', 'encoder_signature' => str_repeat('a', 64),
            'encoder_version' => 'other-encoder', 'schema_version' => 'other-schema'] as $field => $value) {
            $changed = $original;
            $changed['_provenance'][$field] = $value;
            $first->update(['input_snapshot' => $changed]);
            $this->get(route('prediction.show', $latest->id))->assertOk()->assertSee('No previous compatible detailed assessment')->assertDontSee('Saved assessment comparison');
        }
        $first->update(['input_snapshot' => $original]);
        $first->update(['classification_threshold' => sprintf('%.17g', CdcLifestyleAssessment::THRESHOLD + 1e-8)]);
        $this->get(route('prediction.show', $latest->id))->assertOk()->assertSee('No previous compatible detailed assessment');
        $first->update(['classification_threshold' => sprintf('%.17g', CdcLifestyleAssessment::THRESHOLD)]);
        config(['cdc_assessment.driver' => 'legacy_lr']);
        $this->get(route('prediction.show', $latest->id))->assertOk()->assertSee('Saved assessment comparison');
    }

    public function test_history_compares_the_stored_threshold_without_a_float_round_trip(): void
    {
        Mail::fake();
        $this->fakeService();
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach ([1, 2] as $iteration) {
            $token = $this->review();
            $this->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect();
        }

        $previous = $user->predictionResults()->oldest('id')->firstOrFail();
        $current = $user->predictionResults()->latest('id')->firstOrFail();
        $user->predictionResults()->whereIn('id', [$previous->id, $current->id])
            ->update(['classification_threshold' => '0.342741597786385']);
        $previous->refresh();
        $current->refresh();
        $this->assertSame(
            DB::table('prediction_results')->where('id', $previous->id)->value('classification_threshold'),
            DB::table('prediction_results')->where('id', $current->id)->value('classification_threshold')
        );
        $this->get(route('prediction.show', $current->id))->assertOk()
            ->assertSee('Saved assessment comparison')
            ->assertDontSee('No previous compatible detailed assessment');

        $previous->update(['classification_threshold' => 0.3427416]);
        $this->get(route('prediction.show', $current->id))->assertOk()
            ->assertSee('No previous compatible detailed assessment')
            ->assertDontSee('Saved assessment comparison');
    }

    public function test_recorded_lifestyle_profile_uses_attention_rules_and_preserves_unknown_states(): void
    {
        Mail::fake();
        $this->fakeService();
        $user = User::factory()->create();
        $this->actingAs($user);
        $token = $this->review();
        $this->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect();
        $saved = $user->predictionResults()->firstOrFail();
        $baseInputs = array_replace($saved->input_snapshot, ['age_years' => 30, 'height_cm' => 165, 'weight_kg' => 70,
            'pregnant' => 'no', 'activity_any' => 'yes', 'HighBP' => 0, 'HighChol' => 0, 'Smoker' => 0]);
        $baseFeatures = array_replace($saved->feature_snapshot, ['ActivityMinutes' => 0, 'FruitFrequency' => .14, 'VegetableFrequency' => 1.72]);
        $cases = [
            'reference example' => [[], [], [1, 1, 1, 0]],
            'all false at boundaries' => [['weight_kg' => 60], ['ActivityMinutes' => 150, 'FruitFrequency' => 1, 'VegetableFrequency' => 1], [0, 0, 0, 0]],
            'all true' => [[], ['ActivityMinutes' => 149, 'FruitFrequency' => .99, 'VegetableFrequency' => .99], [1, 1, 1, 1]],
            'BMI inapplicable at eighteen' => [['age_years' => 18], [], [null, 1, 1, 0]],
            'BMI inapplicable during pregnancy' => [['pregnant' => 'yes'], [], [null, 1, 1, 0]],
            'missing pregnancy status' => [['pregnant' => null], [], [null, 1, 1, 0]],
            'missing age' => [['age_years' => null], [], [null, 1, 1, 0]],
            'missing height' => [['height_cm' => null], [], [null, 1, 1, 0]],
            'missing dietary snapshot' => [['diet' => []], [], [1, 1, 1, 0]],
            'missing activity' => [[], ['ActivityMinutes' => null], [1, null, 1, 0]],
            'boolean false is not a zero measurement' => [[], ['ActivityMinutes' => false], [1, null, 1, 0]],
            'explicit No without minutes' => [['activity_any' => 'no'], ['ActivityMinutes' => null], [1, 1, 1, 0]],
            'refused food answers' => [[], ['FruitFrequency' => 'refused', 'VegetableFrequency' => false], [1, 1, null, null]],
            'absent fields' => [['height_cm' => null], ['ActivityMinutes' => null, 'FruitFrequency' => null, 'VegetableFrequency' => null], [null, null, null, null]],
        ];
        foreach ($cases as $case => [$inputs, $features, $expected]) {
            $snapshot = array_replace($baseInputs, $inputs);
            $measurements = array_replace($baseFeatures, $features);
            // Null overrides also exercise genuinely absent saved fields.
            $snapshot = array_filter($snapshot, fn ($value) => $value !== null);
            $measurements = array_filter($measurements, fn ($value) => $value !== null);
            $saved->update(['input_snapshot' => $snapshot, 'feature_snapshot' => $measurements]);
            $response = $this->get(route('prediction.show', $saved->id))->assertOk();
            $data = $response->viewData('resultData');
            $this->assertSame($expected, array_column($data['flags'], 'value'), $case);
            foreach ($data['flags'] as $index => $flag) {
                $this->assertSame($expected[$index] === 1, $flag['status'] === 'Review suggested', $case);
            }
            $response->assertDontSee('data-profile-fill', false);
            foreach ($data['flags'] as $flag) {
                $this->assertContains($flag['value'], [0, 1, null], true);
            }
            if ($expected[0] === null) {
                $response->assertDontSee('data-flag="bmi"', false);
            }
            if ($expected === [null, null, null, null]) {
                $response->assertDontSee('data-profile-segment', false);
            }
            if ($expected === [0, 0, 0, 0]) {
                $this->assertSame(4, substr_count($response->getContent(), 'cx="210" cy="170"'));
            }
            $this->assertSame($saved->predicted_outcome, $data['class'], $case);
        }
        Http::assertSentCount(2);
    }

    public function test_comparison_maps_saved_dates_and_snapshot_values_without_fabricating_activity(): void
    {
        Mail::fake();
        $this->fakeService();
        $user = User::factory()->create();
        $this->actingAs($user);
        $records = [];
        foreach ([['2026-11-13T17:11', 22.0, 60], ['2026-11-14T12:03', 25.7, 70]] as [$date, $bmi, $weight]) {
            $token = $this->review();
            $this->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect();
            $saved = $user->predictionResults()->latest('id')->firstOrFail();
            $saved->update(['assessment_date' => DisplayTime::localToUtc($date),
                'input_snapshot' => array_replace($saved->input_snapshot, ['age_years' => 30, 'height_cm' => 165, 'weight_kg' => $weight, 'activity_any' => 'no', 'HighBP' => 0, 'HighChol' => 0, 'Smoker' => 0]),
                'feature_snapshot' => array_replace($saved->feature_snapshot, ['ActivityMinutes' => 0, 'FruitFrequency' => .14, 'VegetableFrequency' => 1.72])]);
            $saved->healthRecord->update(['bmi' => $bmi]);
            $records[] = $saved;
        }
        $response = $this->get(route('prediction.show', $saved->id))->assertOk()
            ->assertSee('13 Nov 2026, 5:11 PM')->assertSee('14 Nov 2026, 12:03 PM')
            ->assertSee('0.14 times/day')->assertSee('1.72 times/day');
        // Linked records are intentionally inconsistent: the immutable input snapshot wins.
        $this->assertEqualsWithDelta(60 / (1.65 ** 2), $response->viewData('chartRecords')[0]['bmi'], .00001);
        $this->assertEqualsWithDelta(70 / (1.65 ** 2), $response->viewData('chartRecords')[1]['bmi'], .00001);
        $this->assertSame([null, 1, 1, 0], array_column($response->viewData('resultData')['flags'], 'value'));
        $this->assertSame('0.00 min/week', $response->viewData('comparison')[4]['current']);
        $this->preview('charts-follow-up', $response->getContent());
        $single = $this->get(route('prediction.show', $records[0]->id))->assertOk()
            ->assertSee('A second compatible assessment will enable comparison.');
        $this->assertCount(1, $single->viewData('chartRecords'));

        $token = $this->review();
        $this->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect();
        $third = $user->predictionResults()->latest('id')->firstOrFail();
        $third->update(['assessment_date' => DisplayTime::localToUtc('2026-11-15T10:00')]);
        $multiple = $this->get(route('prediction.show', $third->id))->assertOk()->assertDontSee('Two-assessment comparison');
        $this->assertSame([$records[0]->id, $records[1]->id, $third->id], array_column($multiple->viewData('chartRecords'), 'id'));

        $records[0]->update(['classification_threshold' => .9]);
        $filtered = $this->get(route('prediction.show', $third->id))->assertOk()->assertDontSee('Other historical assessments (not compared)');
        $this->assertSame([$records[1]->id, $third->id], array_column($filtered->viewData('chartRecords'), 'id'));
        $records[1]->update(['assessment_date' => DisplayTime::localToUtc('2026-11-16T10:00')]);
        $this->assertCount(1, $this->get(route('prediction.show', $third->id))->assertOk()->viewData('chartRecords'));
        $this->actingAs(User::factory()->create())->get(route('prediction.show', $third->id))->assertNotFound();
    }

    public function test_attention_icons_follow_saved_conditions_and_inapplicable_bmi_has_no_chart_point(): void
    {
        Mail::fake();
        $this->fakeService();
        $user = User::factory()->create();
        $this->actingAs($user);
        $token = $this->review();
        $this->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect();
        $saved = $user->predictionResults()->firstOrFail();
        $saved->update(['input_snapshot' => array_replace($saved->input_snapshot, ['pregnant' => true, 'HighBP' => 1, 'HighChol' => 1, 'Smoker' => 1]),
            'feature_snapshot' => array_replace($saved->feature_snapshot, ['VegetableFrequency' => 0])]);
        $response = $this->get(route('prediction.show', $saved->id))->assertOk()->assertDontSee('High BMI')
            ->assertSee('Pregnancy was recorded; this adult BMI reference is not applicable during pregnancy.')->assertDontSee('data-flag="bmi"', false);
        $icons = array_column($response->viewData('resultData')['labels'], 'icon', 'title');
        $this->assertSame('heart-pulse', $icons['High blood pressure reported']);
        $this->assertSame('droplet', $icons['High cholesterol reported']);
        $this->assertSame('cigarette', $icons['Smoking history reported']);
        $this->assertSame('leaf', $response->viewData('resultData')['flags'][3]['icon']);
    }

    public function test_result_explains_bmi_eligibility_and_has_one_history_link_inside_comparison(): void
    {
        Mail::fake();
        $this->fakeService();
        $user = User::factory()->create();
        $this->actingAs($user);
        $token = $this->review();
        $this->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect();
        $saved = $user->predictionResults()->firstOrFail();
        $original = $saved->input_snapshot;
        $originalFeatures = $saved->feature_snapshot;
        $saved->healthRecord->update(['bmi' => 88, 'age' => 60]);
        $response = $this->get(route('prediction.show', $saved->id))->assertOk()
            ->assertSee('25.00 kg/m²')->assertSee('Pregnancy status was not recorded.')
            ->assertDontSee('Labels are rule-based summaries of recorded answers')
            ->assertDontSee('Other historical assessments (not compared)')
            ->assertDontSee('view the previous result');
        $this->assertNull($response->viewData('resultData')['flags'][0]['value']);
        $this->assertSame($original, $saved->fresh()->input_snapshot);
        $this->assertSame($originalFeatures, $saved->fresh()->feature_snapshot);
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//a[contains(@href, "#assessment-history")]')->length);
        $this->assertSame(1, $xpath->query('//section[@aria-labelledby="changes-heading"]//a[contains(@href, "#assessment-history")]')->length);
        $this->assertSame(4, $xpath->query('//article[@data-review-state]//details/summary')->length);
        $this->assertSame(4, $xpath->query('//article[@data-review-state]//summary[@aria-controls]')->length);
        $this->assertSame(4, $xpath->query('//article[@data-review-state]//div[@role="region" and @aria-labelledby]')->length);
        $this->preview('result', $response->getContent());
        foreach ([['age_years' => null, 'pregnant' => 'no'], ['age_years' => 18, 'pregnant' => 'no'], ['pregnant' => 'yes']] as $changes) {
            $saved->update(['input_snapshot' => array_replace($original, $changes)]);
            $data = $this->get(route('prediction.show', $saved->id))->assertOk()->viewData('resultData');
            $this->assertEqualsWithDelta(25.0, $data['bmi'], .000001);
            $this->assertNull($data['flags'][0]['value']);
            $this->assertNotEmpty($data['flags'][0]['explanation']);
        }
    }

    public function test_comparison_uses_dates_instead_of_insertion_order_and_rejects_missing_contracts(): void
    {
        Mail::fake();
        $this->fakeService();
        $user = User::factory()->create();
        $this->actingAs($user);
        $records = [];
        foreach (['2026-11-20T12:00', '2026-11-19T12:00', '2026-11-18T12:00', '2026-11-21T12:00'] as $date) {
            $token = $this->review();
            $this->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect();
            $saved = $user->predictionResults()->latest('id')->firstOrFail();
            $saved->update(['assessment_date' => DisplayTime::localToUtc($date)]);
            $records[] = $saved;
        }
        [$current, $nearest, $older, $future] = $records;
        $nearest->update(['predicted_outcome' => 1]);
        $response = $this->get(route('prediction.show', $current->id))->assertOk();
        $this->assertSame($nearest->id, $response->viewData('previous')->id);
        $this->assertSame('Changed', $response->viewData('comparison')[0]['difference']);
        $this->assertNotContains($future->id, array_column($response->viewData('chartRecords'), 'id'));
        $this->preview('comparison', $response->getContent());
        $original = $nearest->input_snapshot;
        foreach (['schema_version', 'encoder_version', 'encoder_signature', 'recall_period', 'calibration_status'] as $field) {
            $inputs = $original;
            unset($inputs['_provenance'][$field]);
            $nearest->update(['input_snapshot' => $inputs]);
            $this->assertSame($older->id, $this->get(route('prediction.show', $current->id))->assertOk()->viewData('previous')->id);
        }
        $nearest->update(['input_snapshot' => $original, 'feature_snapshot' => ['ActivityMinutes' => 90]]);
        $this->assertSame($older->id, $this->get(route('prediction.show', $current->id))->assertOk()->viewData('previous')->id);
        $inputs = $current->input_snapshot;
        unset($inputs['_provenance']['schema_version']);
        $current->update(['input_snapshot' => $inputs]);
        $this->get(route('prediction.show', $current->id))->assertOk()->assertViewHas('previous', null);
        $this->assertDatabaseCount('prediction_results', 4);
        $this->actingAs(User::factory()->create())->get(route('prediction.show', $current->id))->assertNotFound();
    }

    public function test_admin_preserves_original_experiments_and_loads_bounded_results_without_prediction(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('research.model-evaluation'))
            ->assertOk()->assertSee('Lifestyle Feature Representation Experiment')->assertSee('Final bounded RF validation')
            ->assertSee('Logistic Regression — 21 features')->assertSee('Random Forest — 10 features')
            ->assertSee('19,996')->assertSee('21,655')->assertSee(CdcLifestyleAssessment::VERSION)
            ->assertSee(sprintf('%.17g', CdcLifestyleAssessment::THRESHOLD))
            ->assertSee('not independent confirmation')->assertSee('not adequately calibrated');
        Http::assertNothingSent();
        $this->assertDatabaseCount('prediction_results', 0);
        config(['cdc_assessment.bounded_results_directory' => base_path('tests/Fixtures/absent-bounded')]);
        $this->get(route('research.model-evaluation'))->assertOk()->assertSee('Bounded validation results unavailable')
            ->assertSee('Lifestyle Feature Representation Experiment')->assertSee('Logistic Regression — 21 features');
    }
}
