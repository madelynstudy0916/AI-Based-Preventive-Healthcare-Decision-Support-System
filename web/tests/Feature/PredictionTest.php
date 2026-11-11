<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DisplayTime;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\InteractsWithCdcAssessments;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class PredictionTest extends TestCase
{
    use InteractsWithCdcAssessments, UsesFreshInMemoryDatabase;

    private const MEASUREMENTS = [
        'pregnancies' => 2,
        'glucose' => 120,
        'blood_pressure' => 70,
        'skin_thickness' => 20,
        'insulin' => 80,
        'bmi' => 25.5,
        'diabetes_pedigree_function' => 0.5,
        'age' => 35,
        'measured_at' => '2026-06-12T14:30',
    ];

    public function test_homepage_is_preserved_and_prediction_page_requires_authentication(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('CarePulse')
            ->assertSee('CarePulse does not diagnose or replace advice from a qualified healthcare professional.');

        $this->get('/prediction')
            ->assertRedirect(route('login'));
    }

    public function test_prediction_form_collects_current_survey_answers_without_legacy_measurement_inputs(): void
    {
        $this->actingAs(User::factory()->create())->get('/prediction')->assertOk()
            ->assertSee('Health Risk Assessment')->assertSee('name="height_cm"', false)
            ->assertDontSee('name="measured_at"', false)->assertDontSee('name="pregnancies"', false);
    }

    public function test_prediction_saves_the_versioned_cdc_result_and_a_generic_completion_notice(): void
    {
        Mail::fake();
        $this->fakeCdc();
        $user = User::factory()->create();
        $this->actingAs($user);
        $response = $this->submitCdc()->assertRedirect();
        $prediction = $user->predictionResults()->firstOrFail();
        $response->assertRedirect(route('prediction.show', $prediction->id));
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('CDC Logistic Regression')->assertSee('0.7300');
        $this->assertDatabaseCount('health_records', 1);
        $this->assertDatabaseCount('prediction_results', 1);
        $this->assertDatabaseHas('prediction_results', ['user_id' => $user->id, 'model_name' => 'cdc_logistic_regression', 'model_version' => 'cdc-lr-10-v2.0.0']);
        $this->assertDatabaseHas('in_app_notifications', ['user_id' => $user->id, 'type' => 'assessment_completed', 'prediction_result_id' => $prediction->id]);
        Http::assertSentCount(1);
    }

    public function test_users_can_only_view_their_own_health_records_and_results(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $ownerRecord = $owner->healthRecords()->create([
            ...self::MEASUREMENTS,
            'assessment_date' => now(),
        ]);
        $owner->predictionResults()->create([
            'health_record_id' => $ownerRecord->id,
            'assessment_date' => now(),
            'model_name' => 'logistic_regression',
            'model_version' => 'test-1',
            'predicted_outcome' => 1,
            'probability_of_outcome_1' => 0.73,
        ]);

        $otherRecord = $otherUser->healthRecords()->create([
            ...self::MEASUREMENTS,
            'glucose' => 199,
            'assessment_date' => now(),
        ]);
        $otherUser->predictionResults()->create([
            'health_record_id' => $otherRecord->id,
            'assessment_date' => now(),
            'model_name' => 'random_forest',
            'model_version' => 'secret-version',
            'predicted_outcome' => 0,
            'probability_of_outcome_1' => 0.12,
        ]);
        $otherUser->predictionResults()->create([
            'health_record_id' => $ownerRecord->id,
            'assessment_date' => now(),
            'model_name' => 'random_forest',
            'model_version' => 'mislinked-version',
            'predicted_outcome' => 1,
            'probability_of_outcome_1' => 0.99,
        ]);

        $this->actingAs($owner)
            ->get(route('health-records.index'))
            ->assertOk()
            ->assertSee('120')
            ->assertSee('73.0%')
            ->assertSee('Legacy Pima')
            ->assertSee('Legacy Pima')
            ->assertDontSee('199')
            ->assertDontSee('secret-version')
            ->assertDontSee('mislinked-version');

        $this->get(route('health-reports.index', [
            'start_date' => DisplayTime::format(now(), 'Y-m-d'),
            'end_date' => DisplayTime::format(now(), 'Y-m-d'),
        ]))
            ->assertOk()
            ->assertSee('Latest Assessment Snapshot')
            ->assertSee('Higher estimated likelihood')
            ->assertDontSee('Positive (1)')
            ->assertDontSee('199')
            ->assertDontSee('secret-version');
    }

    public function test_result_page_requires_authentication(): void
    {
        $this->get(route('health-reports.index', [
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
        ]))->assertRedirect(route('login'));
    }

    public function test_invalid_measurements_are_rejected_without_calling_api_or_saving_records(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create())->post('/prediction/review', $this->cdcInputs(['weight_kg' => 'not a number']))->assertSessionHasErrors('weight_kg');
        Http::assertNothingSent();
        $this->assertDatabaseCount('health_records', 0);
        $this->assertDatabaseCount('prediction_results', 0);
    }

    public function test_out_of_dataset_range_values_are_rejected_without_api_calls_or_saving(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create())->post('/prediction/review', $this->cdcInputs(['age_years' => 17, 'GenHlth' => 6, 'Smoker' => 2]))->assertSessionHasErrors(['age_years', 'GenHlth', 'Smoker']);
        Http::assertNothingSent();
        $this->assertDatabaseCount('health_records', 0);
    }

    public function test_explicit_no_answers_are_sent_without_missing_value_substitution(): void
    {
        Mail::fake();
        $this->fakeCdc(0.2, ['HighBP' => 0]);
        $this->actingAs(User::factory()->create());
        $this->submitCdc(['HighBP' => 0])->assertRedirect();
        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:5001/predict/cdc'
            && $request['Sex'] === 0 && $request['HighBP'] === 0 && $request['Veggies'] === 0 && ! array_key_exists('pregnancies', $request->data()));
        $this->assertDatabaseHas('health_records', ['glucose' => null, 'pregnancies' => null]);
    }

    public function test_api_errors_are_shown_without_saving_a_health_record(): void
    {
        Http::fake(['127.0.0.1:5001/predict/cdc' => Http::response(['code' => 'cdc_setup_required'], 503)]);
        $this->actingAs(User::factory()->create());
        $this->submitCdc()->assertStatus(503)->assertSee('saved CDC model is unavailable');
        $this->assertDatabaseCount('health_records', 0);
        $this->assertDatabaseCount('prediction_results', 0);
    }

    public function test_registration_and_logout_use_the_existing_user_identity(): void
    {
        Mail::fake();

        $this->post(route('register.store'), [
            'name' => 'Shared User',
            'email' => 'shared@example.test',
            'password' => 'Strong-password1!',
            'password_confirmation' => 'Strong-password1!',
            'role' => 'admin',
        ])->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'shared@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('user', $user->role);

        $this->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_existing_account_can_log_in_with_the_shared_user_identity(): void
    {
        $user = User::factory()->create([
            'email' => 'existing@example.test',
            'password' => 'existing-password',
        ]);

        $this->post(route('login.store'), [
            'email' => 'existing@example.test',
            'password' => 'existing-password',
        ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('user', $user->fresh()->role);
    }
}
