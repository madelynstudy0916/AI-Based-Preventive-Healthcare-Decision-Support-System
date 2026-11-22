<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'CurrentPass123!';

    public function test_sqlite_foreign_key_enforcement_is_enabled_for_deletion_tests(): void
    {
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_guest_cannot_request_account_deletion(): void
    {
        $this->delete(route('profile.settings.account.destroy'), [
            'current_password' => self::PASSWORD,
            'confirmation' => 'DELETE',
        ])->assertRedirect(route('login'));
    }

    public function test_incorrect_password_and_confirmation_are_rejected(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);

        $this->actingAs($user)
            ->from(route('profile.settings.edit'))
            ->delete(route('profile.settings.account.destroy'), [
                'current_password' => 'WrongPassword123!',
                'confirmation' => 'DELETE',
            ])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasErrors(['current_password'], null, 'accountDeletion');

        $this->assertDatabaseHas('users', ['id' => $user->id]);

        $this->from(route('profile.settings.edit'))
            ->delete(route('profile.settings.account.destroy'), [
                'current_password' => self::PASSWORD,
                'confirmation' => 'delete',
            ])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasErrors(['confirmation'], null, 'accountDeletion');

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_user_deletion_removes_all_owned_rows_and_nested_recommendation_items(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $otherUser = User::factory()->create();
        $userData = $this->createPersonalData($user);
        $otherData = $this->createPersonalData($otherUser);

        $this->actingAs($user)
            ->delete(route('profile.settings.account.destroy'), [
                'current_password' => self::PASSWORD,
                'confirmation' => 'DELETE',
            ])
            ->assertRedirect('/')
            ->assertSessionHas('account_deleted', true);

        $this->get('/')
            ->assertOk()
            ->assertSee('Your CarePulse account and associated personal data have been deleted.')
            ->assertSee('role="status"', false);

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        foreach ([
            'health_records', 'health_measurements', 'prediction_results', 'recommendations',
            'recommendation_items', 'health_reports', 'in_app_notifications',
            'assessment_email_deliveries', 'health_update_reminder_deliveries',
            'notification_deliveries', 'educational_article_reviews',
        ] as $table) {
            $this->assertDatabaseMissing($table, ['id' => $userData[$table]]);
        }

        $this->assertDatabaseHas('users', ['id' => $otherUser->id]);
        foreach ($otherData as $table => $id) {
            if (in_array($table, ['educational_articles', 'recommendation_rules'], true)) {
                $this->assertDatabaseHas($table, ['id' => $id]);

                continue;
            }
            if ($table === 'educational_article_reviews') {
                $this->assertDatabaseHas($table, ['id' => $id, 'user_id' => $otherUser->id]);
            } else {
                $this->assertDatabaseHas($table, ['id' => $id]);
            }
        }
    }

    public function test_database_sessions_and_password_reset_token_are_removed(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        config(['session.driver' => 'database', 'session.connection' => null, 'session.table' => 'sessions']);
        DB::table('sessions')->insert([
            ['id' => 'account-session-one', 'user_id' => $user->id, 'ip_address' => null, 'user_agent' => null, 'payload' => 'one', 'last_activity' => time()],
            ['id' => 'account-session-two', 'user_id' => $user->id, 'ip_address' => null, 'user_agent' => null, 'payload' => 'two', 'last_activity' => time()],
        ]);
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => 'a-test-token-hash',
            'created_at' => now(),
        ]);

        $this->actingAs($user)
            ->delete(route('profile.settings.account.destroy'), [
                'current_password' => self::PASSWORD,
                'confirmation' => 'DELETE',
            ])
            ->assertRedirect('/')
            ->assertCookie(Auth::guard()->getRecallerName());

        $this->assertDatabaseMissing('sessions', ['id' => 'account-session-one']);
        $this->assertDatabaseMissing('sessions', ['id' => 'account-session-two']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertGuest();
    }

    public function test_deleted_account_cannot_sign_in_with_password_or_old_remember_cookie(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);

        $login = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => self::PASSWORD,
            'remember' => true,
        ])->assertRedirect(route('home'));
        $rememberCookie = $login->getCookie(Auth::guard()->getRecallerName());
        $this->assertNotNull($rememberCookie);

        $this->withCookie(Auth::guard()->getRecallerName(), $rememberCookie->getValue())
            ->delete(route('profile.settings.account.destroy'), [
                'current_password' => self::PASSWORD,
                'confirmation' => 'DELETE',
            ])->assertRedirect('/');

        $this->withCookie(Auth::guard()->getRecallerName(), $rememberCookie->getValue())
            ->get(route('profile.settings.edit'))
            ->assertRedirect(route('login'));

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ])->assertSessionHasErrors('email');
    }

    public function test_database_failure_rolls_back_user_and_dependent_cleanup(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $recordId = $this->createPersonalData($user)['health_records'];

        Schema::create('account_deletion_restrictors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
        });
        DB::table('account_deletion_restrictors')->insert(['user_id' => $user->id]);

        $this->actingAs($user)
            ->delete(route('profile.settings.account.destroy'), [
                'current_password' => self::PASSWORD,
                'confirmation' => 'DELETE',
            ])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasErrors(['account'], null, 'accountDeletion');

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('health_records', ['id' => $recordId, 'user_id' => $user->id]);
        $this->assertDatabaseHas('account_deletion_restrictors', ['user_id' => $user->id]);
    }

    public function test_administrators_do_not_get_the_self_service_delete_section_or_route_access(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->get(route('admin.profile.settings'))
            ->assertOk()
            ->assertDontSee('Delete My Account')
            ->assertDontSee('account-delete-dialog');

        $this->delete(route('profile.settings.account.destroy'), [
            'current_password' => self::PASSWORD,
            'confirmation' => 'DELETE',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_delete_section_renders_without_changing_existing_sections_in_light_and_dark_themes(): void
    {
        foreach (['light', 'dark'] as $theme) {
            $user = User::factory()->create(['theme_preference' => $theme]);

            $this->actingAs($user)
                ->get(route('profile.settings.edit'))
                ->assertOk()
                ->assertSee('data-theme="'.$theme.'"', false)
                ->assertSee('Account Information')
                ->assertSee('Change Email Address')
                ->assertSee('Change Password')
                ->assertSee('Delete your account?')
                ->assertSee('This action is permanent and cannot be undone.')
                ->assertSee('Your account and associated personal health information will be deleted.')
                ->assertSee('Delete My Account')
                ->assertSee('Delete Account')
                ->assertSee('data-account-delete-cancel', false)
                ->assertSee('data-account-delete-submit', false);
        }
    }

    /** @return array<string, int> */
    private function createPersonalData(User $user): array
    {
        $now = now();
        $timestamp = $now->toDateTimeString();
        $recordId = DB::table('health_records')->insertGetId([
            'user_id' => $user->id,
            'assessment_date' => $timestamp,
            'assessment_type' => 'legacy',
            'pregnancies' => 0,
            'glucose' => 100,
            'blood_pressure' => 70,
            'skin_thickness' => 20,
            'insulin' => 80,
            'bmi' => 24,
            'diabetes_pedigree_function' => 0.2,
            'age' => 30,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $predictionId = DB::table('prediction_results')->insertGetId([
            'user_id' => $user->id,
            'health_record_id' => $recordId,
            'assessment_date' => $timestamp,
            'model_name' => 'test-model',
            'model_version' => 'test-1',
            'predicted_outcome' => 0,
            'probability_of_outcome_1' => 0.1,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $articleId = DB::table('educational_articles')->insertGetId([
            'title' => 'Shared education article',
            'summary' => 'Shared content remains.',
            'body' => 'This educational content is shared by all users.',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $ruleId = DB::table('recommendation_rules')->insertGetId([
            'name' => 'Shared rule',
            'category' => 'lifestyle',
            'recommendation_text' => 'Shared guidance.',
            'education_article_id' => $articleId,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $recommendationId = DB::table('recommendations')->insertGetId([
            'user_id' => $user->id,
            'prediction_result_id' => $predictionId,
            'generated_at' => $timestamp,
            'preferences_snapshot' => '{}',
            'rules_version' => 'test',
            'input_fingerprint' => hash('sha256', (string) $user->id),
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $itemId = DB::table('recommendation_items')->insertGetId([
            'recommendation_id' => $recommendationId,
            'recommendation_rule_id' => $ruleId,
            'category' => 'lifestyle',
            'title' => 'Personal recommendation',
            'recommendation_text' => 'Personal text.',
            'explanation' => 'Personal explanation.',
            'education_article_id' => $articleId,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $measurementId = DB::table('health_measurements')->insertGetId([
            'user_id' => $user->id,
            'measurement_type' => 'weight',
            'value_primary' => 65,
            'unit' => 'kg',
            'measured_at' => $timestamp,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $reportId = DB::table('health_reports')->insertGetId([
            'user_id' => $user->id,
            'start_date' => $now->toDateString(),
            'end_date' => $now->toDateString(),
            'generated_at' => $timestamp,
            'report_snapshot' => '{}',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $notificationId = DB::table('in_app_notifications')->insertGetId([
            'user_id' => $user->id,
            'health_record_id' => $recordId,
            'prediction_result_id' => $predictionId,
            'type' => 'test',
            'deduplication_key' => 'test-'.$user->id,
            'title' => 'Personal notice',
            'message' => 'Personal notice body.',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $emailDeliveryId = DB::table('assessment_email_deliveries')->insertGetId([
            'user_id' => $user->id,
            'prediction_result_id' => $predictionId,
            'attempted_at' => $timestamp,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $reminderDeliveryId = DB::table('health_update_reminder_deliveries')->insertGetId([
            'user_id' => $user->id,
            'health_record_id' => $recordId,
            'interval_days' => 30,
            'cycle_number' => 1,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $notificationDeliveryId = DB::table('notification_deliveries')->insertGetId([
            'user_id' => $user->id,
            'type' => 'education_update',
            'deduplication_key' => 'test-'.$user->id,
            'in_app_notification_id' => $notificationId,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $reviewId = DB::table('educational_article_reviews')->insertGetId([
            'educational_article_id' => $articleId,
            'user_id' => $user->id,
            'rating' => 5,
            'feedback_text' => 'Personal feedback.',
            'reviewed_at' => $timestamp,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        return [
            'health_records' => $recordId,
            'health_measurements' => $measurementId,
            'prediction_results' => $predictionId,
            'recommendations' => $recommendationId,
            'recommendation_items' => $itemId,
            'health_reports' => $reportId,
            'in_app_notifications' => $notificationId,
            'assessment_email_deliveries' => $emailDeliveryId,
            'health_update_reminder_deliveries' => $reminderDeliveryId,
            'notification_deliveries' => $notificationDeliveryId,
            'educational_article_reviews' => $reviewId,
            'educational_articles' => $articleId,
            'recommendation_rules' => $ruleId,
        ];
    }
}
