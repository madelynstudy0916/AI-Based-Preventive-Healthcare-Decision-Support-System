<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_and_preferences_have_separate_responsibilities(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('profile.settings.edit'))
            ->assertOk()
            ->assertSee('Account Settings')
            ->assertSee('Account Information')
            ->assertSee($user->name)
            ->assertSee($user->email)
            ->assertSee('id="profile-name"', false)
            ->assertSee('Save name')
            ->assertSee('Change Email Address')
            ->assertSee('Change Password')
            ->assertSee('id="new_password"', false)
            ->assertSee('data-password-checklist', false)
            ->assertSee('data-password-requirement-icon', false)
            ->assertSee('data-password-requirement-status', false);

        $this->actingAs($user)
            ->get(route('profile.preferences.edit'))
            ->assertOk()
            ->assertSee('My Preferences')
            ->assertSee('Recommendation Preferences')
            ->assertSee('Reminder Preferences')
            ->assertSee('Reminder interval')
            ->assertDontSee('Change Email Address')
            ->assertDontSee('Change Password')
            ->assertDontSee('email-change-password');
    }

    public function test_guests_cannot_access_settings(): void
    {
        $this->get(route('profile.settings.edit'))
            ->assertRedirect(route('login'));

        $this->patch(route('profile.name.update'), ['name' => 'Guest Name'])
            ->assertRedirect(route('login'));

        $this->put(route('profile.settings.password.update'), [])
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_update_name_without_password_and_sensitive_fields_are_unchanged(): void
    {
        $user = User::factory()->create([
            'name' => 'Before Name',
            'email' => 'before@example.test',
            'password' => Hash::make('CurrentPass123!'),
        ]);

        $this->actingAs($user)
            ->patch(route('profile.name.update'), ['name' => 'Updated Name'])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHas('status', 'Your name has been updated.');

        $updated = $user->fresh();
        $this->assertSame('Updated Name', $updated->name);
        $this->assertSame('before@example.test', $updated->email);
        $this->assertTrue(Hash::check('CurrentPass123!', $updated->password));
    }

    public function test_name_update_only_changes_the_authenticated_users_own_account(): void
    {
        $user = User::factory()->create(['name' => 'Signed In User']);
        $otherUser = User::factory()->create(['name' => 'Other User']);

        $this->actingAs($user)
            ->patch(route('profile.name.update'), [
                'name' => 'Updated Signed In User',
                'user_id' => $otherUser->id,
                'email' => 'other-updated@example.test',
            ])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHas('status', 'Your name has been updated.');

        $this->assertSame('Updated Signed In User', $user->fresh()->name);
        $this->assertSame('Other User', $otherUser->fresh()->name);
        $this->assertSame($otherUser->email, $otherUser->fresh()->email);
    }

    public function test_empty_or_oversized_names_are_rejected_with_name_update_errors(): void
    {
        $user = User::factory()->create(['name' => 'Original Name']);
        $this->actingAs($user);

        $this->from(route('profile.settings.edit'))
            ->patch(route('profile.name.update'), ['name' => ''])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasErrors(['name'], null, 'nameUpdate');
        $this->assertSame(
            'The name field is required.',
            session('errors')->getBag('nameUpdate')->first('name')
        );

        $this->from(route('profile.settings.edit'))
            ->patch(route('profile.name.update'), ['name' => str_repeat('n', 256)])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasErrors(['name'], null, 'nameUpdate');

        $this->assertSame('Original Name', $user->fresh()->name);
    }

    public function test_name_settings_form_has_no_password_field_and_keeps_csrf_and_patch_method(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('profile.settings.edit'))
            ->assertOk()
            ->assertSee('name="_token"', false)
            ->assertSee('name="_method" value="PATCH"', false)
            ->assertSee('id="profile-name"', false)
            ->assertDontSee('profile-name-current-password');
    }

    public function test_admins_are_redirected_from_settings(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('profile.settings.edit'))
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('status', 'That page is available to regular user accounts only.');
    }

    public function test_wrong_current_password_blocks_password_change(): void
    {
        $user = User::factory()->create(['password' => Hash::make('CurrentPass123!')]);

        $response = $this->actingAs($user)
            ->followingRedirects()
            ->from(route('profile.settings.edit'))
            ->put(route('profile.settings.password.update'), [
                'current_password' => 'WrongPass123!',
                'password' => 'NewPass456!',
                'password_confirmation' => 'NewPass456!',
            ]);

        $this->assertTrue(Hash::check('CurrentPass123!', $user->fresh()->password));
        $response->assertOk()
            ->assertSee('Please review your password')
            ->assertSee('Your current password is incorrect.')
            ->assertSee('data-focus-on-load="true"', false)
            ->assertSee('id="current-password-error"', false)
            ->assertSee('aria-describedby="current-password-error"', false);
    }

    public function test_valid_password_change_replaces_the_old_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('CurrentPass123!')]);

        $this->actingAs($user)
            ->put(route('profile.settings.password.update'), [
                'current_password' => 'CurrentPass123!',
                'password' => 'Test123!',
                'password_confirmation' => 'Test123!',
            ])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHas('status', 'Your password has been changed.');

        $this->assertTrue(Hash::check('Test123!', $user->fresh()->password));
        $this->assertFalse(Hash::check('CurrentPass123!', $user->fresh()->password));
        $this->get(route('profile.settings.edit'))
            ->assertOk()
            ->assertDontSee('value="CurrentPass123!"', false)
            ->assertDontSee('value="Test123!"', false);

        $this->post(route('logout'));

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'CurrentPass123!',
        ])->assertSessionHasErrors('email');

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'Test123!',
        ])->assertRedirect(route('home'));
    }

    public function test_weak_mismatched_and_reused_passwords_are_rejected(): void
    {
        $user = User::factory()->create(['password' => Hash::make('CurrentPass123!')]);
        $this->actingAs($user);

        $this->from(route('profile.settings.edit'))
            ->put(route('profile.settings.password.update'), [
                'current_password' => 'CurrentPass123!',
                'password' => 'weak',
                'password_confirmation' => 'weak',
            ])->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasErrors(['password'], null, 'passwordUpdate');

        $this->from(route('profile.settings.edit'))
            ->put(route('profile.settings.password.update'), [
                'current_password' => 'CurrentPass123!',
                'password' => 'NewPass456!',
                'password_confirmation' => 'DifferentPass789!',
            ])->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasErrors(['password'], null, 'passwordUpdate');

        $response = $this->followingRedirects()
            ->from(route('profile.settings.edit'))
            ->put(route('profile.settings.password.update'), [
                'current_password' => 'CurrentPass123!',
                'password' => 'CurrentPass123!',
                'password_confirmation' => 'CurrentPass123!',
            ]);

        $response->assertOk()
            ->assertSee('Please review your password')
            ->assertSee('Your new password must be different from your current password.')
            ->assertSee('data-focus-on-load="true"', false)
            ->assertSee('data-password-reuse-error', false)
            ->assertSee('aria-describedby="password-error"', false);
        preg_match('/<ul data-password-error-summary-list>(.*?)<\\/ul>/s', $response->getContent(), $summary);
        $this->assertSame(1, substr_count($summary[1] ?? '', 'Your new password must be different from your current password.'));
    }
}
