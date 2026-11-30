<?php

namespace Tests\Feature;

use App\Models\ArticleReadingActivity;
use App\Models\EducationalArticle;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class ArticleReadingActivityTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    private function article(): EducationalArticle
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-25 04:00:00', 'UTC'));

        return EducationalArticle::forceCreate(['title' => 'Read all article sections', 'summary' => 'Summary', 'body' => str_repeat("Article paragraph.\n\n", 60),
            'takeaways' => ['A saved takeaway'], 'practical_example' => 'Saved example.', 'youtube_urls' => ['https://youtu.be/abcdefghijk'],
            'references' => [['url' => 'https://example.org/source', 'label' => 'Source']], 'published_at' => now()]);
    }

    private function event(EducationalArticle $article, string $event, ?string $token = null, ?string $section = null): TestResponse
    {
        return $this->postJson(route('education.reading-activity', $article), array_filter(['event' => $event, 'token' => $token, 'section' => $section], fn ($value) => $value !== null));
    }

    private function start(EducationalArticle $article): string
    {
        $response = $this->event($article, 'start')->assertOk()->assertJsonPath('completed', false);
        $this->withCookie(config('session.cookie'), session()->getId());

        return $response->json('token');
    }

    private function visitAll(EducationalArticle $article, string $token): void
    {
        foreach (array_keys($article->readingSections()) as $section) {
            $this->event($article, 'visit', $token, $section)->assertOk();
        }
        $this->event($article, 'final', $token, array_key_last($article->readingSections()))->assertOk();
    }

    private function pulses(EducationalArticle $article, string $token, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->travel(5)->seconds();
            $this->event($article, 'pulse', $token)->assertOk();
        }
    }

    public function test_qualification_needs_server_elapsed_active_time_every_section_and_the_final_end(): void
    {
        $article = $this->article();
        $user = User::factory()->create();
        $this->actingAs($user);
        $token = $this->start($article);
        $this->event($article, 'final', $token, 'references')->assertOk()->assertJsonPath('completed', false);
        $this->pulses($article, $token, 6);
        $this->assertDatabaseCount('article_reading_activities', 0);

        $this->visitAll($article, $token);

        $this->assertDatabaseCount('article_reading_activities', 1);
        $activity = ArticleReadingActivity::firstOrFail();
        $this->assertSame($user->id, $activity->user_id);
        $this->assertSame(now()->toDateTimeString(), $activity->completed_at->toDateTimeString());
        $this->assertSame('2026-11-23', $activity->week_started_on);
        $this->assertDatabaseCount('educational_article_reviews', 0);
        $state = $this->getJson(route('checklist.show'))->assertOk()->json();
        $this->assertTrue($state['groups'][1]['items'][1]['completed']);
    }

    public function test_visiting_all_tabs_without_thirty_active_seconds_does_not_complete_reading(): void
    {
        $article = $this->article();
        $this->actingAs(User::factory()->create());
        $token = $this->start($article);
        $this->visitAll($article, $token);
        $this->pulses($article, $token, 5);
        $this->assertDatabaseCount('article_reading_activities', 0);
        $this->pulses($article, $token, 1);
        $this->assertDatabaseCount('article_reading_activities', 1);
    }

    public function test_paused_time_and_long_unconfirmed_gaps_are_not_credited(): void
    {
        $article = $this->article();
        $this->actingAs(User::factory()->create());
        $token = $this->start($article);
        $this->visitAll($article, $token);
        $this->travel(600)->seconds();
        $this->event($article, 'pulse', $token)->assertOk()->assertJsonPath('completed', false);
        $this->pulses($article, $token, 2);
        $this->event($article, 'pause', $token)->assertOk();
        $this->travel(600)->seconds();
        $this->event($article, 'pulse', $token)->assertOk()->assertJsonPath('completed', false);
        $this->event($article, 'resume', $token)->assertOk();
        $this->pulses($article, $token, 3);
        $this->assertDatabaseCount('article_reading_activities', 0);
        $this->pulses($article, $token, 1);
        $this->assertDatabaseCount('article_reading_activities', 1);
    }

    public function test_repeated_requests_are_idempotent_and_new_activity_can_qualify_in_a_later_week(): void
    {
        $article = $this->article();
        $user = User::factory()->create();
        $this->actingAs($user);
        $token = $this->start($article);
        $this->visitAll($article, $token);
        $this->pulses($article, $token, 6);
        $completedAt = ArticleReadingActivity::firstOrFail()->completed_at;
        $this->event($article, 'start')->assertOk()->assertJsonPath('completed', true);
        $this->event($article, 'pulse', $token)->assertOk()->assertJsonPath('completed', true);
        $this->assertDatabaseCount('article_reading_activities', 1);
        $this->assertSame($completedAt->toDateTimeString(), ArticleReadingActivity::firstOrFail()->completed_at->toDateTimeString());

        $this->travelTo(CarbonImmutable::parse('2026-11-29 16:00:00', 'UTC'));
        $state = $this->getJson(route('checklist.show'))->assertOk()->json();
        $this->assertFalse($state['groups'][1]['items'][1]['completed']);
        $token = $this->start($article);
        $this->visitAll($article, $token);
        $this->pulses($article, $token, 6);
        $this->assertDatabaseCount('article_reading_activities', 2);
    }

    public function test_activity_requires_article_access_owned_session_and_rejects_forged_completion_data(): void
    {
        $article = $this->article();
        $this->event($article, 'start')->assertUnauthorized();
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->postJson(route('education.reading-activity', $article), ['event' => 'start', 'user_id' => $user->id, 'completed' => true, 'completed_at' => now()])->assertUnprocessable();
        $token = $this->start($article);
        $this->event($article, 'visit', $token, 'invented-section')->assertUnprocessable();
        $this->actingAs(User::factory()->create());
        $this->event($article, 'pulse', $token)->assertStatus(409);
        $article->forceFill(['published_at' => null])->save();
        $this->event($article, 'start')->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->event($article, 'start')->assertRedirect(route('admin.dashboard'));
        $this->assertDatabaseCount('article_reading_activities', 0);
    }

    public function test_web_activity_endpoint_requires_a_csrf_token_outside_the_test_bypass(): void
    {
        $article = $this->article();
        $this->actingAs(User::factory()->create())->withSession(['_token' => 'reading-csrf-token']);
        $this->app['env'] = 'local';
        $this->event($article, 'start')->assertStatus(419);
        $this->withHeader('X-CSRF-TOKEN', 'reading-csrf-token')->event($article, 'start')->assertOk();
    }

    public function test_article_page_exposes_real_sections_only_on_normal_reader_pages(): void
    {
        $article = $this->article();
        $this->actingAs(User::factory()->create());
        $response = $this->get(route('education.show', $article))->assertOk()->assertSee('data-reading-activity-url')->assertSee('data-reading-end');
        $this->assertDatabaseCount('article_reading_activities', 0);
        $this->get(route('education.index'))->assertOk()->assertDontSee('data-reading-activity-url');
        if ($directory = getenv('CHECKLIST_BROWSER_FIXTURES')) {
            if (! is_dir($directory)) {
                mkdir($directory, 0777, true);
            }
            file_put_contents($directory.'/article.html', $response->getContent());
        }
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.education.show', $article))->assertOk()->assertDontSee('data-reading-activity-url');
    }
}
