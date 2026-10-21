<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfilePreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_user_can_view_and_update_their_preferences(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('profile.preferences.edit'))
            ->assertOk()
            ->assertSee('Main food pattern')
            ->assertSee('Activity you prefer most')
            ->assertSee('no_preference')
            ->assertSee('plant_forward')
            ->assertSee('pescatarian')
            ->assertSee('gardening')
            ->assertSee('7 days')
            ->assertSee('14 days')
            ->assertSee('30 days')
            ->assertSee('used only to select published general education articles');

        $this->put(route('profile.preferences.update'), [
            'food_pattern' => 'vegan',
            'movement_interest' => 'cycling',
        ])->assertRedirect(route('profile.preferences.edit'));

        $this->assertSame('vegan', $user->fresh()->food_pattern);
        $this->assertSame('cycling', $user->fresh()->movement_interest);
        $this->assertSame(30, $user->fresh()->health_update_reminder_interval_days);
    }

    public function test_users_can_only_update_the_preferences_on_their_own_account(): void
    {
        $signedInUser = User::factory()->create([
            'food_pattern' => 'vegetarian',
            'movement_interest' => 'walking',
        ]);
        $otherUser = User::factory()->create([
            'food_pattern' => 'vegan',
            'movement_interest' => 'swimming',
        ]);

        $this->actingAs($signedInUser)
            ->put(route('profile.preferences.update'), [
                'food_pattern' => 'pescatarian',
                'movement_interest' => 'gardening',
                'user_id' => $otherUser->id,
            ])
            ->assertRedirect(route('profile.preferences.edit'));

        $this->assertSame('pescatarian', $signedInUser->fresh()->food_pattern);
        $this->assertSame('gardening', $signedInUser->fresh()->movement_interest);
        $this->assertSame('vegan', $otherUser->fresh()->food_pattern);
        $this->assertSame('swimming', $otherUser->fresh()->movement_interest);
    }

    public function test_preference_values_must_be_from_the_provisional_allowed_lists(): void
    {
        $user = User::factory()->create([
            'food_pattern' => 'plant_forward',
            'movement_interest' => 'walking',
        ]);

        $this->actingAs($user)
            ->from(route('profile.preferences.edit'))
            ->put(route('profile.preferences.update'), [
                'food_pattern' => 'medical_diet',
                'movement_interest' => 'running',
            ])
            ->assertRedirect(route('profile.preferences.edit'))
            ->assertSessionHasErrors(['food_pattern', 'movement_interest']);

        $this->assertSame('plant_forward', $user->fresh()->food_pattern);
        $this->assertSame('walking', $user->fresh()->movement_interest);
    }

    public function test_user_can_enable_and_disable_health_update_reminders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('profile.preferences.edit'))
            ->assertOk()
            ->assertSee('Health-update reminders')
            ->assertSee('30 days');

        $this->put(route('profile.preferences.update'), [
            'health_update_reminders_enabled' => '1',
        ])->assertRedirect(route('profile.preferences.edit'));
        $this->assertTrue($user->fresh()->health_update_reminders_enabled);
        $this->assertSame(30, $user->fresh()->health_update_reminder_interval_days);

        $this->put(route('profile.preferences.update'), [
            'health_update_reminders_enabled' => '0',
        ])->assertRedirect(route('profile.preferences.edit'));
        $this->assertFalse($user->fresh()->health_update_reminders_enabled);
    }

    public function test_users_can_select_only_supported_health_update_intervals(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('profile.preferences.update'), [
                'health_update_reminder_interval_days' => '14',
            ])
            ->assertRedirect(route('profile.preferences.edit'));

        $this->assertSame(14, $user->fresh()->health_update_reminder_interval_days);

        $this->from(route('profile.preferences.edit'))
            ->put(route('profile.preferences.update'), [
                'health_update_reminder_interval_days' => '10',
            ])
            ->assertRedirect(route('profile.preferences.edit'))
            ->assertSessionHasErrors('health_update_reminder_interval_days');

        $this->assertSame(14, $user->fresh()->health_update_reminder_interval_days);
    }

    public function test_guests_must_sign_in_to_view_or_update_preferences(): void
    {
        $this->get(route('profile.preferences.edit'))
            ->assertRedirect(route('login'));

        $this->put(route('profile.preferences.update'), [
            'food_pattern' => 'vegan',
        ])->assertRedirect(route('login'));
    }

    public function test_public_registration_cannot_assign_an_admin_role_or_preferences(): void
    {
        $this->post(route('register.store'), [
            'name' => 'New User',
            'email' => 'new-user@example.test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'terms' => '1',
            'role' => 'admin',
            'food_pattern' => 'vegan',
            'movement_interest' => 'cycling',
        ])->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'new-user@example.test')->firstOrFail();

        $this->assertSame('user', $user->role);
        $this->assertNull($user->food_pattern);
        $this->assertNull($user->movement_interest);
    }
}
