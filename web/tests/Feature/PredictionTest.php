<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DisplayTime;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class PredictionTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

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
            ->assertSee('not diagnoses');

        $this->get('/prediction')
            ->assertRedirect(route('login'));
    }

    public function test_prediction_form_defaults_measured_at_to_the_current_time(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->get('/prediction')
            ->assertOk()
            ->assertSee('name="measured_at"', false)
            ->assertSee('type="datetime-local"', false);

        $this->assertMatchesRegularExpression(
            '/name="measured_at"[^>]*value="\d{4}-\d{2}-\d{2}T\d{2}:\d{2}"/',
            $response->getContent()
        );
    }

    public function test_prediction_saves_only_the_selected_versioned_result_and_creates_assessment_alerts(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $this->actingAs($user);
        config(['services.ml_api.model_version' => 'test-artifact-2']);

        Http::fake([
            '127.0.0.1:5001/predict' => Http::response([
                'predictions' => [
                    'logistic_regression' => [
                        'predicted_outcome' => 1,
                        'probability_of_outcome_1' => 0.73,
                    ],
                    'random_forest' => [
                        'predicted_outcome' => 0,
                        'probability_of_outcome_1' => 0.24,
                    ],
                ],
            ]),
        ]);

        $response = $this->post('/prediction', self::MEASUREMENTS);
        $response->assertRedirect(route('health-reports.index', [
            'start_date' => DisplayTime::format(now(), 'Y-m-d'),
            'end_date' => DisplayTime::format(now(), 'Y-m-d'),
        ]));
        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee('Positive (1)')
            ->assertSee('Selected prototype estimate')
            ->assertDontSee('Logistic Regression')
            ->assertDontSee('Random Forest')
            ->assertSee('Pima Indians Diabetes dataset')
            ->assertSee('Pima Indian women aged 21 and older')
            ->assertSee('applicability to other populations has not been established');

        $this->assertDatabaseHas('health_records', [
            'user_id' => $user->id,
            'glucose' => 120,
            'age' => 35,
            'measured_at' => '2026-06-12 06:30:00',
        ]);
        $this->assertDatabaseCount('health_records', 1);
        $this->assertDatabaseCount('prediction_results', 1);
        $this->assertDatabaseHas('prediction_results', [
            'user_id' => $user->id,
            'model_name' => 'logistic_regression',
            'model_version' => 'test-artifact-2',
            'predicted_outcome' => 1,
            'probability_of_outcome_1' => 0.73,
        ]);
        $this->assertDatabaseMissing('prediction_results', [
            'user_id' => $user->id,
            'model_name' => 'random_forest',
        ]);
        $this->assertDatabaseCount('in_app_notifications', 1);
        $predictionResult = $user->predictionResults()->firstOrFail();
        $this->assertDatabaseHas('in_app_notifications', [
            'user_id' => $user->id,
            'type' => 'assessment_completed',
            'prediction_result_id' => $predictionResult->id,
            'deduplication_key' => "assessment-completed:{$predictionResult->id}",
        ]);
        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:5001/predict'
            && ! array_key_exists('measured_at', $request->data()));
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
            ->assertDontSee('Logistic Regression')
            ->assertDontSee('Random Forest')
            ->assertDontSee('199')
            ->assertDontSee('secret-version')
            ->assertDontSee('mislinked-version');

        $this->get(route('health-reports.index', [
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
        ]))
            ->assertOk()
            ->assertSee('120')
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
        $this->actingAs(User::factory()->create());

        $this->post('/prediction', array_merge(self::MEASUREMENTS, ['glucose' => 'not a number']))
            ->assertSessionHasErrors('glucose');

        Http::assertNothingSent();
        $this->assertDatabaseCount('health_records', 0);
        $this->assertDatabaseCount('prediction_results', 0);
    }

    public function test_out_of_dataset_range_values_are_rejected_without_api_calls_or_saving(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create());

        $this->post('/prediction', array_fill_keys([
            'pregnancies',
            'glucose',
            'blood_pressure',
            'skin_thickness',
            'insulin',
            'bmi',
            'diabetes_pedigree_function',
            'age',
        ], 1) + ['measured_at' => '2026-06-12T14:30'])
            ->assertSessionHasErrors([
                'glucose',
                'blood_pressure',
                'skin_thickness',
                'insulin',
                'bmi',
                'age',
            ]);

        $this->post('/prediction', array_merge(self::MEASUREMENTS, [
            'pregnancies' => 18,
            'glucose' => 200,
        ]))
            ->assertSessionHasErrors(['pregnancies', 'glucose']);

        Http::assertNothingSent();
        $this->assertDatabaseCount('health_records', 0);
        $this->assertDatabaseCount('prediction_results', 0);
    }

    public function test_zero_pregnancies_and_zero_missing_measurements_are_sent_to_the_api(): void
    {
        Mail::fake();
        Http::fake([
            '127.0.0.1:5001/predict' => Http::response([
                'predictions' => [
                    'logistic_regression' => [
                        'predicted_outcome' => 0,
                        'probability_of_outcome_1' => 0.2,
                    ],
                    'random_forest' => [
                        'predicted_outcome' => 0,
                        'probability_of_outcome_1' => 0.3,
                    ],
                ],
            ]),
        ]);
        $this->actingAs(User::factory()->create());

        $this->post('/prediction', [
            'pregnancies' => 0,
            'glucose' => 0,
            'blood_pressure' => 0,
            'skin_thickness' => 0,
            'insulin' => 0,
            'bmi' => 0,
            'diabetes_pedigree_function' => 0.5,
            'age' => 21,
            'measured_at' => '2026-06-12T10:00',
        ])->assertRedirect();

        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:5001/predict'
            && $request['pregnancies'] === 0
            && $request['glucose'] === 0
            && $request['blood_pressure'] === 0
            && $request['skin_thickness'] === 0
            && $request['insulin'] === 0
            && $request['bmi'] === 0
            && ! array_key_exists('measured_at', $request->data()));
        $this->assertDatabaseHas('health_records', [
            'pregnancies' => 0,
            'glucose' => 0,
            'age' => 21,
        ]);
    }

    public function test_api_errors_are_shown_without_saving_a_health_record(): void
    {
        Http::fake([
            '127.0.0.1:5001/predict' => Http::response(['error' => 'Unavailable'], 503),
        ]);
        $this->actingAs(User::factory()->create());

        $this->post('/prediction', self::MEASUREMENTS)
            ->assertOk()
            ->assertSee('prediction service returned an error (HTTP 503)');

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
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('user', $user->fresh()->role);
    }
}
