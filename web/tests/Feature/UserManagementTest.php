<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_and_normal_admin_can_view_the_user_list(): void
    {
        $user = User::factory()->create(['name' => 'Listed Member']);

        foreach ([User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN] as $role) {
            $response = $this->actingAs(User::factory()->create(['role' => $role]))
                ->get(route('admin.users.index'))
                ->assertOk()
                ->assertSee('User Management')
                ->assertSee(route('admin.users.index'), false)
                ->assertSee('Listed Member');

            $cacheControl = $response->headers->get('Cache-Control');
            $this->assertStringContainsString('private', $cacheControl);
            $this->assertStringContainsString('no-store', $cacheControl);
        }
    }

    public function test_guests_and_regular_users_cannot_view_user_management(): void
    {
        $this->get(route('admin.users.index'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create(['role' => User::ROLE_USER]))
            ->get(route('admin.users.index'))
            ->assertForbidden();
    }

    public function test_inactive_admins_cannot_view_user_management(): void
    {
        foreach ([User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => false]))
                ->get(route('admin.users.index'))
                ->assertForbidden();
        }
    }

    public function test_user_list_searches_name_and_email_case_insensitively(): void
    {
        User::factory()->create(['name' => 'Ahmad Rahman', 'email' => 'ahmad.rahman@example.test']);
        User::factory()->create(['name' => 'Other Member', 'email' => 'other@example.test']);

        $this->actingAs($this->admin())
            ->get(route('admin.users.index', ['search' => '  aHmAd rAh  ']))
            ->assertOk()
            ->assertSee('Ahmad Rahman')
            ->assertDontSee('Other Member');

        $this->get(route('admin.users.index', ['search' => 'EXAMPLE.TEST']))
            ->assertOk()
            ->assertSee('Ahmad Rahman')
            ->assertSee('Other Member');
    }

    public function test_user_list_filters_active_and_inactive_accounts(): void
    {
        User::factory()->create(['name' => 'Active Member', 'is_active' => true]);
        User::factory()->create(['name' => 'Inactive Member', 'is_active' => false]);

        $this->actingAs($this->admin())
            ->get(route('admin.users.index', ['status' => 'active']))
            ->assertOk()
            ->assertSee('Active Member')
            ->assertDontSee('Inactive Member');

        $this->get(route('admin.users.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertSee('Inactive Member')
            ->assertDontSee('Active Member');
    }

    public function test_user_list_filters_verified_and_unverified_accounts(): void
    {
        User::factory()->create(['name' => 'Verified Member', 'email_verified_at' => now()]);
        User::factory()->unverified()->create(['name' => 'Unverified Member']);

        $this->actingAs($this->admin())
            ->get(route('admin.users.index', ['verification' => 'verified']))
            ->assertOk()
            ->assertSee('Verified Member')
            ->assertDontSee('Unverified Member');

        $this->get(route('admin.users.index', ['verification' => 'unverified']))
            ->assertOk()
            ->assertSee('Unverified Member')
            ->assertDontSee('Verified Member');
    }

    public function test_search_and_filters_can_be_combined_and_statistics_stay_unfiltered(): void
    {
        User::factory()->create([
            'name' => 'Ahmad Active Verified', 'is_active' => true, 'email_verified_at' => now(),
        ]);
        User::factory()->create([
            'name' => 'Ahmad Inactive', 'is_active' => false, 'email_verified_at' => now(),
        ]);
        User::factory()->create([
            'name' => 'Other Active', 'is_active' => true, 'email_verified_at' => now(),
        ]);
        User::factory()->create(['role' => User::ROLE_ADMIN, 'name' => 'Ahmad Admin']);

        $this->actingAs($this->admin())
            ->get(route('admin.users.index', [
                'search' => 'Ahmad', 'status' => 'active', 'verification' => 'verified',
            ]))
            ->assertOk()
            ->assertSee('Ahmad Active Verified')
            ->assertDontSee('Ahmad Inactive')
            ->assertDontSee('Other Active')
            ->assertDontSee('Ahmad Admin')
            ->assertSeeInOrder(['Total Users', '>3</p>', 'Active Users', '>2</p>', 'Inactive Users', '>1</p>'], false);
    }

    public function test_only_regular_users_are_listed_and_admin_accounts_are_excluded(): void
    {
        User::factory()->create(['name' => 'Ordinary Member', 'role' => User::ROLE_USER]);
        User::factory()->create(['name' => 'Ordinary Admin', 'role' => User::ROLE_ADMIN]);
        User::factory()->create(['name' => 'CarePulse Super Admin', 'role' => User::ROLE_SUPER_ADMIN]);

        $this->actingAs($this->admin())
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Ordinary Member')
            ->assertDontSee('Ordinary Admin')
            ->assertDontSee('CarePulse Super Admin');
    }

    public function test_user_list_is_paginated_and_keeps_filters_in_page_links(): void
    {
        foreach (range(1, 16) as $number) {
            User::factory()->create([
                'name' => 'Paginated Member '.$number,
                'email_verified_at' => now(),
                'is_active' => true,
            ]);
        }

        $this->actingAs($this->admin())
            ->get(route('admin.users.index', [
                'search' => 'Paginated', 'status' => 'active', 'verification' => 'verified',
            ]))
            ->assertOk()
            ->assertSee('Paginated Member 16')
            ->assertDontSee('Paginated Member 1</td>')
            ->assertSee('search=Paginated', false)
            ->assertSee('status=active', false)
            ->assertSee('verification=verified', false)
            ->assertSee('page=2', false);

        $this->get(route('admin.users.index', [
            'search' => 'Paginated', 'status' => 'active', 'verification' => 'verified', 'page' => 2,
        ]))
            ->assertOk()
            ->assertSee('Paginated Member 1')
            ->assertDontSee('Paginated Member 16');
    }

    public function test_invalid_query_parameters_are_rejected(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.users.index', ['status' => 'administrator']))
            ->assertRedirect()
            ->assertSessionHasErrors('status');

        $this->get(route('admin.users.index', ['unexpected' => 'value']))
            ->assertRedirect()
            ->assertSessionHasErrors('unexpected');
    }

    public function test_authorised_admin_can_view_only_basic_user_details(): void
    {
        $user = User::factory()->create([
            'name' => 'Private Data Member',
            'email' => 'private-member@example.test',
            'health_goal' => 'SECRET_HEALTH_GOAL',
            'food_pattern' => 'SECRET_FOOD_PATTERN',
            'password' => 'PrivatePass123!',
        ]);
        $passwordHash = $user->getRawOriginal('password');

        $response = $this->actingAs($this->admin())
            ->get(route('admin.users.show', $user->id))
            ->assertOk()
            ->assertSee((string) $user->id)
            ->assertSee('Private Data Member')
            ->assertSee('private-member@example.test')
            ->assertSee('Registration Date')
            ->assertSee('Email Verification Status')
            ->assertSee('Account Status')
            ->assertDontSee('SECRET_HEALTH_GOAL')
            ->assertDontSee('SECRET_FOOD_PATTERN')
            ->assertDontSee($passwordHash)
            ->assertDontSee('PrivatePass123!')
            ->assertDontSee('Deactivate');

        $cacheControl = $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
    }

    public function test_admin_accounts_and_invalid_ids_return_not_found_in_user_details(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

        $this->actingAs($this->admin())
            ->get(route('admin.users.show', $admin->id))
            ->assertNotFound();

        $this->get(route('admin.users.show', $superAdmin->id))->assertNotFound();
        $this->get('/admin/users/99999999')->assertNotFound();
        $this->get('/admin/users/not-a-number')->assertNotFound();
    }

    public function test_get_requests_do_not_modify_user_accounts(): void
    {
        $user = User::factory()->create([
            'name' => 'Unchanged Member',
            'is_active' => false,
            'health_goal' => 'preserve this value',
        ]);
        $before = $user->fresh()->getRawOriginal();

        $this->actingAs($this->admin())->get(route('admin.users.index'))->assertOk();
        $this->get(route('admin.users.show', $user->id))->assertOk();

        $this->assertSame($before, $user->fresh()->getRawOriginal());
    }

    public function test_super_admin_can_deactivate_and_reactivate_regular_user_accounts(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $actor = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

        $this->actingAs($actor)
            ->patch(route('admin.users.deactivate', $user->id))
            ->assertRedirect(route('admin.users.show', $user->id))
            ->assertSessionHas('status', 'User account deactivated successfully.');
        $this->assertFalse($user->fresh()->is_active);

        $this->patch(route('admin.users.reactivate', $user->id))
            ->assertRedirect(route('admin.users.show', $user->id))
            ->assertSessionHas('status', 'User account reactivated successfully.');
        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_only_super_admins_can_change_user_account_status(): void
    {
        $user = User::factory()->create();

        foreach ([route('admin.users.deactivate', $user->id), route('admin.users.reactivate', $user->id)] as $url) {
            auth()->logout();
            $this->get(route('admin.users.show', $user->id))->assertRedirect(route('login'));
            $this->patch($url)->assertRedirect(route('login'));

            auth()->logout();
            $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
                ->patch($url)
                ->assertForbidden();

            auth()->logout();
            $this->actingAs(User::factory()->create(['role' => User::ROLE_USER]))
                ->patch($url)
                ->assertForbidden();
        }

        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_inactive_super_admin_cannot_change_user_account_status(): void
    {
        $user = User::factory()->create();
        $inactiveSuperAdmin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => false,
        ]);

        $this->actingAs($inactiveSuperAdmin)
            ->patch(route('admin.users.deactivate', $user->id))
            ->assertForbidden();

        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_admin_roles_invalid_ids_and_non_numeric_ids_cannot_be_targeted(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $actor = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

        foreach ([$admin, $superAdmin] as $protectedAccount) {
            $this->actingAs($actor)
                ->patch(route('admin.users.deactivate', $protectedAccount->id))
                ->assertNotFound();
            $this->patch(route('admin.users.reactivate', $protectedAccount->id))->assertNotFound();
        }

        $this->patch('/admin/users/99999999/deactivate')->assertNotFound();
        $this->patch('/admin/users/not-a-number/deactivate')->assertNotFound();
        $this->assertTrue($admin->fresh()->is_active);
        $this->assertTrue($superAdmin->fresh()->is_active);
    }

    public function test_repeated_deactivation_and_reactivation_are_safe_no_ops(): void
    {
        $user = User::factory()->create();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]));

        $this->patch(route('admin.users.deactivate', $user->id))->assertRedirect();
        $afterDeactivation = $user->fresh()->getRawOriginal();
        $this->patch(route('admin.users.deactivate', $user->id))
            ->assertSessionHas('status', 'This user account is already inactive.');
        $this->assertSame($afterDeactivation, $user->fresh()->getRawOriginal());

        $this->patch(route('admin.users.reactivate', $user->id))->assertRedirect();
        $afterReactivation = $user->fresh()->getRawOriginal();
        $this->patch(route('admin.users.reactivate', $user->id))
            ->assertSessionHas('status', 'This user account is already active.');
        $this->assertSame($afterReactivation, $user->fresh()->getRawOriginal());
    }

    public function test_status_change_preserves_account_fields_and_all_linked_health_data(): void
    {
        $user = User::factory()->create([
            'name' => 'Preserved User',
            'email' => 'preserved-user@example.test',
            'is_active' => true,
            'health_goal' => 'maintain_general_health',
        ]);
        $user->healthRecords()->create([
            'assessment_date' => now(), 'pregnancies' => 0, 'glucose' => 105,
            'blood_pressure' => 72, 'skin_thickness' => 20, 'insulin' => 80,
            'bmi' => 24, 'diabetes_pedigree_function' => 0.4, 'age' => 35,
        ]);
        $healthRecord = $user->healthRecords()->firstOrFail();
        $prediction = $user->predictionResults()->create([
            'health_record_id' => $healthRecord->id,
            'assessment_date' => now(), 'model_name' => 'test-model',
            'model_version' => 'test-v1', 'predicted_outcome' => 0,
            'probability_of_outcome_1' => 0.25,
        ]);
        $user->recommendations()->create([
            'prediction_result_id' => $prediction->id,
            'generated_at' => now(), 'preferences_snapshot' => ['health_goal' => 'test'],
            'rules_version' => 'test-v1', 'input_fingerprint' => str_repeat('a', 64),
        ]);
        $user->healthMeasurements()->create([
            'measurement_type' => 'weight', 'value_primary' => 68.5, 'unit' => 'kg',
            'measured_at' => now(),
        ]);
        $user->healthReports()->create([
            'start_date' => now()->toDateString(), 'end_date' => now()->toDateString(),
            'generated_at' => now(), 'report_snapshot' => ['test' => true],
        ]);
        $user->inAppNotifications()->create([
            'type' => 'test', 'deduplication_key' => 'preserve-notification',
            'title' => 'Preserve this notification', 'message' => 'Record remains.',
        ]);

        $accountBefore = $user->fresh()->getRawOriginal();
        $recordsBefore = [
            'health_records' => DB::table('health_records')->where('user_id', $user->id)->pluck('id')->all(),
            'prediction_results' => DB::table('prediction_results')->where('user_id', $user->id)->pluck('id')->all(),
            'recommendations' => DB::table('recommendations')->where('user_id', $user->id)->pluck('id')->all(),
            'health_measurements' => DB::table('health_measurements')->where('user_id', $user->id)->pluck('id')->all(),
            'health_reports' => DB::table('health_reports')->where('user_id', $user->id)->pluck('id')->all(),
            'in_app_notifications' => DB::table('in_app_notifications')->where('user_id', $user->id)->pluck('id')->all(),
        ];

        $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]))
            ->patch(route('admin.users.deactivate', $user->id))
            ->assertRedirect();

        $accountAfter = $user->fresh()->getRawOriginal();
        $accountBefore['is_active'] = 0;
        $this->assertSame($accountBefore, $accountAfter);
        $this->assertSame($recordsBefore, [
            'health_records' => DB::table('health_records')->where('user_id', $user->id)->pluck('id')->all(),
            'prediction_results' => DB::table('prediction_results')->where('user_id', $user->id)->pluck('id')->all(),
            'recommendations' => DB::table('recommendations')->where('user_id', $user->id)->pluck('id')->all(),
            'health_measurements' => DB::table('health_measurements')->where('user_id', $user->id)->pluck('id')->all(),
            'health_reports' => DB::table('health_reports')->where('user_id', $user->id)->pluck('id')->all(),
            'in_app_notifications' => DB::table('in_app_notifications')->where('user_id', $user->id)->pluck('id')->all(),
        ]);
    }

    public function test_inactive_users_cannot_log_in_or_use_protected_routes_but_can_log_out(): void
    {
        $user = User::factory()->create([
            'email' => 'inactive-member@example.test',
            'is_active' => false,
        ]);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertForbidden();
        $this->post(route('health-records.store'))->assertForbidden();
        $this->post(route('prediction.store'))->assertForbidden();
        $this->get(route('profile.settings.edit'))->assertForbidden();
        $this->get(route('recommendations.index'))->assertForbidden();
        $this->get(route('health-reports.index'))->assertForbidden();

        $unverifiedUser = User::factory()->unverified()->create(['is_active' => false]);
        $this->actingAs($unverifiedUser)
            ->get(route('verification.notice'))
            ->assertForbidden();
        $this->post(route('verification.send'))->assertForbidden();
        $signedUrl = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $unverifiedUser->id,
            'hash' => sha1($unverifiedUser->getEmailForVerification()),
        ]);
        $this->get($signedUrl)->assertForbidden();
        $this->assertNull($unverifiedUser->fresh()->email_verified_at);

        $this->get(route('password.request'))->assertRedirect(route('verification.notice'));
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_super_admin_sees_status_action_for_current_account_state_and_normal_admin_does_not(): void
    {
        $activeUser = User::factory()->create(['is_active' => true]);
        $inactiveUser = User::factory()->create(['is_active' => false]);

        $this->actingAs($this->admin())
            ->get(route('admin.users.show', $activeUser->id))
            ->assertOk()
            ->assertDontSee('Deactivate Account')
            ->assertDontSee('Reactivate Account');

        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $this->actingAs($superAdmin)
            ->get(route('admin.users.show', $activeUser->id))
            ->assertOk()
            ->assertSee('Deactivate Account')
            ->assertSee('Deactivate this user?')
            ->assertSee('Their existing health records and assessment results will be preserved.')
            ->assertDontSee('Reactivate Account');

        $this->get(route('admin.users.show', $inactiveUser->id))
            ->assertOk()
            ->assertSee('Reactivate Account')
            ->assertSee('Reactivate this user?')
            ->assertSee('subject to the normal email verification requirements.')
            ->assertDontSee('Deactivate Account');
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN]);
    }
}
