<?php

namespace Tests\Feature;

use App\Models\EducationalArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArticleReaderTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));
    }

    private function article(array $attributes = []): EducationalArticle
    {
        return EducationalArticle::forceCreate([
            'title' => 'Learning article', 'summary' => 'A short summary.', 'body' => 'Article text.',
            'category' => 'diet', 'published_at' => '2026-11-01 00:00:00', ...$attributes,
        ]);
    }

    public function test_related_articles_match_actual_category_and_use_publication_date_then_id_with_a_limit(): void
    {
        $user = User::factory()->create();
        $current = $this->article(['target_preference' => 'vegetarian']);
        $this->article(['title' => 'Older match', 'target_preference' => 'vegetarian', 'published_at' => '2026-10-01 00:00:00']);
        $first = $this->article(['title' => 'First tie', 'category' => null, 'article_preferences' => ['food_pattern' => ['vegetarian']]]);
        $second = $this->article(['title' => 'Second tie', 'category' => null, 'article_preferences' => ['food_pattern' => ['vegetarian']]]);
        $latest = $this->article(['title' => 'Latest match', 'target_preference' => 'vegetarian', 'summary' => '<b>Plain excerpt</b>', 'published_at' => '2026-11-02 00:00:00']);
        $draft = $this->article(['title' => 'Hidden draft', 'published_at' => null]);
        $this->article(['title' => 'Different category', 'category' => 'activity', 'article_preferences' => ['food_pattern' => ['vegan']]]);
        $this->article(['title' => 'Partial category', 'category' => 'dietary']);
        $this->article(['title' => 'Preference only', 'category' => null, 'article_preferences' => ['food_pattern' => ['vegan']]]);

        $response = $this->actingAs($user)->get(route('education.show', $current))->assertOk();

        $this->assertSame([$latest->id, $second->id, $first->id], $response->viewData('relatedArticles')->modelKeys());
        $response->assertSee('Plain excerpt')->assertDontSee('<b>Plain excerpt</b>', false)
            ->assertDontSee('Hidden draft')->assertDontSee('Different category')->assertDontSee('Partial category')->assertDontSee('Preference only')->assertDontSee('Older match');
        $this->get(route('education.show', $draft))->assertNotFound();
        $this->assertNull($draft->fresh()->published_at);
    }

    public function test_publishing_a_matching_article_makes_it_eligible_on_the_next_load(): void
    {
        $user = User::factory()->create();
        $current = $this->article(['category' => null, 'article_preferences' => ['food_pattern' => ['vegetarian']]]);
        $draft = $this->article(['title' => 'Newly published', 'category' => null, 'article_preferences' => ['food_pattern' => ['vegetarian']], 'published_at' => null]);
        $this->actingAs($user)->get(route('education.show', $current))->assertOk()
            ->assertSee('No other published articles in this category yet.')->assertSee('Explore More Articles');

        $draft->forceFill(['published_at' => '2026-11-02 00:00:00'])->save();

        $response = $this->get(route('education.show', $current))->assertOk()->assertSee('Newly published');
        $this->assertSame([$draft->id], $response->viewData('relatedArticles')->modelKeys());
    }

    public function test_saved_admin_classifications_match_independently_of_the_viewer_profile(): void
    {
        $current = $this->article(['category' => null, 'article_preferences' => ['food_pattern' => ['vegetarian'], 'movement_interest' => ['walking']]]);
        $single = $this->article(['category' => null, 'article_preferences' => ['food_pattern' => ['vegetarian']], 'published_at' => '2026-11-04 00:00:00']);
        $multiple = $this->article(['category' => null, 'article_preferences' => ['food_pattern' => ['vegetarian', 'vegan'], 'movement_interest' => ['walking']], 'published_at' => '2026-10-01 00:00:00']);
        $this->article(['title' => 'Profile-only match', 'category' => null, 'article_preferences' => ['food_pattern' => ['vegan']]]);
        $this->article(['title' => 'Overridden legacy match', 'target_preference' => 'vegetarian', 'article_preferences' => ['food_pattern' => ['vegan']]]);
        $this->article(['title' => 'Cleared legacy match', 'target_preference' => 'vegetarian', 'article_preferences' => ['food_pattern' => []]]);
        $this->article(['title' => 'Unpublished classification match', 'published_at' => null, 'article_preferences' => ['food_pattern' => ['vegetarian']]]);

        $response = $this->actingAs(User::factory()->create(['food_pattern' => 'vegan']))->get(route('education.show', $current))->assertOk();

        $this->assertSame([$multiple->id, $single->id], $response->viewData('relatedArticles')->modelKeys());
        $response->assertSee('Main food pattern: Vegetarian')->assertSee('Activity you prefer most: Walking')
            ->assertDontSee('Profile-only match')->assertDontSee('Overridden legacy match')->assertDontSee('Cleared legacy match')->assertDontSee('Unpublished classification match');
        $this->assertSame(['Activity you prefer most: Walking', 'Main food pattern: Vegetarian'], $current->sharedClassificationLabels($multiple));
    }

    public function test_genuine_empty_classification_matches_do_not_fall_back_to_unrelated_articles(): void
    {
        $current = $this->article(['category' => null, 'article_preferences' => ['food_pattern' => ['vegetarian']]]);
        $this->article(['category' => null, 'article_preferences' => ['food_pattern' => ['vegan']]]);
        $this->article(['category' => null, 'article_preferences' => ['food_pattern' => ['vegetarian']], 'published_at' => null]);

        $response = $this->actingAs(User::factory()->create())->get(route('education.show', $current))->assertOk();

        $this->assertCount(0, $response->viewData('relatedArticles'));
        $response->assertSee('No other published articles in this category yet.');
    }

    public function test_articles_without_any_saved_classification_have_no_related_results(): void
    {
        $current = $this->article(['category' => null, 'article_preferences' => []]);
        $this->article();

        $response = $this->actingAs(User::factory()->create())->get(route('education.show', $current))->assertOk();

        $this->assertCount(0, $response->viewData('relatedArticles'));
    }

    public function test_article_pdf_exports_every_section_without_private_information_before_and_after_rating(): void
    {
        $user = User::factory()->create(['name' => 'PRIVATE PROFILE NAME', 'email' => 'private-profile@example.org']);
        $article = $this->article([
            'title' => '../A / Safe: Article', 'category' => null,
            'article_preferences' => ['food_pattern' => ['vegetarian']],
            'body' => "ORIGINAL CONTENT HEADING\nA preserved single line break.\n\n".str_repeat("A readable paragraph for the complete article PDF. All sections remain available regardless of the selected tab.\n\n", 80)."<script>alert('literal text')</script>",
            'takeaways' => ['Complete takeaway'], 'practical_example' => "Complete practical example.\n\nAnother example paragraph.",
            'youtube_urls' => ['https://youtu.be/abcdefghijk'], 'youtube_titles' => ['Original educational video'],
            'references' => [['url' => 'https://example.org/source/'.str_repeat('long-reference-', 15), 'label' => 'Original reference']],
        ]);
        $this->actingAs($user);
        $before = $this->get(route('education.pdf', $article))->assertOk()->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename=a-safe-article.pdf');
        $this->assertStringStartsWith('%PDF-', $before->getContent());
        $article->reviews()->create(['user_id' => $user->id, 'rating' => 4, 'feedback_text' => 'PRIVATE WRITTEN FEEDBACK', 'admin_response' => 'PRIVATE ADMIN REPLY']);

        $after = $this->get(route('education.pdf', $article))->assertOk()->assertHeader('content-type', 'application/pdf');
        $html = view('education.pdf', ['article' => $article, 'sections' => $article->readingSections()])->render();

        foreach (['ORIGINAL CONTENT HEADING', 'Complete takeaway', 'Complete practical example.', 'Original educational video', 'https://youtu.be/abcdefghijk', 'Original reference', 'Main food pattern: Vegetarian', 'This article provides general education'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        foreach (['PRIVATE PROFILE NAME', 'private-profile@example.org', 'PRIVATE WRITTEN FEEDBACK', 'PRIVATE ADMIN REPLY', 'Related Articles', '<form', '<script>'] as $private) {
            $this->assertStringNotContainsString($private, $html);
        }
        $this->get(route('education.show', $article))->assertOk()->assertSee(route('education.pdf', $article))->assertSee('Your Article Review');
        if ($directory = getenv('ARTICLE_READER_FIXTURES')) {
            if (! is_dir($directory)) {
                mkdir($directory, 0777, true);
            }
            file_put_contents($directory.'/article-before-rating.pdf', $before->getContent());
            file_put_contents($directory.'/article-after-rating.pdf', $after->getContent());
        }
    }

    public function test_direct_article_pdf_requests_enforce_authentication_verification_roles_and_publication(): void
    {
        $article = $this->article();
        $draft = $this->article(['published_at' => null]);
        $this->get(route('education.pdf', $article))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())->get(route('education.pdf', $article))->assertRedirect(route('verification.notice'));
        $this->actingAs(User::factory()->create(['is_active' => false]))->get(route('education.pdf', $article))->assertForbidden();
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('education.pdf', $draft))->assertNotFound();
        $this->get(route('education.pdf', 999999))->assertNotFound();
        $this->get(route('admin.education.pdf', $article))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('education.pdf', $article))->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.education.pdf', $article))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('admin.education.pdf', $draft))->assertNotFound();
        $this->assertNull($draft->fresh()->published_at);
    }

    public function test_reader_omits_empty_sections_preserves_order_and_escapes_content_with_a_readable_fallback(): void
    {
        $article = $this->article([
            'body' => '   ', 'takeaways' => [' ', 'Keep this takeaway'], 'practical_example' => " \n ",
            'youtube_urls' => ['https://example.org/not-youtube'],
            'references' => [['label' => 'Legacy source', 'url' => 'javascript:alert(1)']],
        ]);
        $response = $this->actingAs(User::factory()->create())->get(route('education.show', $article))->assertOk();

        $this->assertSame(['takeaways', 'references'], array_keys($article->readingSections()));
        $response->assertSee('Keep this takeaway')->assertSee('Legacy source')->assertDontSee('href="javascript:', false)
            ->assertDontSee('article-tab-body')->assertDontSee('article-tab-example')->assertDontSee('article-tab-videos');
        $dom = new \DOMDocument;
        $dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(0, $xpath->query('//*[@data-reader-panel and @hidden]')->length);
        $this->assertSame(0, $xpath->query('//*[@data-reader-panel]//form')->length);
        $this->assertSame(1, $xpath->query('//nav[@data-reader-tabs and @hidden]')->length);

        $article->forceFill(['references' => [['url' => 'javascript:alert(1)', 'label' => ' ']]])->save();
        $this->get(route('education.show', $article))->assertOk()->assertDontSee('article-tab-references');

        $article->forceFill(['body' => '<script>alert("text only")</script>'])->save();
        $this->get(route('education.show', $article))->assertOk()->assertSee($article->body)->assertDontSee($article->body, false);
    }

    public function test_reader_browser_fixtures_render_full_missing_and_empty_sections(): void
    {
        $user = User::factory()->create();
        $article = $this->article([
            'title' => 'Everyday health education',
            'category' => null,
            'article_preferences' => ['food_pattern' => ['vegetarian', 'plant_forward'], 'movement_interest' => ['walking']],
            'body' => str_repeat("A long article paragraph that preserves its original content and comfortable reading width.\n\n", 100),
            'takeaways' => ['A useful takeaway'], 'practical_example' => 'An everyday example.',
            'youtube_urls' => ['https://youtu.be/abcdefghijk'], 'youtube_titles' => ['A helpful video'],
            'references' => [['label' => '', 'url' => 'https://example.org/'.str_repeat('unbroken', 40)]],
        ]);
        $this->article([
            'title' => 'Building balanced vegetarian meals around familiar foods, busy days and the flavours you already enjoy',
            'category' => null, 'article_preferences' => ['food_pattern' => ['vegetarian'], 'movement_interest' => ['walking']],
            'summary' => str_repeat('Make room for familiar ingredients and flexible everyday routines. ', 4),
        ]);
        $this->article(['title' => 'Small swaps', 'target_preference' => 'vegetarian', 'summary' => 'A short excerpt.']);
        $this->article(['title' => 'Plant-forward choices: A Practical Guide', 'target_preference' => 'plant_forward', 'summary' => 'Explore plant-forward meals while keeping the ingredients and flavours you enjoy.']);
        $full = $this->actingAs($user)->get(route('education.show', $article))->assertOk();
        $this->assertSame(['body', 'takeaways', 'example', 'videos', 'references'], array_keys($article->readingSections()));
        $article->forceFill(['body' => ' ', 'takeaways' => ['First available section'], 'practical_example' => null, 'youtube_urls' => [], 'references' => []])->save();
        $missing = $this->get(route('education.show', $article))->assertOk();
        $article->forceFill(['takeaways' => []])->save();
        $empty = $this->get(route('education.show', $article))->assertOk();
        $this->assertSame([], $article->readingSections());

        if ($directory = getenv('ARTICLE_READER_FIXTURES')) {
            if (! is_dir($directory)) {
                mkdir($directory, 0777, true);
            }
            foreach (['reader' => $full, 'missing' => $missing, 'empty' => $empty] as $name => $response) {
                file_put_contents($directory.'/'.$name.'.html', $response->getContent());
            }
        }
    }
}
