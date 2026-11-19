<?php

namespace Tests\Feature;

use App\Models\EducationalArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EducationPreferenceFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_relevance_groups_match_saved_preferences_and_remain_visible_in_the_library(): void
    {
        $user = User::factory()->create(['food_pattern' => 'vegan', 'movement_interest' => 'walking']);
        $article = EducationalArticle::create([
            'title' => 'New grouped relevance article', 'summary' => 'General education.', 'body' => 'Learning content.',
            'article_preferences' => ['food_pattern' => ['vegan'], 'movement_interest' => ['walking']],
            'references' => [['url' => 'https://example.org/source']],
        ]);
        $article->forceFill(['published_at' => now()])->save();

        $response = $this->actingAs($user)->get(route('education.index'))->assertOk()->assertSee('New grouped relevance article');
        $this->assertContains('New grouped relevance article', $this->matchedCardTitles($response->getContent()));
        $this->assertNull($article->fresh()->category);
        $this->assertNull($article->fresh()->target_preference);
    }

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
            ->assertSee('Nutrition Education')
            ->assertSee('Food pattern:')->assertSee('Vegan')
            ->assertSee('Activity interest:')->assertSee('Cycling')
            ->assertSee('Vegan card')
            ->assertSee('General diet card')
            ->assertSee('Cycling card')
            ->assertSee('Recommendations use configured article preference tags when available, with legacy category and target preferences retained for older articles.')
            ->assertSee('Dietary restriction tags do not currently drive matching.')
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

    public function test_missing_preferences_only_match_general_cards_not_no_preference_targets(): void
    {
        $user = User::factory()->create();
        $genericCard = $this->createArticle('General activity card', 'activity', null, true);
        $noPreferenceCard = $this->createArticle('No preference activity card', 'activity', 'no_preference', true);
        $walkingCard = $this->createArticle('Walking-specific activity card', 'activity', 'walking', true);
        $newCyclingTag = EducationalArticle::create([
            'title' => 'Cycling preference tag', 'summary' => 'Cycling summary.', 'body' => 'Cycling content.',
            'article_preferences' => ['movement_interest' => ['cycling']],
        ]);
        $newCyclingTag->forceFill(['published_at' => now()])->save();
        $genericDietCard = $this->createArticle('General diet card', 'diet', null, true);
        $veganCard = $this->createArticle('Vegan-specific diet card', 'diet', 'vegan', true);

        $response = $this->actingAs($user)
            ->get(route('education.index'))
            ->assertOk()
            ->assertSee('Activity interest:')->assertSee('No preference')
            ->assertSee('General activity card')
            ->assertSee('General diet card')
            ->assertSee('No preference activity card')
            ->assertSee('Walking-specific activity card')
            ->assertSee('Vegan-specific diet card');

        $matchedCards = $this->matchedCardTitles($response->getContent());
        $this->assertContains('General activity card', $matchedCards);
        $this->assertContains('General diet card', $matchedCards);
        $this->assertNotContains('No preference activity card', $matchedCards);
        $this->assertNotContains('Walking-specific activity card', $matchedCards);
        $this->assertNotContains($newCyclingTag->title, $matchedCards);

        $this->assertNull($genericCard->target_preference);
        $this->assertSame('no_preference', $noPreferenceCard->target_preference);
        $this->assertSame('walking', $walkingCard->target_preference);
        $this->assertNull($genericDietCard->target_preference);
        $this->assertSame('vegan', $veganCard->target_preference);
    }

    public function test_explicit_no_preference_matches_an_article_targeted_to_no_preference(): void
    {
        $user = User::factory()->create([
            'food_pattern' => 'no_preference',
            'movement_interest' => 'no_preference',
        ]);
        $targeted = $this->createArticle('No preference education card', 'activity', 'no_preference', true);

        $response = $this->actingAs($user)
            ->get(route('education.index'))
            ->assertOk()
            ->assertSee('Activity interest:')->assertSee('No preference');

        $this->assertContains(
            'No preference education card',
            $this->matchedCardTitles($response->getContent()),
        );
        $this->assertSame('no_preference', $targeted->target_preference);
    }

    public function test_new_preference_metadata_takes_precedence_and_supports_multiple_values(): void
    {
        $user = User::factory()->create(['movement_interest' => 'cycling']);
        $legacyGeneric = $this->createArticle('Legacy generic activity', 'activity', null, true);
        $legacyCycling = $this->createArticle('Legacy cycling activity', 'activity', 'cycling', true);
        $newCycling = EducationalArticle::create([
            'title' => 'New cycling activity', 'summary' => 'Cycling summary.', 'body' => 'Cycling content.',
            'article_preferences' => ['movement_interest' => ['walking', 'cycling']],
        ]);
        $newCycling->forceFill(['published_at' => now()])->save();
        $newWalkingConflictsWithGenericLegacy = EducationalArticle::create([
            'title' => 'Walking tag overrides generic legacy target', 'summary' => 'Walking summary.', 'body' => 'Walking content.',
            'category' => 'activity', 'target_preference' => null,
            'article_preferences' => ['movement_interest' => ['walking']],
        ]);
        $newWalkingConflictsWithSpecificLegacy = EducationalArticle::create([
            'title' => 'Walking tag overrides cycling legacy target', 'summary' => 'Walking summary.', 'body' => 'Walking content.',
            'category' => 'activity', 'target_preference' => 'cycling',
            'article_preferences' => ['movement_interest' => ['walking']],
        ]);
        $emptyNewTag = EducationalArticle::create([
            'title' => 'Empty activity tags override generic legacy target', 'summary' => 'Empty summary.', 'body' => 'Empty content.',
            'category' => 'activity', 'target_preference' => null,
            'article_preferences' => ['movement_interest' => []],
        ]);
        $emptyRootMetadata = EducationalArticle::create([
            'title' => 'Empty metadata uses legacy matching', 'summary' => 'Generic summary.', 'body' => 'Generic content.',
            'category' => 'activity', 'target_preference' => null, 'article_preferences' => [],
        ]);
        foreach ([$newWalkingConflictsWithGenericLegacy, $newWalkingConflictsWithSpecificLegacy, $emptyNewTag, $emptyRootMetadata] as $article) {
            $article->forceFill(['published_at' => now()])->save();
        }
        $unpublishedCycling = EducationalArticle::create([
            'title' => 'Unpublished new cycling activity', 'summary' => 'Draft.', 'body' => 'Draft content.',
            'article_preferences' => ['movement_interest' => ['cycling']],
        ]);

        $response = $this->actingAs($user)->get(route('education.index'))->assertOk();
        $matchedCards = $this->matchedCardTitles($response->getContent());

        $this->assertContains($legacyGeneric->title, $matchedCards);
        $this->assertContains($legacyCycling->title, $matchedCards);
        $this->assertContains($newCycling->title, $matchedCards);
        $this->assertContains($emptyRootMetadata->title, $matchedCards);
        $this->assertNotContains($newWalkingConflictsWithGenericLegacy->title, $matchedCards);
        $this->assertNotContains($newWalkingConflictsWithSpecificLegacy->title, $matchedCards);
        $this->assertNotContains($emptyNewTag->title, $matchedCards);
        $this->assertNotContains($unpublishedCycling->title, $matchedCards);
    }

    public function test_articles_without_new_metadata_keep_legacy_target_and_generic_matching(): void
    {
        $user = User::factory()->create(['movement_interest' => 'cycling']);
        $generic = $this->createArticle('Legacy generic', 'activity', null, true);
        $cycling = $this->createArticle('Legacy cycling', 'activity', 'cycling', true);
        $walking = $this->createArticle('Legacy walking', 'activity', 'walking', true);

        $response = $this->actingAs($user)->get(route('education.index'))->assertOk();
        $matchedCards = $this->matchedCardTitles($response->getContent());

        $this->assertContains($generic->title, $matchedCards);
        $this->assertContains($cycling->title, $matchedCards);
        $this->assertNotContains($walking->title, $matchedCards);
    }

    public function test_missing_matching_published_content_shows_clear_empty_states(): void
    {
        $user = User::factory()->create([
            'food_pattern' => 'vegan',
            'movement_interest' => 'cycling',
        ]);
        $this->createArticle('Unpublished vegan draft', 'diet', 'vegan', false);
        $this->createArticle('Unpublished cycling draft', 'activity', 'cycling', false);

        $this->actingAs($user)
            ->get(route('education.index'))
            ->assertOk()
            ->assertSee('No matching nutrition articles yet')
            ->assertSee('No matching activity articles yet')
            ->assertDontSee('Unpublished vegan draft')
            ->assertDontSee('Unpublished cycling draft')
            ->assertDontSee('data-matched-education-card=');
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
            '/<article class="matched-article" data-matched-education-card="(?:diet|activity)">.*?<h4><a [^>]*>(.*?)<\\/a><\\/h4>/s',
            $html,
            $matches,
        );

        return array_map(
            static fn (string $title): string => html_entity_decode(strip_tags($title)),
            $matches[1],
        );
    }
}
