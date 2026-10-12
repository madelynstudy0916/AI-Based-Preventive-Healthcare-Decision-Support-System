<?php

namespace Tests\Feature;

use App\Models\EducationalArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EducationPreferenceFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_cards_match_each_saved_preference_and_generic_cards_match_all_users(): void
    {
        $user = User::factory()->create([
            'food_pattern' => 'vegan',
            'movement_interest' => 'cycling',
        ]);
        $veganCard = $this->createArticle('Vegan card', 'diet', 'vegan', true);
        $genericDietCard = $this->createArticle('General diet card', 'diet', null, true);
        $vegetarianCard = $this->createArticle('Vegetarian card', 'diet', 'vegetarian', true);
        $cyclingCard = $this->createArticle('Cycling card', 'activity', 'cycling', true);
        $walkingCard = $this->createArticle('Walking card', 'activity', 'walking', true);
        $unpublishedCard = $this->createArticle('Unpublished vegan card', 'diet', 'vegan', false);
        $uncategorizedArticle = EducationalArticle::create([
            'title' => 'Legacy article',
            'summary' => 'An existing article without a category.',
            'body' => 'Existing content remains in the education library.',
        ]);
        $uncategorizedArticle->forceFill(['published_at' => now()])->save();

        $response = $this->actingAs($user)
            ->get(route('education.index'))
            ->assertOk()
            ->assertSee('Diet education for your preference: Vegan')
            ->assertSee('Activity education for your preference: Cycling')
            ->assertSee('Vegan card')
            ->assertSee('General diet card')
            ->assertSee('Cycling card')
            ->assertSee('Legacy article')
            ->assertDontSee('Unpublished vegan card');

        $matchedCards = $this->matchedCardTitles($response->getContent());
        $this->assertContains('Vegan card', $matchedCards);
        $this->assertContains('General diet card', $matchedCards);
        $this->assertContains('Cycling card', $matchedCards);
        $this->assertNotContains('Vegetarian card', $matchedCards);
        $this->assertNotContains('Walking card', $matchedCards);
        $this->assertNotContains('Unpublished vegan card', $matchedCards);

        $this->assertSame('vegan', $veganCard->target_preference);
        $this->assertSame('cycling', $cyclingCard->target_preference);
    }

    public function test_users_with_no_preference_see_generic_and_explicit_no_preference_cards_only(): void
    {
        $user = User::factory()->create();
        $genericCard = $this->createArticle('General activity card', 'activity', null, true);
        $noPreferenceCard = $this->createArticle('No preference activity card', 'activity', 'no_preference', true);
        $walkingCard = $this->createArticle('Walking-specific activity card', 'activity', 'walking', true);

        $response = $this->actingAs($user)
            ->get(route('education.index'))
            ->assertOk()
            ->assertSee('Activity education for your preference: No preference')
            ->assertSee('General activity card')
            ->assertSee('No preference activity card');

        $matchedCards = $this->matchedCardTitles($response->getContent());
        $this->assertContains('General activity card', $matchedCards);
        $this->assertContains('No preference activity card', $matchedCards);
        $this->assertNotContains('Walking-specific activity card', $matchedCards);
    }

    private function createArticle(string $title, string $category, ?string $targetPreference, bool $published): EducationalArticle
    {
        $article = EducationalArticle::create([
            'title' => $title,
            'summary' => "{$title} summary.",
            'body' => "{$title} educational content.",
            'category' => $category,
            'target_preference' => $targetPreference,
        ]);

        if ($published) {
            $article->forceFill(['published_at' => now()])->save();
        }

        return $article;
    }

    /**
     * @return list<string>
     */
    private function matchedCardTitles(string $html): array
    {
        preg_match_all(
            '/<article class="matched-article" data-matched-education-card="(?:diet|activity)">.*?<h3><a [^>]*>(.*?)<\\/a><\\/h3>/s',
            $html,
            $matches,
        );

        return array_map(
            static fn (string $title): string => html_entity_decode(strip_tags($title)),
            $matches[1],
        );
    }
}
