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
            ->assertSee('My Preferences')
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
            ->assertDontSee('id="dietary_restriction_vegetarian"', false)
            ->assertDontSee('id="dietary_restriction_vegan"', false)
            ->assertSee('gardening')
            ->assertSee('7 days')
            ->assertSee('14 days')
            ->assertSee('30 days')
            ->assertSee('used only to select published general education articles');

        $this->put(route('profile.preferences.update'), [
            'health_goal' => 'weight_management',
            'food_pattern' => 'vegan',
            'dietary_restrictions' => ['lactose_free', 'gluten_free'],
            'movement_interest' => 'cycling',
            'exercise_ability' => 'moderate_activity',
            'health_update_reminders_enabled' => '1',
        ])->assertRedirect(route('profile.preferences.edit'));

        $savedUser = $user->fresh();
        $this->assertSame('weight_management', $savedUser->health_goal);
        $this->assertSame('vegan', $savedUser->food_pattern);
        $this->assertSame(['lactose_free', 'gluten_free'], $savedUser->dietary_restrictions);
        $this->assertSame('cycling', $savedUser->movement_interest);
        $this->assertSame('moderate_activity', $savedUser->exercise_ability);
        $this->assertTrue($savedUser->health_update_reminders_enabled);

        $response = $this->get(route('profile.preferences.edit'))
            ->assertOk()
            ->assertSee('value="weight_management" data-option-icon="scale" selected', false)
            ->assertSee('value="vegan" data-option-icon="sprout" selected', false)
            ->assertSee('value="cycling" data-option-icon="bicycle" selected', false)
            ->assertSee('value="moderate_activity" data-option-icon="activity" selected', false);

        $this->assertMatchesRegularExpression(
            '/id="dietary_restriction_lactose_free"[^>]*\bchecked\b/s',
            $response->getContent(),
        );
        $this->assertMatchesRegularExpression(
            '/id="dietary_restriction_gluten_free"[^>]*\bchecked\b/s',
            $response->getContent(),
        );
    }

    public function test_recommendation_preference_dropdowns_keep_native_values_and_render_the_custom_select_fallback(): void
    {
        $user = User::factory()->create([
            'health_goal' => 'improve_eating_habits',
            'food_pattern' => 'pescatarian',
            'movement_interest' => 'cycling',
            'exercise_ability' => 'moderate_activity',
        ]);

        $response = $this->actingAs($user)->get(route('profile.preferences.edit'))->assertOk();
        $html = $response->getContent();

        foreach (['health_goal', 'food_pattern', 'movement_interest', 'exercise_ability'] as $field) {
            $response->assertSee('data-profile-preference-native', false)
                ->assertSee('data-profile-preference-select', false)
                ->assertSee('role="listbox"', false)
                ->assertSee('id="' . $field . '-trigger" hidden', false)
                ->assertSee('id="' . $field . '-options" role="listbox"', false);
        }

        foreach ([
            'health_goal' => User::HEALTH_GOALS,
            'food_pattern' => User::FOOD_PATTERNS,
            'movement_interest' => User::MOVEMENT_INTERESTS,
            'exercise_ability' => User::EXERCISE_ABILITIES,
        ] as $field => $options) {
            foreach ($options as $value => $label) {
                $this->assertMatchesRegularExpression(
                    '/<option value="' . preg_quote($value, '/') . '" data-option-icon="[a-z-]+"[^>]*>' . preg_quote($label, '/') . '<\/option>/u',
                    $html,
                );
            }
        }

        $response->assertSee('value="improve_eating_habits" data-option-icon="salad" selected', false)
            ->assertSee('value="pescatarian" data-option-icon="fish" selected', false)
            ->assertSee('value="cycling" data-option-icon="bicycle" selected', false)
            ->assertSee('value="moderate_activity" data-option-icon="activity" selected', false);
    }

    public function test_food_and_restriction_information_guides_cover_current_choices_without_changing_the_form(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->get(route('profile.preferences.edit'))->assertOk();

        foreach (['no_preference' => 'No preference', 'plant_forward' => 'Plant-forward', 'vegetarian' => 'Vegetarian', 'vegan' => 'Vegan', 'pescatarian' => 'Pescatarian'] as $value => $label) {
            $response->assertSee('value="' . $value . '"', false)
                ->assertSee('data-food-guide-value="' . \Illuminate\Support\Str::slug($label) . '"', false)
                ->assertSee($label);
        }

        foreach (['none' => 'None', 'lactose_free' => 'Lactose-free', 'gluten_free' => 'Gluten-free', 'nut_avoidance' => 'Nut avoidance', 'seafood_avoidance' => 'Seafood avoidance', 'other' => 'Other'] as $value => $label) {
            $response->assertSee('value="' . $value . '"', false)
                ->assertSee('data-dietary-guide-value="' . \Illuminate\Support\Str::slug($label) . '"', false);
        }

        $response->assertSee('data-preference-guide-open="food"', false)
            ->assertSee('data-preference-guide-open="restrictions"', false)
            ->assertSee('type="button" aria-label="More information about main food pattern"', false)
            ->assertSee('id="food-pattern-guide"', false)
            ->assertSee('id="dietary-restrictions-guide"', false)
            ->assertSee('Lactose-free dairy may still contain milk proteins.', false)
            ->assertSee('Peanuts and tree nuts are different food groups.', false)
            ->assertSee('CarePulse does not guarantee allergen-free recommendations.', false)
            ->assertSee('niddk.nih.gov/health-information/digestive-diseases/lactose-intolerance/eating-diet-nutrition', false)
            ->assertSee('niddk.nih.gov/health-information/digestive-diseases/celiac-disease/eating-diet-nutrition', false);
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
            'dietary_restrictions' => ['lactose_free'],
            'movement_interest' => 'walking',
            'exercise_ability' => 'light_activity_only',
        ]);

        $this->actingAs($user)
            ->from(route('profile.preferences.edit'))
            ->put(route('profile.preferences.update'), [
                'health_goal' => 'diagnosis',
                'food_pattern' => 'medical_diet',
                'dietary_restrictions' => ['lactose_free', 'unapproved_restriction'],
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
        $this->assertSame(['lactose_free'], $savedUser->dietary_restrictions);
        $this->assertSame('walking', $savedUser->movement_interest);
        $this->assertSame('light_activity_only', $savedUser->exercise_ability);
    }

    public function test_multiple_dietary_restrictions_are_saved_and_none_is_not_combined_with_them(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('profile.preferences.update'), [
                'dietary_restrictions' => ['none', 'gluten_free', 'nut_avoidance', 'gluten_free'],
            ])
            ->assertRedirect(route('profile.preferences.edit'));

        $this->assertSame(['gluten_free', 'nut_avoidance'], $user->fresh()->dietary_restrictions);

        $this->put(route('profile.preferences.update'), [
            'dietary_restrictions' => [],
        ])->assertRedirect(route('profile.preferences.edit'));

        $this->assertSame(['none'], $user->fresh()->dietary_restrictions);
    }

    public function test_food_patterns_are_separate_from_restrictions_and_other_is_saved_and_cleared(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('profile.preferences.edit'))
            ->assertOk()
            ->assertSee('value="no_preference"', false)
            ->assertSee('value="plant_forward"', false)
            ->assertSee('value="vegetarian"', false)
            ->assertSee('value="vegan"', false)
            ->assertSee('value="pescatarian"', false)
            ->assertSee('Please specify')
            ->assertDontSee('id="dietary_restriction_vegetarian"', false)
            ->assertDontSee('id="dietary_restriction_vegan"', false);

        $this->put(route('profile.preferences.update'), [
            'food_pattern' => 'vegan',
            'dietary_restrictions' => ['other', 'lactose_free'],
            'dietary_restriction_other' => 'Egg avoidance',
        ])->assertRedirect(route('profile.preferences.edit'));

        $savedUser = $user->fresh();
        $this->assertSame('vegan', $savedUser->food_pattern);
        $this->assertSame(['other', 'lactose_free'], $savedUser->dietary_restrictions);
        $this->assertSame('Egg avoidance', $savedUser->dietary_restriction_other);

        $this->put(route('profile.preferences.update'), [
            'dietary_restrictions' => ['gluten_free'],
            'dietary_restriction_other' => 'This should be cleared',
        ])->assertRedirect(route('profile.preferences.edit'));

        $this->assertNull($user->fresh()->dietary_restriction_other);
    }

    public function test_other_restriction_requires_a_description(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('profile.preferences.edit'))
            ->put(route('profile.preferences.update'), [
                'dietary_restrictions' => ['other'],
                'dietary_restriction_other' => '   ',
            ])
            ->assertRedirect(route('profile.preferences.edit'))
            ->assertSessionHasErrors('dietary_restriction_other');

        $this->assertNull($user->fresh()->dietary_restrictions);
        $this->assertNull($user->fresh()->dietary_restriction_other);
    }

    public function test_legacy_restriction_codes_are_removed_on_next_save_without_changing_food_pattern(): void
    {
        $user = User::factory()->create([
            'food_pattern' => 'pescatarian',
            'dietary_restrictions' => ['vegan', 'gluten_free'],
        ]);

        $this->actingAs($user)
            ->put(route('profile.preferences.update'), [
                'movement_interest' => 'walking',
            ])
            ->assertRedirect(route('profile.preferences.edit'));

        $savedUser = $user->fresh();
        $this->assertSame('pescatarian', $savedUser->food_pattern);
        $this->assertSame(['gluten_free'], $savedUser->dietary_restrictions);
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
