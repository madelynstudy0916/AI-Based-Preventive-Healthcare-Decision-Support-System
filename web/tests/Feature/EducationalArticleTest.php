<?php

namespace Tests\Feature;

use App\Models\EducationalArticle;
use App\Models\User;
use App\Services\CloudinaryImageStorage;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EducationalArticleTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        // Never allow these migration and persistence checks to use a shared connection.
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        return $admin;
    }

    private function articleData(): array
    {
        return [
            'title' => 'Everyday learning', 'summary' => 'A short summary.',
            'body' => "First paragraph.\n\n<script>alert('text only')</script>",
            'preference_categories' => ['movement_interest', 'food_pattern', 'dietary_restrictions'],
            'article_preferences' => [
                'movement_interest' => ['walking', 'cycling'],
                'food_pattern' => ['plant_forward', 'vegan'],
                'dietary_restrictions' => ['gluten_free'],
            ],
            'references' => [['url' => 'https://example.org/learning', 'label' => 'Education source']],
            'takeaways' => ['A short takeaway'], 'practical_example' => "Everyday example.\nAnother line.",
            'youtube_urls' => ['https://youtu.be/abcdefghijk'],
            'youtube_titles' => ['A helpful video'],
        ];
    }

    public function test_incomplete_draft_can_be_saved_reopened_and_published_after_completion(): void
    {
        $this->admin();
        $this->get(route('admin.articles.create'))->assertOk()->assertSee('Categories and preferences')->assertSee('Gardening')->assertDontSee('type="file"', false)->assertDontSee('value="no_preference"', false)->assertDontSee('value="none"', false);
        $this->post(route('admin.articles.store'), ['intent' => 'draft'])->assertSessionHasNoErrors();
        $article = EducationalArticle::firstOrFail();
        $this->assertSame('', $article->title);
        $this->assertSame([], $article->article_preferences);
        $this->assertSame([], $article->references);
        $this->assertNull($article->published_at);
        $this->get(route('admin.articles.edit', $article))->assertOk()->assertSee('Save draft');
        $this->patch(route('admin.articles.publish', $article))->assertRedirect(route('admin.articles.edit', $article))->assertSessionHasErrors(['title', 'summary', 'body', 'preference_categories', 'references']);

        $data = $this->articleData();
        $this->put(route('admin.articles.update', $article), $data)->assertSessionHasNoErrors();
        $this->assertSame($data['article_preferences'], $article->fresh()->article_preferences);
        $this->assertSame($data['references'], $article->fresh()->references);
        $this->assertNull($article->fresh()->category);
        $this->get(route('admin.articles.edit', $article))->assertOk()->assertSee('Education source')->assertSee('https://example.org/learning');
        $this->patch(route('admin.articles.publish', $article))->assertRedirect(route('admin.articles.index'))->assertSessionHasNoErrors();
        $this->assertNotNull($article->fresh()->published_at);
        $this->assertNull($article->fresh()->reviewed_at);
        $this->put(route('admin.articles.update', $article), ['title' => 'Incomplete edit', 'intent' => 'draft'])->assertSessionHasNoErrors();
        $this->assertNull($article->fresh()->published_at);
        $this->assertSame([], $article->fresh()->article_preferences);
        $this->assertSame([], $article->fresh()->references);
    }

    public function test_editor_publish_saves_current_values_and_unpublish_still_works(): void
    {
        $this->admin();
        $this->post(route('admin.articles.store'), [...$this->articleData(), 'intent' => 'publish'])->assertRedirect(route('admin.articles.index'))->assertSessionHasNoErrors();
        $article = EducationalArticle::firstOrFail();
        $this->assertNotNull($article->published_at);
        $this->put(route('admin.articles.update', $article), [...$this->articleData(), 'title' => 'Current entered version', 'intent' => 'publish'])->assertSessionHasNoErrors();
        $this->assertSame('Current entered version', $article->fresh()->title);
        $this->assertNotNull($article->fresh()->published_at);
        $this->patch(route('admin.articles.unpublish', $article))->assertRedirect(route('admin.articles.index'));
        $this->assertNull($article->fresh()->published_at);
    }

    public function test_duplicate_article_titles_are_rejected_after_trim_and_case_normalization(): void
    {
        $this->admin();
        $draft = EducationalArticle::create(['title' => '  Benefits of Walking  ', 'summary' => 'Draft', 'body' => 'Content']);
        $published = EducationalArticle::create(['title' => 'Managing Blood Pressure', 'summary' => 'Published', 'body' => 'Content', 'published_at' => now()]);
        $this->assertSame('Benefits of Walking', $draft->title);

        $duplicateDraft = $this->articleData();
        $duplicateDraft['title'] = " \tbenefits of walking \n";
        $duplicateDraft['summary'] = 'Keep this submitted summary';
        $this->from(route('admin.articles.create'))
            ->post(route('admin.articles.store'), [...$duplicateDraft, 'intent' => 'draft'])
            ->assertRedirect(route('admin.articles.create'))
            ->assertSessionHasErrors(['title' => 'An article with this title already exists. Please use a different title.'])
            ->assertSessionHasInput('summary', 'Keep this submitted summary')
            ->assertSessionHasInput('title', 'benefits of walking');
        $this->assertDatabaseCount('educational_articles', 2);
        $this->assertSame('Draft', $draft->fresh()->summary);
        $this->post(route('admin.articles.store'), [...$this->articleData(), 'title' => ' managing blood pressure ', 'intent' => 'draft'])
            ->assertSessionHasErrors('title');
        $this->post(route('admin.articles.store'), [...$this->articleData(), 'title' => 'Benefits of Walking', 'intent' => 'publish'])
            ->assertSessionHasErrors('title');
        $this->assertDatabaseCount('educational_articles', 2);
        $this->assertSame('Published', $published->fresh()->summary);

        $this->post(route('admin.articles.store'), [...$this->articleData(), 'title' => '  A New Education Topic  ', 'intent' => 'draft'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('educational_articles', 3);
        $this->assertDatabaseHas('educational_articles', ['title' => 'A New Education Topic']);
    }

    public function test_duplicate_title_error_is_rendered_beneath_and_associated_with_title_input(): void
    {
        $this->admin();
        EducationalArticle::create(['title' => 'Existing title', 'summary' => 'Draft', 'body' => 'Content']);
        $response = $this->from(route('admin.articles.create'))->followingRedirects()
            ->post(route('admin.articles.store'), ['title' => 'existing TITLE', 'summary' => 'Retained summary', 'intent' => 'draft'])
            ->assertOk()->assertSee('An article with this title already exists. Please use a different title.')
            ->assertSee('Retained summary');

        $dom = new \DOMDocument;
        $dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//input[@id="title" and @aria-invalid="true" and contains(@aria-describedby, "error-title")]')->length);
        $this->assertStringContainsString('An article with this title already exists. Please use a different title.', $xpath->query('//div[@id="error-title"]')->item(0)->textContent);
        $this->assertSame(1, EducationalArticle::count());
    }

    public function test_article_title_validation_excludes_own_record_and_rejects_other_record_edits_and_publish(): void
    {
        $this->admin();
        $article = EducationalArticle::create([
            'title' => 'Walking Every Day', 'summary' => 'Draft', 'body' => 'Content',
            'article_preferences' => ['food_pattern' => ['vegan']],
            'references' => [['url' => 'https://example.org/walking', 'label' => 'Source']],
        ]);
        $other = EducationalArticle::create(['title' => 'Balanced Meals', 'summary' => 'Published', 'body' => 'Content', 'published_at' => now()]);

        $this->put(route('admin.articles.update', $article), [
            'title' => ' Walking Every Day ', 'summary' => 'Updated summary', 'body' => 'Updated content', 'intent' => 'draft',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Walking Every Day', $article->fresh()->title);
        $this->assertSame('Updated summary', $article->fresh()->summary);
        $this->from(route('admin.articles.edit', $article))
            ->put(route('admin.articles.update', $article), [
                'title' => ' BALANCED MEALS ', 'summary' => 'Should not save', 'body' => 'Should not save', 'intent' => 'draft',
            ])->assertSessionHasErrors('title');
        $this->assertSame('Updated summary', $article->fresh()->summary);
        $this->assertSame('Balanced Meals', $other->fresh()->title);

        $this->put(route('admin.articles.update', $other), [
            ...$this->articleData(), 'title' => 'Balanced Meals', 'intent' => 'publish',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Balanced Meals', $other->fresh()->title);
        $this->assertNotNull($other->fresh()->published_at);

        $article->forceFill(['title' => 'Balanced Meals', 'published_at' => null])->save();
        $this->patch(route('admin.articles.publish', $article))
            ->assertRedirect(route('admin.articles.edit', $article))->assertSessionHasErrors('title');
        $this->assertNull($article->fresh()->published_at);
        $this->assertSame(2, EducationalArticle::count());
    }

    public function test_filtered_article_empty_state_places_clear_action_after_description_and_resets_filters(): void
    {
        $this->admin();
        EducationalArticle::create(['title' => 'Existing article', 'summary' => 'Summary', 'body' => 'Content']);
        $response = $this->get(route('admin.articles.index', ['search' => 'no match']))
            ->assertOk()->assertSee('0 articles found')->assertSee('No articles match these filters')
            ->assertSee('Try changing the search, category, status, or date range.');

        $dom = new \DOMDocument;
        $dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(0, $xpath->query('//nav[@aria-label="Article pages"]')->length);
        $elements = $xpath->query('//section[contains(concat(" ", normalize-space(@class), " "), " article-empty ")]/*');
        $this->assertSame(['h2', 'p', 'a'], array_map(fn ($node) => $node->nodeName, iterator_to_array($elements)));
        $this->assertSame(route('admin.articles.index'), $elements->item(2)->getAttribute('href'));

        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.education-article-list .article-empty { display: grid;', $css);
        $this->assertStringContainsString('.education-article-list .article-empty .button { display: inline-flex;', $css);
        $this->get($elements->item(2)->getAttribute('href'))->assertOk()->assertSee('Existing article')->assertSee('Showing 1');
    }

    public function test_mismatched_or_unknown_listing_preference_is_cleared_without_rejecting_the_filter_page(): void
    {
        $this->admin();
        EducationalArticle::create([
            'title' => 'Walking education', 'summary' => 'Summary', 'body' => 'Content',
            'published_at' => now(), 'article_preferences' => ['movement_interest' => ['walking']],
        ]);
        EducationalArticle::create([
            'title' => 'Vegan education', 'summary' => 'Summary', 'body' => 'Content',
            'published_at' => now(), 'article_preferences' => ['food_pattern' => ['vegan']],
        ]);

        foreach (['food_pattern:vegan', 'invented:value'] as $preference) {
            $response = $this->get(route('admin.articles.index', [
                'category' => 'movement_interest', 'preference' => $preference,
            ]))->assertOk()->assertSee('Walking education')->assertDontSee('Vegan education');

            $dom = new \DOMDocument;
            $dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($dom);
            $this->assertSame(1, $xpath->query('//select[@id="article-category"]/option[@value="movement_interest" and @selected]')->length);
            $this->assertSame(1, $xpath->query('//select[@id="article-preference"]/option[@value="" and @selected]')->length);
        }
    }

    public function test_article_preference_filter_options_are_grouped_for_dependent_selection(): void
    {
        $this->admin();
        $response = $this->get(route('admin.articles.index'))->assertOk();

        $dom = new \DOMDocument;
        $dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        foreach (array_keys(EducationalArticle::preferenceGroups()) as $group) {
            $this->assertSame(1, $xpath->query('//select[@id="article-preference"]/optgroup[@data-preference-group="'.$group.'"]')->length);
        }
    }

    public function test_article_pagination_keeps_filters_and_marks_first_middle_and_last_pages(): void
    {
        $this->admin();
        foreach (range(1, 21) as $number) {
            EducationalArticle::create([
                'title' => 'Filtered result '.$number, 'summary' => 'Summary', 'body' => 'Content',
                'published_at' => now(), 'article_preferences' => ['food_pattern' => ['vegan']],
            ]);
        }
        $filters = ['search' => 'Filtered result', 'category' => 'food_pattern', 'preference' => 'food_pattern:vegan'];

        $first = $this->get(route('admin.articles.index', $filters))->assertOk()->assertSee('Showing 1')->assertSee('of 21 articles');
        $firstDom = new \DOMDocument;
        $firstDom->loadHTML($first->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $firstXpath = new \DOMXPath($firstDom);
        $this->assertSame('1', trim($firstXpath->query('//nav[@aria-label="Article pages"]//*[@aria-current="page"]')->item(0)->textContent));
        $this->assertSame(1, $firstXpath->query('//nav[@aria-label="Article pages"]//*[@aria-label="Previous page" and @aria-disabled="true"]')->length);
        $nextUrl = $firstXpath->query('//nav[@aria-label="Article pages"]//a[@rel="next"]')->item(0)->getAttribute('href');
        parse_str(parse_url($nextUrl, PHP_URL_QUERY), $nextQuery);
        $this->assertSame([...$filters, 'page' => '2'], $nextQuery);

        $middle = $this->get(route('admin.articles.index', [...$filters, 'page' => 2]))->assertOk()->assertSee('Showing 11')->assertSee('of 21 articles');
        $middleDom = new \DOMDocument;
        $middleDom->loadHTML($middle->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $middleXpath = new \DOMXPath($middleDom);
        $this->assertSame('2', trim($middleXpath->query('//nav[@aria-label="Article pages"]//*[@aria-current="page"]')->item(0)->textContent));
        $this->assertSame(1, $middleXpath->query('//nav[@aria-label="Article pages"]//a[@rel="prev"]')->length);
        $this->assertSame(1, $middleXpath->query('//nav[@aria-label="Article pages"]//a[@rel="next"]')->length);
        $previousUrl = $middleXpath->query('//nav[@aria-label="Article pages"]//a[@rel="prev"]')->item(0)->getAttribute('href');
        parse_str(parse_url($previousUrl, PHP_URL_QUERY), $previousQuery);
        $this->assertSame([...$filters, 'page' => '1'], $previousQuery);
        $middleNextUrl = $middleXpath->query('//nav[@aria-label="Article pages"]//a[@rel="next"]')->item(0)->getAttribute('href');
        parse_str(parse_url($middleNextUrl, PHP_URL_QUERY), $middleNextQuery);
        $this->assertSame([...$filters, 'page' => '3'], $middleNextQuery);

        $last = $this->get(route('admin.articles.index', [...$filters, 'page' => 3]))->assertOk()->assertSee('Showing 21')->assertSee('of 21 articles');
        $lastDom = new \DOMDocument;
        $lastDom->loadHTML($last->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $lastXpath = new \DOMXPath($lastDom);
        $this->assertSame('3', trim($lastXpath->query('//nav[@aria-label="Article pages"]//*[@aria-current="page"]')->item(0)->textContent));
        $this->assertSame(1, $lastXpath->query('//nav[@aria-label="Article pages"]//*[@aria-label="Next page" and @aria-disabled="true"]')->length);

        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.education-article-list .article-pagination-list, .cp-education-pagination .article-pagination-list { display: flex; flex-wrap: wrap;', $css);
        $this->assertStringContainsString('.education-article-list .pagination-wrap, .cp-education-pagination { justify-content: center; }', $css);
    }

    public static function categoryFailures(): array
    {
        return [
            'no category' => [[], [], 'preference_categories'],
            'empty selected' => [['food_pattern'], ['food_pattern' => []], 'article_preferences.food_pattern'],
            'all food options' => [['food_pattern'], ['food_pattern' => ['plant_forward', 'vegetarian', 'vegan', 'pescatarian']], 'article_preferences.food_pattern'],
            'all movement options' => [['movement_interest'], ['movement_interest' => ['walking', 'cycling', 'swimming', 'dancing', 'gardening']], 'article_preferences.movement_interest'],
            'all restrictions' => [['dietary_restrictions'], ['dietary_restrictions' => ['lactose_free', 'gluten_free', 'nut_avoidance', 'seafood_avoidance', 'other']], 'article_preferences.dietary_restrictions'],
            'wrong group' => [['food_pattern'], ['food_pattern' => ['walking']], 'article_preferences.food_pattern.0'],
            'unknown value' => [['food_pattern'], ['food_pattern' => ['unknown']], 'article_preferences.food_pattern.0'],
            'no preference' => [['food_pattern'], ['food_pattern' => ['no_preference']], 'article_preferences.food_pattern.0'],
            'none' => [['dietary_restrictions'], ['dietary_restrictions' => ['none']], 'article_preferences.dietary_restrictions.0'],
            'duplicate option' => [['food_pattern'], ['food_pattern' => ['vegan', 'vegan']], 'article_preferences.food_pattern.0'],
            'duplicate category' => [['food_pattern', 'food_pattern'], ['food_pattern' => ['vegan']], 'preference_categories.0'],
            'unknown category' => [['invented'], [], 'preference_categories.0'],
            'unknown group' => [['food_pattern'], ['invented' => ['vegan']], 'article_preferences'],
            'unselected group' => [['food_pattern'], ['food_pattern' => ['vegan'], 'movement_interest' => ['walking']], 'article_preferences.movement_interest'],
        ];
    }

    #[DataProvider('categoryFailures')]
    public function test_publication_rejects_invalid_category_selections(array $categories, array $preferences, string $error): void
    {
        $this->admin();
        $this->post(route('admin.articles.store'), [
            ...$this->articleData(), 'intent' => 'publish',
            'preference_categories' => $categories, 'article_preferences' => $preferences,
        ])->assertSessionHasErrors($error);
        $this->assertDatabaseCount('educational_articles', 0);
    }

    public function test_drafts_allow_incomplete_categories_but_reject_unknown_or_duplicate_values(): void
    {
        $this->admin();
        $this->post(route('admin.articles.store'), ['preference_categories' => ['food_pattern']])->assertSessionHasNoErrors();
        $this->assertSame(['food_pattern' => []], EducationalArticle::firstOrFail()->article_preferences);
        $this->post(route('admin.articles.store'), ['preference_categories' => ['food_pattern'], 'article_preferences' => ['food_pattern' => ['unknown']]])->assertSessionHasErrors('article_preferences.food_pattern.0');
        $this->post(route('admin.articles.store'), ['preference_categories' => ['food_pattern'], 'article_preferences' => ['food_pattern' => ['vegan', 'vegan']]])->assertSessionHasErrors('article_preferences.food_pattern.0');
    }

    public function test_one_two_and_three_groups_and_each_valid_food_count_can_publish(): void
    {
        $this->admin();
        foreach ([1, 2, 3] as $count) {
            $data = $this->articleData();
            $data['title'] = 'Published preference groups '.$count;
            $data['article_preferences'] = array_slice($data['article_preferences'], 0, $count);
            $data['preference_categories'] = array_keys($data['article_preferences']);
            $this->post(route('admin.articles.store'), [...$data, 'intent' => 'publish'])->assertSessionHasNoErrors();
        }
        foreach ([1, 2, 3] as $count) {
            $data = $this->articleData();
            $data['title'] = 'Published food selections '.$count;
            $data['article_preferences']['food_pattern'] = array_slice(['plant_forward', 'vegetarian', 'vegan'], 0, $count);
            $this->post(route('admin.articles.store'), [...$data, 'intent' => 'publish'])->assertSessionHasNoErrors();
        }
    }

    public static function referenceBoundaries(): array
    {
        return ['zero draft' => [0, 'draft', true], 'zero publish' => [0, 'publish', false], 'one' => [1, 'publish', true], 'ten' => [10, 'publish', true], 'eleven publish' => [11, 'publish', false], 'eleven draft' => [11, 'draft', false]];
    }

    #[DataProvider('referenceBoundaries')]
    public function test_reference_count_boundaries(int $count, string $intent, bool $valid): void
    {
        $this->admin();
        $references = array_map(fn ($i) => ['url' => 'https://example.org/source/'.$i, 'label' => 'Source '.$i], range(1, max(1, $count)));
        if (! $count) {
            $references = [['url' => '', 'label' => '']];
        }
        $response = $this->post(route('admin.articles.store'), [...$this->articleData(), 'references' => $references, 'intent' => $intent]);
        if ($valid) {
            $response->assertSessionHasNoErrors();
            $this->assertCount($count, EducationalArticle::firstOrFail()->references);
        } else {
            $response->assertSessionHasErrors('references');
            $this->assertDatabaseCount('educational_articles', 0);
        }
    }

    public static function invalidReferences(): array
    {
        return [
            'ftp' => [[['url' => 'ftp://example.org/source']], 'references.0.url'],
            'javascript' => [[['url' => 'javascript:alert(1)']], 'references.0.url'],
            'invalid' => [[['url' => 'not a URL']], 'references.0.url'],
            'label only' => [[['label' => 'Missing URL']], 'references.0.url'],
            'duplicate' => [[['url' => 'https://example.org/source'], ['url' => 'https://example.org/source']], 'references.1.url'],
            'canonical duplicate' => [[['url' => 'https://EXAMPLE.org:443/source#first'], ['url' => 'https://example.org/source#second']], 'references.1.url'],
            'bad entry' => [['not an object'], 'references.0'],
            'unknown entry key' => [[['url' => 'https://example.org', 'unexpected' => true]], 'references.0'],
            'url array' => [[['url' => ['invalid']]], 'references.0.url'],
            'too long label' => [[['url' => 'https://example.org', 'label' => str_repeat('x', 181)]], 'references.0.label'],
            'too long url' => [[['url' => 'https://example.org/'.str_repeat('x', 2048)]], 'references.0.url'],
        ];
    }

    #[DataProvider('invalidReferences')]
    public function test_populated_references_are_validated_even_for_drafts(array $references, string $error): void
    {
        $this->admin();
        $this->post(route('admin.articles.store'), ['references' => $references])->assertSessionHasErrors($error);
    }

    public function test_blank_optional_rows_are_ignored_before_counting(): void
    {
        $this->admin();
        $references = array_fill(0, 11, ['url' => '', 'label' => '']);
        $references[0] = [];
        $references[5] = ['url' => 'https://example.org/source'];
        $this->post(route('admin.articles.store'), [...$this->articleData(), 'references' => $references, 'intent' => 'publish'])->assertSessionHasNoErrors();
        $this->assertSame([['url' => 'https://example.org/source']], EducationalArticle::firstOrFail()->references);
    }

    public function test_legacy_metadata_and_images_are_preserved_without_storage_calls(): void
    {
        $this->admin();
        $this->app->bind(CloudinaryImageStorage::class, fn () => throw new \RuntimeException('Article code must not resolve Cloudinary'));
        $article = EducationalArticle::create(['category' => 'diet', 'target_preference' => 'vegan', 'source_name' => 'Legacy source', 'source_url' => 'https://example.org/legacy', 'reviewed_at' => '2026-10-12', 'title' => 'Legacy', 'summary' => 'Summary', 'body' => 'Body']);
        $article->forceFill(['cover_image_path' => 'https://example.org/old-cover.png', 'cover_image_public_id' => 'old-cover'])->save();
        $this->get(route('admin.articles.edit', $article))->assertOk()->assertSee('Legacy source')->assertSee('https://example.org/legacy')->assertDontSee('old-cover.png');
        $this->put(route('admin.articles.update', $article), $this->articleData())->assertSessionHasNoErrors();
        $article->refresh();
        $this->assertSame('vegan', $article->target_preference);
        $this->assertSame('diet', $article->category);
        $this->assertSame('Legacy source', $article->source_name);
        $this->assertSame('2026-10-12', $article->reviewed_at->format('Y-m-d'));
        $this->assertSame('old-cover', $article->cover_image_public_id);
        $this->patch(route('admin.articles.publish', $article))->assertSessionHasNoErrors();
        $this->get(route('admin.education.show', $article))->assertOk()->assertDontSee('old-cover.png')->assertSee('Education source')->assertSee('Recorded content review date');
        $this->patch(route('admin.articles.unpublish', $article))->assertSessionHasNoErrors();
    }

    public function test_image_submissions_are_rejected_on_create_update_publish_and_unpublish(): void
    {
        $this->admin();
        $this->app->bind(CloudinaryImageStorage::class, fn () => throw new \RuntimeException('Cloudinary must not be resolved'));
        $article = EducationalArticle::create(['title' => '', 'summary' => '', 'body' => '']);
        $payload = ['cover_image' => UploadedFile::fake()->create('cover.png', 10, 'image/png'), 'supporting_images' => [UploadedFile::fake()->create('extra.png', 10, 'image/png')]];
        $this->post(route('admin.articles.store'), [...$this->articleData(), ...$payload])->assertSessionHasErrors(['cover_image', 'supporting_images']);
        $this->put(route('admin.articles.update', $article), ['cover_image_path' => 'https://example.org/image'])->assertSessionHasErrors('cover_image_path');
        $this->patch(route('admin.articles.publish', $article), ['cover_image' => 'unsupported'])->assertSessionHasErrors('cover_image');
        $this->patch(route('admin.articles.unpublish', $article), ['remove_cover_image' => 1])->assertSessionHasErrors('remove_cover_image');
        $this->post(route('admin.articles.store'), ['cover_image' => null])->assertSessionHasErrors('cover_image');
    }

    public function test_values_and_reference_rows_survive_validation_errors(): void
    {
        $this->admin();
        $data = $this->articleData();
        $data['references'][] = ['url' => '', 'label' => 'Keep this partial entry'];
        $this->from(route('admin.articles.create'))->post(route('admin.articles.store'), [...$data, 'intent' => 'publish'])->assertRedirect(route('admin.articles.create'))->assertSessionHasErrors('references.1.url')->assertSessionHasInput('article_preferences', $data['article_preferences']);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->get(route('admin.articles.create'))->assertOk()->assertSee('Keep this partial entry')->assertSee('Reference 2')->assertSee('Everyday learning')->assertSee('Add a URL for this reference, or clear the label to leave the row blank.');
    }

    public function test_cleared_categories_do_not_reappear_from_the_existing_record_after_a_failed_save(): void
    {
        $this->admin();
        $this->post(route('admin.articles.store'), $this->articleData());
        $article = EducationalArticle::firstOrFail();
        $this->from(route('admin.articles.edit', $article))->put(route('admin.articles.update', $article), ['intent' => 'publish', 'title' => 'Keep entered title'])->assertSessionHasErrors('preference_categories');
        $this->withCookie(config('session.cookie'), session()->getId());
        $response = $this->get(route('admin.articles.edit', $article))->assertOk()->assertSee('Keep entered title');
        $this->assertDoesNotMatchRegularExpression('/name="preference_categories\[\]"[^>]*checked/', $response->getContent());
    }

    public function test_failed_database_save_keeps_input_and_shows_an_actionable_error(): void
    {
        $this->admin();
        Event::listen('eloquent.saving: '.EducationalArticle::class, function (): void {
            throw new QueryException('sqlite', 'insert into educational_articles', [], new \PDOException('Simulated isolated write failure'));
        });
        $this->from(route('admin.articles.create'))->post(route('admin.articles.store'), $this->articleData())
            ->assertRedirect(route('admin.articles.create'))->assertSessionHasErrors('save')->assertSessionHasInput('title', 'Everyday learning');
        $this->assertDatabaseCount('educational_articles', 0);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->get(route('admin.articles.create'))->assertOk()->assertSee('Your entries are kept below. Try again;')->assertSee('Everyday learning');
    }

    public function test_additive_migration_preserves_existing_article_columns_and_records(): void
    {
        $migration = require database_path('migrations/2026_11_16_000001_add_preferences_and_references_to_educational_articles.php');
        $migration->down();
        $id = DB::table('educational_articles')->insertGetId([
            'title' => 'Existing article', 'summary' => 'Existing summary', 'body' => 'Existing content',
            'category' => 'diet', 'target_preference' => 'vegan', 'source_url' => 'https://example.org/legacy',
            'cover_image_path' => 'legacy-cover.png', 'reviewed_at' => '2026-10-12',
        ]);
        $migration->up();
        $article = EducationalArticle::findOrFail($id);
        $this->assertSame('Existing article', $article->title);
        $this->assertSame('vegan', $article->target_preference);
        $this->assertSame('https://example.org/legacy', $article->source_url);
        $this->assertSame('legacy-cover.png', $article->cover_image_path);
        $this->assertNull($article->article_preferences);
        $this->assertNull($article->references);
        $this->assertSame([['url' => 'https://example.org/legacy', 'label' => null]], $article->referenceEntries());
    }

    public function test_public_detail_escapes_text_hides_images_and_keeps_youtube_playback_and_footer(): void
    {
        $this->admin();
        $this->post(route('admin.articles.store'), [...$this->articleData(), 'intent' => 'publish']);
        $article = EducationalArticle::firstOrFail();
        $this->actingAs(User::factory()->create());
        $this->get(route('education.show', $article))->assertOk()->assertSee('<script>alert(\'text only\')</script>')->assertDontSee("<script>alert('text only')</script>", false)->assertSee('References')->assertSee('noopener noreferrer')->assertSee('www.youtube-nocookie.com/embed/abcdefghijk')->assertSee('A helpful video')->assertSee('videoDialog.showModal()', false)->assertSee('general education, not a diagnosis')->assertSee('CarePulse')->assertDontSee('Supporting images');
        $this->get(route('education.index'))->assertOk()->assertSee('Everyday learning');
        $article->forceFill(['published_at' => null])->save();
        $this->get(route('education.show', $article))->assertNotFound();
    }

    public function test_video_dialog_has_explicit_viewport_centering_and_responsive_constraints(): void
    {
        $styles = file_get_contents(resource_path('css/article-detail.css'));

        $this->assertStringContainsString('.cp-article-video-dialog { position: fixed;', $styles);
        $this->assertStringContainsString('inset: 0;', $styles);
        $this->assertStringContainsString('margin: auto;', $styles);
        $this->assertStringContainsString('max-height: calc(100dvh - 2rem);', $styles);
        $this->assertStringContainsString('overscroll-behavior: contain;', $styles);
        $this->assertStringContainsString('aspect-ratio: 16 / 9;', $styles);
        $this->assertStringContainsString('overflow-wrap: anywhere;', $styles);
    }

    public function test_legacy_source_fallback_is_safe_and_new_empty_references_do_not_fabricate_legacy_links(): void
    {
        $this->actingAs(User::factory()->create());
        $article = EducationalArticle::create(['title' => 'Legacy', 'summary' => 'Summary', 'body' => 'Content', 'source_name' => '<unsafe title>', 'source_url' => 'https://example.org/source']);
        $article->forceFill(['published_at' => now()])->save();
        $this->get(route('education.show', $article))->assertOk()->assertSee('<unsafe title>')->assertSee('https://example.org/source');
        $article->update(['source_url' => 'javascript:alert(1)']);
        $this->get(route('education.show', $article))->assertOk()->assertDontSee('href="javascript:', false);
        $article->update(['references' => []]);
        $this->assertSame([], $article->referenceEntries());
    }

    public function test_youtube_takeaway_and_structure_limits_are_enforced(): void
    {
        $this->admin();
        $this->post(route('admin.articles.store'), ['youtube_urls' => array_fill(0, 4, 'https://youtu.be/abcdefghijk'), 'takeaways' => ['a', 'b', 'c', 'd']])->assertSessionHasErrors(['youtube_urls', 'takeaways']);
        foreach (['https://example.org/video', 'https://youtube.com/watch?v[]=abcdefghijk', 'https://youtu.be/short'] as $url) {
            $this->post(route('admin.articles.store'), ['youtube_urls' => [$url]])->assertSessionHasErrors('youtube_urls.0');
        }
        $this->from(route('admin.articles.create'))->post(route('admin.articles.store'), ['title' => ['invalid'], 'article_preferences' => 'invalid', 'references' => 'invalid'])->assertSessionHasErrors(['title', 'article_preferences', 'references']);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->get(route('admin.articles.create'))->assertOk()->assertSee('The article was not saved or published.');
    }

    public function test_youtube_metadata_is_retrieved_for_supported_urls_and_saved_with_manual_titles(): void
    {
        $this->admin();
        Http::fake(['www.youtube.com/oembed*' => Http::response(['title' => 'Retrieved title'], 200)]);

        $this->post(route('admin.articles.store'), [
            ...$this->articleData(),
            'title' => 'YouTube metadata article',
            'youtube_urls' => ['https://www.youtube.com/watch?v=abcdefghijk', 'https://youtu.be/123456789ab', 'https://youtube.com/shorts/ABCDEFGHIJK'],
            'youtube_titles' => ['', 'A manually entered title', ''],
            'intent' => 'draft',
        ])->assertSessionHasNoErrors();

        $article = EducationalArticle::firstOrFail();
        $this->assertSame(['Retrieved title', 'A manually entered title', 'Retrieved title'], $article->youtube_titles);
        Http::assertSentCount(2);
    }

    public function test_youtube_title_lookup_endpoint_returns_metadata_and_rejects_invalid_hosts(): void
    {
        $this->admin();
        Http::fake(['www.youtube.com/oembed*' => Http::response(['title' => 'Endpoint title'], 200)]);

        $this->postJson(route('admin.articles.youtube-title'), ['url' => 'https://youtube.com/shorts/abcdefghijk'])
            ->assertOk()->assertJson(['title' => 'Endpoint title']);
        $this->postJson(route('admin.articles.youtube-title'), ['url' => 'https://example.org/watch?v=abcdefghijk'])
            ->assertUnprocessable()->assertJsonPath('title', null);
    }

    public function test_youtube_metadata_failure_is_non_blocking_and_empty_optional_fields_are_saved_empty(): void
    {
        $this->admin();
        Http::fake(['www.youtube.com/oembed*' => Http::response([], 404)]);

        $this->post(route('admin.articles.store'), [
            ...$this->articleData(),
            'title' => 'Metadata failure article',
            'youtube_urls' => ['https://youtu.be/abcdefghijk', '', ''],
            'youtube_titles' => ['', '', ''],
            'intent' => 'draft',
        ])->assertSessionHasErrors('youtube_titles.0');

        $this->post(route('admin.articles.store'), [
            ...$this->articleData(),
            'title' => 'Metadata failure article',
            'youtube_urls' => ['https://youtu.be/abcdefghijk', '', ''],
            'youtube_titles' => ['A title entered manually', '', ''],
            'intent' => 'draft',
        ])->assertSessionHasNoErrors();
        $article = EducationalArticle::firstOrFail();
        $this->assertSame(['https://youtu.be/abcdefghijk'], $article->youtube_urls);
        $this->assertSame(['A title entered manually'], $article->youtube_titles);

        $this->put(route('admin.articles.update', $article), [
            'title' => 'Metadata failure article', 'summary' => 'Summary', 'body' => 'Body',
            'preference_categories' => [], 'youtube_urls' => ['', '', ''], 'youtube_titles' => ['', '', ''], 'intent' => 'draft',
        ])->assertSessionHasNoErrors();
        $this->assertSame([], $article->fresh()->youtube_urls);
        $this->assertSame([], $article->fresh()->youtube_titles);
    }

    public function test_youtube_titles_are_prepopulated_on_edit_and_legacy_video_titles_fall_back_safely(): void
    {
        $this->admin();
        $article = EducationalArticle::create([
            'title' => 'Video edit article', 'summary' => 'Summary', 'body' => 'Body',
            'youtube_urls' => ['https://youtu.be/abcdefghijk'], 'youtube_titles' => ['Existing saved title'],
        ]);
        $this->get(route('admin.articles.edit', $article))->assertOk()->assertSee('value="Existing saved title"', false);

        $legacy = EducationalArticle::create([
            'title' => 'Legacy untitled video', 'summary' => 'Summary', 'body' => 'Body',
            'youtube_urls' => ['https://youtu.be/123456789ab'],
        ]);
        $legacy->forceFill(['published_at' => now()])->save();
        $this->actingAs(User::factory()->create());
        $this->get(route('education.show', $legacy))->assertOk()->assertSee('Related video 1')->assertSee('data-video-url="https://www.youtube-nocookie.com/embed/123456789ab"', false);
    }

    public function test_regular_users_and_guests_cannot_manage_articles(): void
    {
        $this->get(route('education.index'))->assertRedirect(route('login'));
        $this->get(route('admin.articles.create'))->assertRedirect(route('login'));
        $article = EducationalArticle::create(['title' => '', 'summary' => '', 'body' => '']);
        $this->actingAs(User::factory()->create(['role' => 'user']));
        $this->get(route('admin.articles.index'))->assertForbidden();
        $this->get(route('admin.articles.create'))->assertForbidden();
        $this->get(route('admin.articles.edit', $article))->assertForbidden();
        $this->post(route('admin.articles.store'), $this->articleData())->assertForbidden();
        $this->put(route('admin.articles.update', $article), $this->articleData())->assertForbidden();
        $this->postJson(route('admin.articles.youtube-title'), ['url' => 'https://youtu.be/abcdefghijk'])->assertForbidden();
        $this->patch(route('admin.articles.publish', $article))->assertForbidden();
        $this->patch(route('admin.articles.unpublish', $article))->assertForbidden();
    }

    public function test_editor_browser_fixtures_can_be_rendered_without_a_shared_database(): void
    {
        $this->admin();
        $create = $this->get(route('admin.articles.create'))->assertOk();
        $this->post(route('admin.articles.store'), [...$this->articleData(), 'intent' => 'publish'])->assertSessionHasNoErrors();
        $article = EducationalArticle::firstOrFail();
        $article->forceFill(['body' => str_repeat("Browser fixture content for scrolling.\n", 80)])->save();
        $edit = $this->get(route('admin.articles.edit', $article))->assertOk();
        $detail = $this->get(route('admin.education.show', $article))->assertOk();
        $invalidData = $this->articleData();
        $invalidData['references'][] = ['url' => '', 'label' => 'Retained reference'];
        $this->from(route('admin.articles.edit', $article))->put(route('admin.articles.update', $article), [...$invalidData, 'intent' => 'publish'])->assertSessionHasErrors('references.1.url');
        $this->withCookie(config('session.cookie'), session()->getId());
        $invalid = $this->get(route('admin.articles.edit', $article))->assertOk()->assertSee('Add a URL for this reference, or clear the label to leave the row blank.');
        if ($directory = getenv('ARTICLE_BROWSER_FIXTURES')) {
            if (! is_dir($directory)) {
                mkdir($directory, 0777, true);
            }
            foreach (['create' => $create, 'edit' => $edit, 'detail' => $detail, 'invalid' => $invalid] as $name => $response) {
                file_put_contents($directory.'/'.$name.'.html', $response->getContent());
            }
        }
    }
}
