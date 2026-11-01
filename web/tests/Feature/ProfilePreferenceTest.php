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
            ->assertSee('My Profile &amp; Preferences', false)
            ->assertSee($user->name)
            ->assertSee($user->email)
            ->assertSee('Primary health goal')
            ->assertSee('Main food pattern')
            ->assertSee('Dietary restrictions')
            ->assertSee('Activity you prefer most')
            ->assertSee('Exercise ability / activity level')
            ->assertSee('None')
            ->assertSee('Gluten-free')
            ->assertSee('no_preference')
            ->assertSee('plant_forward')
            ->assertSee('pescatarian')
            ->assertSee('gardening')
            ->assertSee('7 days')
            ->assertSee('14 days')
            ->assertSee('30 days')
            ->assertSee('used only to select published general education articles');

        $this->put(route('profile.preferences.update'), [
            'health_goal' => 'weight_management',
            'food_pattern' => 'vegan',
            'dietary_restrictions' => ['vegetarian', 'lactose_free'],
            'movement_interest' => 'cycling',
            'exercise_ability' => 'moderate_activity',
            'health_update_reminders_enabled' => '1',
        ])->assertRedirect(route('profile.preferences.edit'));

        $savedUser = $user->fresh();
        $this->assertSame('weight_management', $savedUser->health_goal);
        $this->assertSame('vegan', $savedUser->food_pattern);
        $this->assertSame(['vegetarian', 'lactose_free'], $savedUser->dietary_restrictions);
        $this->assertSame('cycling', $savedUser->movement_interest);
        $this->assertSame('moderate_activity', $savedUser->exercise_ability);
        $this->assertTrue($savedUser->health_update_reminders_enabled);

        $response = $this->get(route('profile.preferences.edit'))
            ->assertOk()
            ->assertSee('value="weight_management" selected', false)
            ->assertSee('value="vegan" selected', false)
            ->assertSee('value="cycling" selected', false)
            ->assertSee('value="moderate_activity" selected', false);

        $this->assertMatchesRegularExpression(
            '/id="dietary_restriction_vegetarian"[^>]*\bchecked\b/s',
            $response->getContent(),
        );
        $this->assertMatchesRegularExpression(
            '/id="dietary_restriction_lactose_free"[^>]*\bchecked\b/s',
            $response->getContent(),
        );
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
            'health_goal' => 'maintain_general_health',
            'food_pattern' => 'plant_forward',
            'dietary_restrictions' => ['vegetarian'],
            'movement_interest' => 'walking',
            'exercise_ability' => 'light_activity_only',
        ]);

        $this->actingAs($user)
            ->from(route('profile.preferences.edit'))
            ->put(route('profile.preferences.update'), [
                'health_goal' => 'diagnosis',
                'food_pattern' => 'medical_diet',
                'dietary_restrictions' => ['vegetarian', 'unapproved_restriction'],
                'movement_interest' => 'running',
                'exercise_ability' => 'athlete',
            ])
            ->assertRedirect(route('profile.preferences.edit'))
            ->assertSessionHasErrors([
                'health_goal',
                'food_pattern',
                'dietary_restrictions.1',
                'movement_interest',
                'exercise_ability',
            ]);

        $savedUser = $user->fresh();
        $this->assertSame('maintain_general_health', $savedUser->health_goal);
        $this->assertSame('plant_forward', $savedUser->food_pattern);
        $this->assertSame(['vegetarian'], $savedUser->dietary_restrictions);
        $this->assertSame('walking', $savedUser->movement_interest);
        $this->assertSame('light_activity_only', $savedUser->exercise_ability);
    }

    public function test_multiple_dietary_restrictions_are_saved_and_none_is_not_combined_with_them(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('profile.preferences.update'), [
                'dietary_restrictions' => ['none', 'vegan', 'gluten_free', 'vegan'],
            ])
            ->assertRedirect(route('profile.preferences.edit'));

        $this->assertSame(['vegan', 'gluten_free'], $user->fresh()->dietary_restrictions);

        $this->put(route('profile.preferences.update'), [
            'dietary_restrictions' => [],
        ])->assertRedirect(route('profile.preferences.edit'));

        $this->assertSame(['none'], $user->fresh()->dietary_restrictions);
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
