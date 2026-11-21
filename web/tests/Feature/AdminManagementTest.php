<?php

namespace Tests\Feature;

use App\Models\EducationalArticle;
use App\Models\User;
use Database\Seeders\PromoteExistingAdminToSuperAdmin;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role = User::ROLE_USER, array $attributes = []): User
    {
        return User::factory()->create(array_merge(['role' => $role], $attributes));
    }

    public function test_both_admin_roles_can_access_existing_admin_features(): void
    {
        foreach ([User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN] as $role) {
            $account = $this->account($role);
            $this->assertSame($role, $account->fresh()->role);
            $this->assertTrue($account->isAdmin());
            $this->assertTrue($account->fresh()->is_active);
            $this->actingAs($account)
                ->get(route('admin.dashboard'))->assertOk()->assertSee('Admin Dashboard');
            $this->get(route('admin.articles.index'))->assertOk();
        }
    }

    public function test_only_super_admin_can_open_management_and_normal_admin_cannot_see_link(): void
    {
        $this->actingAs($this->account(User::ROLE_SUPER_ADMIN))
            ->get(route('admin.admins.index'))->assertOk()->assertSee('Admin Management')
            ->assertSee('Protected account')->assertSee('Create Admin');

        $this->actingAs($this->account(User::ROLE_ADMIN))
            ->get(route('admin.admins.index'))->assertForbidden();
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee(route('admin.admins.index'));

        $this->actingAs($this->account())
            ->get(route('admin.admins.index'))->assertForbidden();
    }

    public function test_admin_management_statistics_count_all_admin_roles_and_exclude_regular_users(): void
    {
        $this->account(User::ROLE_ADMIN, ['name' => 'Active Admin', 'is_active' => true]);
        $this->account(User::ROLE_ADMIN, ['name' => 'Inactive Admin', 'is_active' => false]);
        $this->account(User::ROLE_SUPER_ADMIN, ['name' => 'Inactive Super Admin', 'is_active' => false]);
        $this->account(User::ROLE_USER, ['name' => 'Regular User', 'is_active' => true]);
        $this->account(User::ROLE_USER, ['name' => 'Inactive Regular User', 'is_active' => false]);

        $this->actingAs($this->account(User::ROLE_SUPER_ADMIN))
            ->get(route('admin.admins.index', ['search' => 'no matching account', 'status' => 'inactive']))
            ->assertOk()
            ->assertSeeInOrder([
                'Total Admins', '>4</p>',
                'Active Admins', '>2</p>',
                'Inactive Admins', '>2</p>',
            ], false)
            ->assertSee('No administrator accounts match your search or filters');
    }

    public function test_admin_management_search_matches_name_or_email_case_insensitively(): void
    {
        $this->account(User::ROLE_ADMIN, [
            'name' => 'Andrea Florence',
            'email' => 'andrea.florence@example.test',
        ]);
        $this->account(User::ROLE_ADMIN, [
            'name' => 'Different Person',
            'email' => 'different@example.test',
        ]);
        $this->account(User::ROLE_USER, [
            'name' => 'Andrea Member',
            'email' => 'andrea.member@example.test',
        ]);
        $superAdmin = $this->account(User::ROLE_SUPER_ADMIN);

        $this->actingAs($superAdmin)
            ->get(route('admin.admins.index', ['search' => '  aNdReA flo  ']))
            ->assertOk()
            ->assertSee('Andrea Florence')
            ->assertDontSee('Different Person')
            ->assertDontSee('Andrea Member')
            ->assertSee('value="aNdReA flo"', false);

        $this->get(route('admin.admins.index', ['search' => 'FLORENCE@EXAMPLE']))
            ->assertOk()
            ->assertSee('Andrea Florence')
            ->assertDontSee('Different Person')
            ->assertDontSee('Andrea Member');
    }

    public function test_admin_management_status_filter_and_combined_search_work(): void
    {
        $this->account(User::ROLE_ADMIN, ['name' => 'Ravi Active', 'is_active' => true]);
        $this->account(User::ROLE_ADMIN, ['name' => 'Ravi Inactive', 'is_active' => false]);
        $this->account(User::ROLE_ADMIN, ['name' => 'Other Active', 'is_active' => true]);
        $superAdmin = $this->account(User::ROLE_SUPER_ADMIN);

        $this->actingAs($superAdmin)
            ->get(route('admin.admins.index', ['status' => 'active']))
            ->assertOk()
            ->assertSee('Ravi Active')
            ->assertDontSee('Ravi Inactive');

        $this->get(route('admin.admins.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertSee('Ravi Inactive')
            ->assertDontSee('Ravi Active');

        $this->get(route('admin.admins.index', ['search' => 'RAVI', 'status' => 'active']))
            ->assertOk()
            ->assertSee('Ravi Active')
            ->assertDontSee('Ravi Inactive')
            ->assertDontSee('Other Active');
    }

    public function test_invalid_admin_status_filter_is_rejected_and_empty_results_are_clear(): void
    {
        $this->actingAs($this->account(User::ROLE_SUPER_ADMIN))
            ->get(route('admin.admins.index', ['status' => 'super_admin']))
            ->assertRedirect()
            ->assertSessionHasErrors('status');

        $this->get(route('admin.admins.index', ['search' => str_repeat('x', 101)]))
            ->assertRedirect()
            ->assertSessionHasErrors('search');

        $this->get(route('admin.admins.index', ['search' => 'no-such-admin']))
            ->assertOk()
            ->assertSee('No administrator accounts match your search or filters')
            ->assertSee('Clear');
    }

    public function test_admin_list_shows_super_admin_before_the_normal_admin_empty_state(): void
    {
        $superAdmin = $this->account(User::ROLE_SUPER_ADMIN, [
            'name' => 'CarePulse Admin',
            'email' => 'carepulse.helpline@example.test',
        ]);

        $html = $this->actingAs($superAdmin)
            ->get(route('admin.admins.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('No normal Admin accounts have been created yet.', $html);
        $this->assertStringNotContainsString('No Admin accounts yet.', $html);
        $this->assertLessThan(
            strpos($html, 'No normal Admin accounts have been created yet.'),
            strpos($html, 'carepulse.helpline@example.test'),
        );
        $this->assertSame(1, substr_count($html, '>Create Admin</a>'));
        $this->assertStringContainsString('Protected account', $html);
    }

    public function test_admin_list_hides_normal_admin_empty_state_when_normal_admins_exist(): void
    {
        $superAdmin = $this->account(User::ROLE_SUPER_ADMIN, ['name' => 'CarePulse Admin']);
        $admin = $this->account(User::ROLE_ADMIN, ['name' => 'Lee Wei Quan']);

        $this->actingAs($superAdmin)
            ->get(route('admin.admins.index'))
            ->assertOk()
            ->assertSeeInOrder(['CarePulse Admin', 'Super Admin', 'Lee Wei Quan', 'Admin'])
            ->assertDontSee('No normal Admin accounts have been created yet.');
    }

    public function test_super_admin_can_create_normal_admin_with_hashed_password(): void
    {
        Notification::fake();

        $this->actingAs($this->account(User::ROLE_SUPER_ADMIN))
            ->post(route('admin.admins.store'), [
                'name' => 'New Admin', 'email' => ' NEW.ADMIN@example.test ',
                'password' => 'SecurePass1!', 'password_confirmation' => 'SecurePass1!',
            ])->assertRedirect(route('admin.admins.index'));

        $admin = User::query()->where('email', 'new.admin@example.test')->firstOrFail();
        $this->assertSame(User::ROLE_ADMIN, $admin->role);
        $this->assertTrue($admin->is_active);
        $this->assertFalse($admin->hasVerifiedEmail());
        $this->assertTrue(Hash::check('SecurePass1!', $admin->getRawOriginal('password')));
        Notification::assertSentTo($admin, VerifyEmail::class, function (VerifyEmail $notification) use ($admin): bool {
            $mail = $notification->toMail($admin);

            return $mail->subject === 'Verify your CarePulse Admin account'
                && $mail->greeting === 'Verify your Admin email'
                && $mail->actionText === 'Verify Admin Email';
        });
    }

    public function test_admin_creation_does_not_report_success_when_verification_delivery_fails(): void
    {
        Notification::shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('Simulated SMTP failure'));

        $this->actingAs($this->account(User::ROLE_SUPER_ADMIN))
            ->post(route('admin.admins.store'), [
                'name' => 'Delivery Failure Admin',
                'email' => 'delivery-failure@example.test',
                'password' => 'SecurePass1!',
                'password_confirmation' => 'SecurePass1!',
            ])
            ->assertRedirect(route('admin.admins.index'))
            ->assertSessionHas('error', "We couldn't send the verification email right now. Please try again.")
            ->assertSessionMissing('status');

        $admin = User::query()->where('email', 'delivery-failure@example.test')->firstOrFail();
        $this->assertSame(User::ROLE_ADMIN, $admin->role);
        $this->assertFalse($admin->hasVerifiedEmail());
    }

    public function test_creation_rejects_escalation_duplicate_email_and_weak_password(): void
    {
        $superAdmin = $this->account(User::ROLE_SUPER_ADMIN);
        $this->actingAs($superAdmin);

        $this->post(route('admin.admins.store'), [
            'name' => 'Escalation', 'email' => 'escalation@example.test', 'role' => User::ROLE_SUPER_ADMIN,
            'password' => 'SecurePass1!', 'password_confirmation' => 'SecurePass1!',
        ])->assertRedirect(route('admin.admins.index'));
        $this->assertSame(User::ROLE_ADMIN, User::query()->where('email', 'escalation@example.test')->value('role'));

        $this->post(route('admin.admins.store'), [
            'name' => 'Duplicate', 'email' => $superAdmin->email,
            'password' => 'SecurePass1!', 'password_confirmation' => 'SecurePass1!',
        ])->assertSessionHasErrors('email');

        $this->post(route('admin.admins.store'), [
            'name' => 'Weak password', 'email' => 'weak@example.test',
            'password' => 'weakpass', 'password_confirmation' => 'weakpass',
        ])->assertSessionHasErrors('password');

        $this->assertSame(2, User::query()->count());
    }

    public function test_super_admin_can_edit_normal_admin_details_but_not_role_or_password(): void
    {
        Notification::fake();
        $admin = $this->account(User::ROLE_ADMIN, ['email_verified_at' => now()]);
        $originalPassword = $admin->getRawOriginal('password');
        $conflictingUser = $this->account(User::ROLE_USER, ['email' => 'existing-user@example.test']);
        $this->actingAs($this->account(User::ROLE_SUPER_ADMIN))
            ->patch(route('admin.admins.update', $admin), [
                'name' => 'Duplicate Email', 'email' => $conflictingUser->email,
            ])->assertSessionHasErrors('email');

        $this->actingAs($this->account(User::ROLE_SUPER_ADMIN))
            ->patch(route('admin.admins.update', $admin), [
                'name' => 'Updated Admin', 'email' => 'updated@example.test',
                'role' => User::ROLE_SUPER_ADMIN, 'password' => 'ChangedPass1!',
            ])->assertRedirect(route('admin.admins.index'));

        $admin->refresh();
        $this->assertSame('Updated Admin', $admin->name);
        $this->assertSame('updated@example.test', $admin->email);
        $this->assertSame(User::ROLE_ADMIN, $admin->role);
        $this->assertNull($admin->email_verified_at);
        $this->assertSame($originalPassword, $admin->getRawOriginal('password'));
        Notification::assertSentTo($admin, VerifyEmail::class, function (VerifyEmail $notification) use ($admin): bool {
            $verificationPath = parse_url($notification->toMail($admin)->actionUrl, PHP_URL_PATH);

            return is_string($verificationPath)
                && str_ends_with($verificationPath, '/'.sha1('updated@example.test'));
        });

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_super_admin_can_change_own_email_through_verified_admin_profile(): void
    {
        Notification::fake();
        $superAdmin = $this->account(User::ROLE_SUPER_ADMIN, ['email' => 'superadmin@example.test']);

        $this->actingAs($superAdmin)
            ->get(route('admin.profile.settings'))
            ->assertOk()
            ->assertSee('Change Email Address')
            ->assertSee('id="email-change-password"', false);

        $this->post(route('admin.profile.email.confirm-password'), ['password' => 'password'])
            ->assertRedirect(route('admin.profile.settings'))
            ->assertSessionHasNoErrors();
        $this->put(route('admin.profile.email.update'), ['email' => '  NEW.SUPERADMIN@example.test  '])
            ->assertRedirect(route('verification.notice'));

        $superAdmin->refresh();
        $this->assertSame('new.superadmin@example.test', $superAdmin->email);
        $this->assertNull($superAdmin->email_verified_at);
        Notification::assertSentToTimes($superAdmin, VerifyEmail::class, 1);
    }

    public function test_normal_admin_profile_shows_email_read_only_and_rejects_email_change_requests(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, ['email' => 'normal.admin@example.test']);

        $this->actingAs($admin)
            ->get(route('admin.profile.settings'))
            ->assertOk()
            ->assertSee('Email address')
            ->assertSee('normal.admin@example.test')
            ->assertSee('Managed by Superadmin. Contact the Superadmin if your email address needs to be changed.')
            ->assertSee(route('admin.profile.password.update'), false)
            ->assertSee('Change Password')
            ->assertDontSee('Change Email Address')
            ->assertDontSee('name="email"', false)
            ->assertDontSee('email-change-password');

        $this->post(route('admin.profile.email.confirm-password'), ['password' => 'password'])
            ->assertForbidden()
            ->assertDontSee('Whoops')
            ->assertDontSee('Ignition');
        $this->put(route('admin.profile.email.update'), ['email' => 'blocked@example.test'])
            ->assertForbidden()
            ->assertDontSee('Whoops')
            ->assertDontSee('Ignition');

        $this->assertSame('normal.admin@example.test', $admin->fresh()->email);
    }

    public function test_normal_admin_and_superadmin_can_still_change_their_own_password(): void
    {
        foreach ([User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN] as $role) {
            $account = $this->account($role);

            $this->actingAs($account)
                ->put(route('admin.profile.password.update'), [
                    'current_password' => 'password',
                    'password' => 'ChangedPassword456!',
                    'password_confirmation' => 'ChangedPassword456!',
                ])
                ->assertRedirect(route('admin.profile.settings'))
                ->assertSessionHasNoErrors();

            $this->assertTrue(Hash::check('ChangedPassword456!', $account->fresh()->getRawOriginal('password')));
        }
    }

    public function test_keeping_an_admin_email_does_not_reset_verification_or_send_another_notice(): void
    {
        Notification::fake();
        $verifiedAt = now()->subDay()->startOfSecond();
        $admin = $this->account(User::ROLE_ADMIN, [
            'email' => 'unchanged.admin@example.test',
            'email_verified_at' => $verifiedAt,
        ]);

        $this->actingAs($this->account(User::ROLE_SUPER_ADMIN))
            ->patch(route('admin.admins.update', $admin), [
                'name' => $admin->name,
                'email' => '  UNCHANGED.ADMIN@example.test  ',
            ])
            ->assertRedirect(route('admin.admins.index'))
            ->assertSessionHas('status', 'Admin updated successfully.');

        $admin->refresh();
        $this->assertSame('unchanged.admin@example.test', $admin->email);
        $this->assertSame($verifiedAt->toISOString(), $admin->email_verified_at->toISOString());
        Notification::assertNothingSent();
    }

    public function test_super_admin_admin_screens_do_not_expose_passwords_or_hashes(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, ['password' => 'PrivateAdminPassword123!']);
        $passwordHash = $admin->getRawOriginal('password');

        $this->actingAs($this->account(User::ROLE_SUPER_ADMIN))
            ->get(route('admin.admins.index'))
            ->assertOk()
            ->assertDontSee('PrivateAdminPassword123!')
            ->assertDontSee($passwordHash);

        $this->get(route('admin.admins.edit', $admin))
            ->assertOk()
            ->assertDontSee('PrivateAdminPassword123!')
            ->assertDontSee($passwordHash)
            ->assertDontSee('name="password"', false)
            ->assertDontSee('name="password_confirmation"', false);
    }

    public function test_admin_can_be_deactivated_and_cannot_log_in_or_use_admin_area(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, ['email' => 'inactive@example.test']);
        $this->actingAs($this->account(User::ROLE_SUPER_ADMIN))
            ->patch(route('admin.admins.deactivate', $admin))->assertRedirect(route('admin.admins.index'));

        $admin->refresh();
        $this->assertFalse($admin->is_active);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertForbidden();
        auth()->logout();
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
    }

    public function test_super_admin_can_reactivate_an_admin(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, ['is_active' => false]);
        $this->actingAs($this->account(User::ROLE_SUPER_ADMIN))
            ->patch(route('admin.admins.reactivate', $admin))
            ->assertRedirect(route('admin.admins.index'))
            ->assertSessionHas('status', 'Admin reactivated successfully.');

        $this->assertTrue($admin->fresh()->is_active);
        $this->actingAs($admin->fresh())->get(route('admin.dashboard'))->assertOk();
    }

    public function test_each_inactive_admin_row_has_its_own_csrf_protected_patch_and_delete_forms(): void
    {
        $firstAdmin = $this->account(User::ROLE_ADMIN, ['is_active' => false]);
        $secondAdmin = $this->account(User::ROLE_ADMIN, ['is_active' => false]);

        $html = $this->actingAs($this->account(User::ROLE_SUPER_ADMIN))
            ->get(route('admin.admins.index'))
            ->assertOk()
            ->getContent();

        foreach ([$firstAdmin, $secondAdmin] as $admin) {
            $this->assertStringContainsString(
                'action="'.route('admin.admins.reactivate', $admin).'"',
                $html,
            );
            $this->assertStringContainsString(
                'action="'.route('admin.admins.destroy', $admin).'"',
                $html,
            );
        }

        $this->assertStringContainsString('name="_token"', $html);
        $this->assertStringContainsString('name="_method" value="PATCH"', $html);
        $this->assertStringContainsString('name="_method" value="DELETE"', $html);
    }

    public function test_super_admin_cannot_deactivate_self_or_manage_super_admin_role(): void
    {
        $superAdmin = $this->account(User::ROLE_SUPER_ADMIN);
        $this->actingAs($superAdmin)
            ->patch(route('admin.admins.deactivate', $superAdmin))->assertForbidden();

        $this->get(route('admin.admins.edit', $superAdmin))->assertNotFound();
        $this->patch(route('admin.admins.reactivate', $superAdmin))->assertNotFound();
        $this->delete(route('admin.admins.destroy', $superAdmin))->assertForbidden();
        $this->patch(route('admin.admins.update', $superAdmin), [
            'name' => 'Downgraded', 'email' => 'downgraded@example.test',
        ])->assertNotFound();
        $this->assertTrue($superAdmin->fresh()->is_active);
        $this->assertSame(User::ROLE_SUPER_ADMIN, $superAdmin->fresh()->role);
    }

    public function test_super_admin_cannot_reactivate_or_delete_another_super_admin(): void
    {
        $superAdmin = $this->account(User::ROLE_SUPER_ADMIN);
        $protectedAccount = $this->account(User::ROLE_SUPER_ADMIN, ['is_active' => false]);

        $this->actingAs($superAdmin)
            ->patch(route('admin.admins.reactivate', $protectedAccount))->assertNotFound();
        $this->delete(route('admin.admins.destroy', $protectedAccount))->assertNotFound();

        $this->assertSame(User::ROLE_SUPER_ADMIN, $protectedAccount->fresh()->role);
        $this->assertFalse($protectedAccount->fresh()->is_active);
    }

    public function test_super_admin_can_delete_admin_without_deleting_education_content(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, ['email' => 'deleted@example.test']);
        $article = new EducationalArticle;
        $article->forceFill([
            'title' => 'Preserved content',
            'summary' => 'Article remains after account deletion.',
            'body' => 'Educational content.',
            'category' => 'diet',
            'source_name' => 'CarePulse',
            'source_url' => 'https://example.test/source',
            'reviewed_at' => '2026-11-01',
        ])->save();

        $this->actingAs($this->account(User::ROLE_SUPER_ADMIN))
            ->delete(route('admin.admins.destroy', $admin))
            ->assertRedirect(route('admin.admins.index'))
            ->assertSessionHas('status', 'Admin deleted successfully.');

        $this->assertDatabaseMissing('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('educational_articles', ['id' => $article->id]);

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => 'deleted@example.test', 'password' => 'password'])
            ->assertSessionHasErrors('email');
    }

    public function test_admin_with_linked_carepulse_records_is_kept_when_delete_is_requested(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);
        $admin->healthRecords()->create([
            'assessment_date' => now()->toDateString(),
            'pregnancies' => 0,
            'glucose' => 100,
            'blood_pressure' => 70,
            'skin_thickness' => 20,
            'insulin' => 80,
            'bmi' => 24,
            'diabetes_pedigree_function' => 0.4,
            'age' => 35,
        ]);

        $this->actingAs($this->account(User::ROLE_SUPER_ADMIN))
            ->delete(route('admin.admins.destroy', $admin))
            ->assertRedirect(route('admin.admins.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('health_records', ['user_id' => $admin->id]);
    }

    public function test_normal_admin_and_user_cannot_delete_admin_accounts(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);
        $normalAdmin = $this->account(User::ROLE_ADMIN);
        $this->actingAs($normalAdmin)
            ->post(route('admin.admins.store'), [
                'name' => 'Escalation', 'email' => 'blocked@example.test',
                'password' => 'SecurePass1!', 'password_confirmation' => 'SecurePass1!',
                'role' => User::ROLE_SUPER_ADMIN,
            ])->assertForbidden();
        $this->patch(route('admin.admins.update', $admin), [
            'name' => 'Blocked update', 'email' => $admin->email, 'role' => User::ROLE_SUPER_ADMIN,
        ])->assertForbidden();
        $this->patch(route('admin.admins.deactivate', $admin))->assertForbidden();
        $this->patch(route('admin.admins.reactivate', $admin))->assertForbidden();
        $this->delete(route('admin.admins.destroy', $admin))->assertForbidden();
        $this->actingAs($this->account(User::ROLE_ADMIN))
            ->delete(route('admin.admins.destroy', $admin))->assertForbidden();
        $this->actingAs($this->account())
            ->delete(route('admin.admins.destroy', $admin))->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_normal_admin_cannot_promote_self_or_update_another_admin(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);
        $otherAdmin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)
            ->patch(route('admin.admins.update', $otherAdmin), [
                'name' => 'Compromised', 'email' => $otherAdmin->email,
                'role' => User::ROLE_SUPER_ADMIN,
            ])->assertForbidden();

        $this->assertSame(User::ROLE_ADMIN, $admin->fresh()->role);
        $this->assertNotSame('Compromised', $otherAdmin->fresh()->name);
    }

    public function test_existing_admin_promotion_is_safe_and_rerunnable(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);
        $originalPassword = $admin->getRawOriginal('password');

        $this->seed(PromoteExistingAdminToSuperAdmin::class);
        $this->seed(PromoteExistingAdminToSuperAdmin::class);
        $this->account(User::ROLE_ADMIN);
        $this->seed(PromoteExistingAdminToSuperAdmin::class);

        $admin->refresh();
        $this->assertSame(User::ROLE_SUPER_ADMIN, $admin->role);
        $this->assertSame($originalPassword, $admin->getRawOriginal('password'));
        $this->assertSame(2, User::query()->count());
    }

    public function test_existing_admin_promotion_refuses_ambiguous_accounts(): void
    {
        $this->account(User::ROLE_ADMIN);
        $this->account(User::ROLE_ADMIN);

        $this->expectException(RuntimeException::class);
        $this->seed(PromoteExistingAdminToSuperAdmin::class);
    }
}
