<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemePreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_users_default_to_light_and_settings_render_theme_controls(): void
    {
        $user = User::factory()->create();

        $this->assertSame('light', $user->fresh()->theme_preference);

        $this->actingAs($user)
            ->get(route('profile.settings.edit'))
            ->assertOk()
            ->assertSee('data-theme="light"', false)
            ->assertSee('Choose a CarePulse theme')
            ->assertSee('value="light"', false)
            ->assertSee('value="dark"', false);
    }

    public function test_authenticated_user_can_save_light_or_dark_theme(): void
    {
        $user = User::factory()->create(['theme_preference' => 'dark']);

        $this->actingAs($user)
            ->patchJson(route('profile.theme.update'), ['theme' => 'light'])
            ->assertOk()
            ->assertJson(['theme' => 'light']);

        $this->assertSame('light', $user->fresh()->theme_preference);

        $this->patchJson(route('profile.theme.update'), ['theme' => 'dark'])
            ->assertOk()
            ->assertJson(['theme' => 'dark']);

        $this->assertSame('dark', $user->fresh()->theme_preference);
    }

    public function test_invalid_theme_values_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('profile.theme.update'), ['theme' => 'system'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme');

        $this->assertSame('light', $user->fresh()->theme_preference);
    }

    public function test_theme_update_only_changes_the_authenticated_user(): void
    {
        $user = User::factory()->create(['theme_preference' => 'light']);
        $otherUser = User::factory()->create(['theme_preference' => 'light']);

        $this->actingAs($user)
            ->patchJson(route('profile.theme.update'), [
                'theme' => 'dark',
                'user_id' => $otherUser->id,
            ])
            ->assertOk();

        $this->assertSame('dark', $user->fresh()->theme_preference);
        $this->assertSame('light', $otherUser->fresh()->theme_preference);
    }

    public function test_saved_theme_is_server_rendered_on_the_next_settings_request(): void
    {
        $user = User::factory()->create(['theme_preference' => 'dark']);

        $this->actingAs($user)
            ->get(route('profile.settings.edit'))
            ->assertOk()
            ->assertSee('data-theme="dark"', false)
            ->assertSee('value="dark"', false);
    }
}
