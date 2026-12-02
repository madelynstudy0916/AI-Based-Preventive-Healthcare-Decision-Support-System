<?php

namespace Tests\Feature;

use App\Mail\AssessmentReadyMail;
use App\Models\HealthReport;
use App\Models\PredictionResult;
use App\Models\User;
use App\Services\CdcAssessment;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithCdcAssessments;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class CdcPredictionTest extends TestCase
{
    use InteractsWithCdcAssessments, UsesFreshInMemoryDatabase;

    public function test_authenticated_assessment_collects_cdc_inputs_and_excludes_pima_questions(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/prediction')->assertOk()
            ->assertSee('Health Risk Assessment')->assertSee('Review Answers')->assertSee('Not sure what to answer?')
            ->assertSee('at least 100 cigarettes')->assertSee('outside your regular job')
            ->assertSee('4 sections')->assertSee('Required')
            ->assertDontSee('name="pregnancies"', false)->assertDontSee('name="glucose"', false)
            ->assertDontSee('name="insulin"', false)->assertDontSee('name="skin_thickness"', false);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->previewCdc('questionnaire', $response);
        foreach (['AnyHealthcare', 'NoDocbcCost', 'Education', 'Income', 'HvyAlcoholConsump', 'CholCheck', 'Stroke', 'HeartDiseaseorAttack', 'DiffWalk', 'MentHlth', 'PhysHlth'] as $excluded) {
            $response->assertDontSee('name="'.$excluded.'"', false);
        }
        $this->assertSame(5, substr_count($response->getContent(), 'data-assessment-step="'));
        $this->assertMatchesRegularExpression('/data-error-summary[^>]*role="alert"[^>]*hidden/', $response->getContent());
        $this->assertStringNotContainsString('aria-invalid="true"', $response->getContent());
    }

    public function test_guests_and_unverified_users_cannot_submit_or_view_results_and_research_stays_admin_only(): void
    {
        $this->get('/prediction')->assertRedirect(route('login'));
        $this->post('/prediction/review', $this->cdcInputs())->assertRedirect(route('login'));
        $this->post('/prediction')->assertRedirect(route('login'));
        $this->get('/prediction/results/1')->assertRedirect(route('login'));
        $this->get('/prediction/review')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())->get('/prediction')->assertRedirect(route('verification.notice'));
        $this->actingAs(User::factory()->create());
        $this->get('/admin/model-evaluation')->assertForbidden();
        $this->get('/research/model-evaluation')->assertForbidden();
    }

    public function test_review_maps_all_features_in_exact_order_without_calling_python(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $this->actingAs(User::factory()->create());
        $review = $this->post('/prediction/review', $this->cdcInputs())->assertOk()->assertSee('Generate My Assessment')
            ->assertSee('25.00 kg/m²')->assertSee('35–39 years')->assertSee('Edit lifestyle habits');
        $this->previewCdc('review', $review);
        $expected = ['HighBP' => 1, 'HighChol' => 0, 'BMI' => 25, 'Smoker' => 1,
            'PhysActivity' => 1, 'Fruits' => 1, 'Veggies' => 0, 'GenHlth' => 3, 'Sex' => 0, 'Age' => 4];
        $this->assertSame($expected, session('cdc_assessment.features'));
        $this->get('/prediction?section=lifestyle')->assertOk()->assertSee('data-start-section="lifestyle"', false)->assertSee('value="72.25"', false);
        Http::assertNothingSent();
        $this->assertDatabaseCount('prediction_results', 0);
    }

    public function test_female_male_age_bands_bmi_rounding_and_boundary_codes(): void
    {
        $this->actingAs(User::factory()->create());
        foreach ([18 => 1, 24 => 1, 25 => 2, 29 => 2, 30 => 3, 34 => 3, 35 => 4, 39 => 4, 40 => 5, 44 => 5, 45 => 6, 49 => 6, 50 => 7, 54 => 7, 55 => 8, 59 => 8, 60 => 9, 64 => 9, 65 => 10, 69 => 10, 70 => 11, 74 => 11, 75 => 12, 79 => 12, 80 => 13, 120 => 13] as $age => $band) {
            $this->post('/prediction/review', $this->cdcInputs(['age_years' => $age]))->assertOk();
            $this->assertSame($band, session('cdc_assessment.features.Age'));
        }
        foreach ([0, 1] as $sex) {
            $this->post('/prediction/review', $this->cdcInputs(['Sex' => $sex, 'height_cm' => 200, 'weight_kg' => 106]))->assertOk();
            $this->assertSame($sex, session('cdc_assessment.features.Sex'));
            $this->assertSame(26, session('cdc_assessment.features.BMI'));
        }
        foreach ([['GenHlth' => 1], ['GenHlth' => 5]] as $values) {
            $this->post('/prediction/review', $this->cdcInputs($values))->assertOk();
        }
    }

    public function test_incomplete_unknown_nonfinite_fractional_and_out_of_range_answers_are_rejected(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create());
        foreach (['Sex' => 'unknown', 'HighBP' => '', 'age_years' => 17, 'height_cm' => 0, 'weight_kg' => 'INF', 'GenHlth' => 6, 'Smoker' => 'unknown', 'Veggies' => 2] as $field => $value) {
            $this->post('/prediction/review', $this->cdcInputs([$field => $value]))->assertSessionHasErrors($field);
        }
        $this->post('/prediction/review', $this->cdcInputs(['age_years' => 35.5, 'Sex' => 0.5]))->assertSessionHasErrors(['age_years', 'Sex']);
        $this->post('/prediction/review', $this->cdcInputs(['Sex' => true]))->assertSessionHasErrors('Sex');
        $this->post('/prediction/review', $this->cdcInputs(['height_cm' => 250, 'weight_kg' => 20]))->assertSessionHasErrors('weight_kg');
        Http::assertNothingSent();
        $this->assertDatabaseCount('health_records', 0);
    }

    public function test_already_diagnosed_users_get_existing_care_guidance_without_inference(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create())->post('/prediction/review', ['diagnosed' => 'yes'])
            ->assertOk()->assertSee('Your existing care comes first')->assertSee('My health information')->assertDontSee('Generate My Assessment');
        $this->post('/prediction/review', $this->cdcInputs(['diagnosed' => 'unknown']))->assertOk()->assertSee('Generate My Assessment')
            ->assertSee('Previous diabetes or prediabetes diagnosis:')->assertSee('Not sure');
        $this->assertSame('unknown', session('cdc_assessment.inputs.diagnosed'));
        $this->assertArrayNotHasKey('diagnosed', session('cdc_assessment.features'));
        Http::assertNothingSent();
        $this->assertDatabaseCount('prediction_results', 0);
    }

    public function test_confirmed_review_calls_cdc_only_saves_encrypted_owned_result_and_is_idempotent(): void
    {
        Mail::fake();
        $this->freezeTime();
        $this->fakeCdc();
        $user = User::factory()->create();
        $this->actingAs($user);
        $token = $this->reviewCdc();
        $post = ['assessment_token' => $token, 'confirmed' => 1, 'user_id' => 999, 'model_version' => 'forged', 'score' => 1, 'predicted_outcome' => 0];
        $response = $this->post('/prediction', $post)->assertRedirect();
        $prediction = $user->predictionResults()->firstOrFail();
        $response->assertRedirect(route('prediction.show', $prediction->id));
        $this->assertSame(CdcAssessment::VERSION, $prediction->model_version);
        $this->assertSame(0.73, $prediction->model_score);
        $this->assertSame(0.5435921636671758, $prediction->classification_threshold);
        $this->assertCount(10, $prediction->feature_snapshot);
        $this->assertSame(25, $prediction->feature_snapshot['BMI']);
        $this->assertNull($prediction->healthRecord->glucose);
        $this->assertNull($prediction->healthRecord->pregnancies);
        $this->assertSame('cdc', $prediction->healthRecord->assessment_type);
        $raw = DB::table('prediction_results')->first();
        $this->assertStringNotContainsString('HighBP', $raw->input_snapshot);
        $this->assertStringNotContainsString('HighBP', $raw->feature_snapshot);
        $this->assertArrayNotHasKey('input_snapshot', $prediction->toArray());
        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:5001/predict/cdc' && array_keys($request->data()) === CdcAssessment::FEATURES && $request['Sex'] === 0);
        $this->post('/prediction', $post)->assertRedirect(route('prediction.show', $prediction->id));
        Http::assertSentCount(1);
        Mail::assertSentTimes(AssessmentReadyMail::class, 1);
        $this->assertDatabaseCount('health_records', 1);
        $this->assertDatabaseCount('prediction_results', 1);
        $this->assertDatabaseCount('in_app_notifications', 1);
        $this->assertFalse($user->inAppNotifications()->first()->data['higher_estimated_likelihood']);
        $resultView = $this->get($response->headers->get('Location'))->assertOk()->assertSee('CDC Logistic Regression')
            ->assertSee('Explain My AI Prediction')->assertSee('My Health Journey')->assertSee('My Next Steps')
            ->assertSee('Asia/Kuala_Lumpur')->assertSee('0.7300')->assertDontSee('you have diabetes');
        $this->previewCdc('result', $resultView);
    }

    public function test_submission_requires_review_and_consent_and_never_trusts_a_new_client_payload(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create());
        $this->post('/prediction', $this->cdcInputs())->assertSessionHasErrors(['assessment_token', 'confirmed']);
        $this->post('/prediction', ['assessment_token' => (string) Str::uuid(), 'confirmed' => 1])->assertRedirect(route('prediction.create'));
        $token = $this->reviewCdc();
        $this->post('/prediction', ['assessment_token' => $token])->assertSessionHasErrors('confirmed');
        $this->get('/prediction/review')->assertOk()->assertSee('Generate My Assessment');
        Http::assertNothingSent();
    }

    public function test_drafts_are_owner_scoped_and_remote_inference_addresses_are_blocked(): void
    {
        Http::fake();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $token = $this->reviewCdc();
        $this->actingAs(User::factory()->create())->get('/prediction/review')->assertRedirect(route('prediction.create'));
        $this->post('/prediction', ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect(route('prediction.create'));
        $this->actingAs($owner);
        config(['services.ml_api.url' => 'https://external.example.test']);
        $this->post('/prediction', ['assessment_token' => $token, 'confirmed' => 1])->assertStatus(503)->assertSee('local loopback HTTP address');
        Http::assertNothingSent();
        $this->assertDatabaseCount('prediction_results', 0);
    }

    public function test_offline_missing_and_invalid_model_responses_keep_review_and_save_nothing(): void
    {
        $this->actingAs(User::factory()->create());
        $token = $this->reviewCdc();
        $invalid = $this->cdcResponse();
        $invalid['model_version'] = 'pima';
        $badExplanation = $this->cdcResponse();
        $badExplanation['explanation']['contributions'][0]['value'] = 4;
        foreach ([Http::failedConnection(), Http::response(['code' => 'cdc_setup_required'], 503), Http::response($invalid), Http::response($badExplanation)] as $response) {
            Http::swap(new Factory);
            Http::fake(['127.0.0.1:5001/predict/cdc' => $response]);
            $this->post('/prediction', ['assessment_token' => $token, 'confirmed' => 1])->assertStatus(503)
                ->assertSee('assessment was saved.')->assertSee('Generate My Assessment');
        }
        $this->assertDatabaseCount('prediction_results', 0);
        $this->assertDatabaseCount('health_records', 0);
    }

    public function test_result_history_reports_and_compatible_comparisons_preserve_legacy_and_ownership(): void
    {
        Mail::fake();
        $this->freezeTime();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $legacyRecord = $owner->healthRecords()->create(['assessment_date' => now()->subDay(), 'glucose' => 120]);
        $legacy = $owner->predictionResults()->create(['health_record_id' => $legacyRecord->id, 'assessment_date' => now()->subDay(), 'model_name' => 'logistic_regression', 'model_version' => 'legacy-pima-1', 'predicted_outcome' => 1, 'probability_of_outcome_1' => 0.81]);
        $this->actingAs($owner);
        $this->fakeCdc(0.6);
        $this->submitCdc()->assertRedirect();
        $first = $owner->predictionResults()->latest('id')->first();
        $this->fakeCdc(0.5, ['HighBP' => 0]);
        $this->submitCdc(['HighBP' => 0])->assertRedirect();
        $second = $owner->predictionResults()->latest('id')->first();
        $this->get(route('prediction.show', $second->id))->assertOk()->assertSee('0.6000 → 0.5000')->assertSee('Reported high blood pressure')->assertSee('legacy-pima-1')
            ->assertSee('data-guide-page="results"', false)
            ->assertSee('data-guide-target="assessment-result-summary"', false)
            ->assertSee('data-guide-target="assessment-explanation"', false)
            ->assertSee('data-guide-target="assessment-recommendations"', false)
            ->assertSee('data-guide-topic-url="'.route('prediction.show', $second->id).'"', false);
        $this->get(route('prediction.show', $legacy->id))->assertOk()->assertSee('Legacy Pima')->assertSee('not stored')
            ->assertSee('data-guide-page="results"', false)
            ->assertSee('data-guide-target="assessment-result-summary"', false)
            ->assertSee('data-guide-target="assessment-explanation"', false)
            ->assertSee('data-guide-target="assessment-recommendations"', false);
        $this->get(route('health-records.index'))->assertOk()->assertSee('CDC Logistic Regression')->assertSee('Legacy Pima')->assertSee('legacy-pima-1');
        $this->get(route('dashboard'))->assertOk()->assertSee('Latest health assessment')->assertDontSee('CDC Logistic Regression');
        $range = ['start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addDay()->toDateString()];
        $this->get(route('health-reports.index', $range))
            ->assertOk()
            ->assertSee('Latest Assessment Snapshot')
            ->assertSee('CDC Logistic Regression')
            ->assertSee($second->model_version)
            ->assertSee('View Assessment Details')
            ->assertDontSee('Legacy Pima');
        $report = HealthReport::query()->where('user_id', $owner->id)->where('start_date', $range['start_date'])->firstOrFail();
        $this->get(route('health-reports.pdf', $report->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $first->update(['artifact_id' => str_repeat('c', 64)]);
        $this->get(route('prediction.show', $second->id))->assertOk()->assertSee('No previous CDC assessment with the same fitted model identity');
        $this->actingAs($other)->get(route('prediction.show', $second->id))->assertNotFound();
        $this->get('/health-records')->assertRedirect(route('my-health'));
        $this->assertDatabaseHas('prediction_results', ['id' => $legacy->id, 'model_version' => 'legacy-pima-1', 'probability_of_outcome_1' => 0.81]);
    }

    public function test_missing_schema_is_friendly_retains_review_and_saves_once_after_schema_is_available(): void
    {
        Mail::fake();
        $this->fakeCdc();
        $this->actingAs(User::factory()->create());
        $token = $this->reviewCdc();
        Schema::table('prediction_results', function ($table): void {
            $table->dropUnique(['assessment_token']);
            $table->dropColumn('assessment_token');
        });
        $this->post('/prediction', ['assessment_token' => $token, 'confirmed' => 1])->assertStatus(503)
            ->assertSee('Saving assessments is temporarily unavailable')->assertSee('No assessment was saved')
            ->assertSee('Generate My Assessment')->assertDontSee('SQLSTATE')->assertDontSee('Stack trace');
        $this->assertSame($token, session('cdc_assessment.token'));
        $this->assertDatabaseCount('health_records', 0);
        Http::assertNothingSent();
        Schema::table('prediction_results', fn ($table) => $table->uuid('assessment_token')->nullable()->unique());
        $this->post('/prediction', ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect();
        $this->post('/prediction', ['assessment_token' => $token, 'confirmed' => 1])->assertRedirect();
        $this->assertDatabaseCount('health_records', 1);
        $this->assertDatabaseCount('prediction_results', 1);
        Http::assertSentCount(1);
    }

    public function test_failed_persistence_rolls_back_the_health_record_and_does_not_expose_database_errors(): void
    {
        Mail::fake();
        $this->fakeCdc();
        $this->actingAs(User::factory()->create());
        $token = $this->reviewCdc();
        PredictionResult::creating(function (): void {
            throw new QueryException('sqlite', 'PRIVATE SQL', ['private answer'], new \PDOException('PRIVATE stack detail'));
        });
        try {
            $this->post('/prediction', ['assessment_token' => $token, 'confirmed' => 1])->assertStatus(503)
                ->assertSee('No assessment was saved')->assertDontSee('PRIVATE')->assertDontSee('SQLSTATE');
            $this->assertDatabaseCount('health_records', 0);
            $this->assertDatabaseCount('prediction_results', 0);
            Mail::assertNothingSent();
            Http::assertSentCount(1);
            $this->assertSame($token, session('cdc_assessment.token'));
        } finally {
            PredictionResult::flushEventListeners();
        }
    }

    public function test_uncertain_previous_diagnosis_is_preserved_without_becoming_an_eleventh_feature(): void
    {
        Mail::fake();
        $this->fakeCdc();
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->submitCdc(['diagnosed' => 'unknown'])->assertRedirect();
        $saved = $user->predictionResults()->firstOrFail();
        $this->assertSame('unknown', $saved->input_snapshot['diagnosed']);
        $this->assertCount(10, $saved->feature_snapshot);
        Http::assertSent(fn ($request) => ! array_key_exists('diagnosed', $request->data()) && count($request->data()) === 10);
    }

    public function test_server_validation_summary_preserves_answers_and_links_to_invalid_questions(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create())->from('/prediction')
            ->post('/prediction/review', $this->cdcInputs(['HighBP' => '', 'GenHlth' => '']))
            ->assertRedirect('/prediction')->assertSessionHasErrors(['HighBP', 'GenHlth']);
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get('/prediction')->assertOk()->assertSee('Please complete the required questions')
            ->assertSee('href="#question-HighBP"', false)->assertSee('href="#question-GenHlth"', false)
            ->assertSee('assessment-question-invalid')->assertSee('value="72.25"', false);
        Http::assertNothingSent();
    }

    public function test_older_21_feature_cdc_results_remain_accessible_and_are_not_compared_with_10_feature_scores(): void
    {
        Mail::fake();
        $owner = User::factory()->create();
        $oldRecord = $owner->healthRecords()->create(['assessment_type' => 'cdc', 'assessment_date' => now()->subDay(), 'bmi' => 25, 'age' => 35]);
        $features = array_fill_keys(CdcAssessment::LEGACY_FEATURES, 0);
        $features = array_replace($features, ['BMI' => 25, 'GenHlth' => 3, 'Age' => 4, 'Education' => 5, 'Income' => 6]);
        $old = $owner->predictionResults()->create([
            'health_record_id' => $oldRecord->id, 'assessment_date' => now()->subDay(), 'model_name' => CdcAssessment::MODEL,
            'model_version' => 'cdc-lr-21-v1.0.0', 'dataset_identifier' => 'sha256:'.str_repeat('a', 64),
            'artifact_id' => str_repeat('b', 64), 'model_score' => .8, 'classification_threshold' => .5740720171728746,
            'probability_of_outcome_1' => .8, 'predicted_outcome' => 1, 'feature_snapshot' => $features,
            'input_snapshot' => [...$this->cdcInputs(), 'Income' => 6, 'Education' => 5, 'AnyHealthcare' => 1],
        ]);
        $this->actingAs($owner);
        $this->get(route('prediction.show', $old->id))->assertOk()->assertSee('21 features')->assertSee('cdc-lr-21-v1.0.0')->assertSee('Education and income');
        $this->fakeCdc();
        $this->submitCdc()->assertRedirect();
        $latest = $owner->predictionResults()->latest('id')->first();
        $this->get(route('prediction.show', $latest->id))->assertOk()->assertSee('10 features')->assertSee('No previous CDC assessment with the same fitted model identity');
        $this->get('/health-records')->assertOk()->assertSee('10 features')->assertSee('21 features');
        $old->update(['model_score' => null, 'classification_threshold' => null, 'feature_snapshot' => null, 'input_snapshot' => null]);
        $this->get(route('prediction.show', $old->id))->assertOk()->assertSee('21 features')->assertSee('Not recorded')->assertDontSee('Validation threshold 0.000000');
        Http::assertSentCount(1);
    }

    public function test_actual_local_flask_model_submission_persistence_and_result_display(): void
    {
        $url = getenv('CAREPULSE_CDC_LIVE_TEST_URL');
        if (! is_string($url) || $url === '') {
            $this->markTestSkipped('Set CAREPULSE_CDC_LIVE_TEST_URL to the local test Flask service for this integration check.');
        }
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Mail::fake();
        Http::swap(new Factory);
        config(['services.ml_api.url' => $url]);
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->submitCdc(['diagnosed' => 'unknown'])->assertRedirect();
        $saved = $user->predictionResults()->firstOrFail();
        $metadata = json_decode(file_get_contents(base_path('../ML/models/cdc-10/metadata.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($metadata['artifact_id'], $saved->artifact_id);
        $this->assertSame($metadata['threshold'], $saved->classification_threshold);
        $this->assertSame(CdcAssessment::VERSION, $saved->model_version);
        $this->assertCount(10, $saved->explanation['contributions']);
        $this->assertSame('unknown', $saved->input_snapshot['diagnosed']);
        $this->get(route('prediction.show', $saved->id))->assertOk()->assertSee('10 features')->assertSee('Your assessment explained');
    }
}
