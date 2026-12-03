<?php

namespace Tests\Feature;

use App\Models\EducationalArticle;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArticlePublicationScheduleTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin);

        return $admin;
    }

    private function articleData(string $title = 'A scheduled education article'): array
    {
        return [
            'intent' => 'schedule',
            'title' => $title,
            'summary' => 'A concise educational summary.',
            'body' => 'General health education content.',
            'preference_categories' => ['movement_interest'],
            'article_preferences' => ['movement_interest' => ['walking']],
            'references' => [['url' => 'https://example.org/article', 'label' => 'Source']],
        ];
    }

    private function schedule(string $title, string $localTime): EducationalArticle
    {
        $this->post(route('admin.articles.store'), [
            ...$this->articleData($title),
            'scheduled_at' => $localTime,
        ])->assertSessionHasNoErrors();

        return EducationalArticle::query()->where('title', $title)->firstOrFail();
    }

    public function test_schedule_is_saved_in_utc_and_kept_out_of_reader_routes_until_published(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 00:00:00', 'UTC'));
        $this->admin();
        $article = $this->schedule('A private scheduled article', '2026-12-02T09:00');

        $this->assertTrue($article->isScheduled());
        $this->assertNull($article->published_at);
        $this->assertSame('2026-12-02 01:00:00', $article->scheduled_at->utc()->format('Y-m-d H:i:s'));
        $this->get(route('admin.articles.index', ['status' => 'scheduled']))
            ->assertOk()->assertSee('Scheduled')->assertSee('2 Dec 2026, 9:00 AM');

        $this->actingAs(User::factory()->create(['role' => User::ROLE_USER]));
        $this->get(route('education.index'))->assertOk()->assertDontSee('A private scheduled article');
        $this->get(route('education.show', $article))->assertNotFound();
        $this->get(route('education.pdf', $article))->assertNotFound();
    }

    public function test_missing_invalid_past_and_incomplete_schedules_are_rejected(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 00:00:00', 'UTC'));
        $this->admin();

        $this->post(route('admin.articles.store'), $this->articleData('Missing schedule'))
            ->assertSessionHasErrors('scheduled_at');
        $this->post(route('admin.articles.store'), [
            ...$this->articleData('Invalid schedule'),
            'scheduled_at' => 'not-a-date',
        ])->assertSessionHasErrors('scheduled_at');
        $this->post(route('admin.articles.store'), [
            ...$this->articleData('Past schedule'),
            'scheduled_at' => '2026-12-01T23:59',
        ])->assertSessionHasErrors('scheduled_at');
        $this->post(route('admin.articles.store'), [
            'intent' => 'schedule',
            'title' => 'Incomplete scheduled content',
            'scheduled_at' => '2026-12-02T09:00',
        ])->assertSessionHasErrors(['summary', 'body', 'preference_categories', 'references']);

        $this->assertDatabaseCount('educational_articles', 0);
    }

    public function test_scheduler_waits_until_due_recovers_overdue_articles_and_is_idempotent(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 00:00:00', 'UTC'));
        $this->admin();
        $article = $this->schedule('Due article', '2026-12-02T09:01');

        $this->artisan('articles:publish-scheduled')->assertSuccessful();
        $this->assertNull($article->fresh()->published_at);

        $dueAt = CarbonImmutable::parse('2026-12-02 01:01:00', 'UTC');
        $this->travelTo($dueAt->addMinutes(4));
        $this->artisan('articles:publish-scheduled')->assertSuccessful();
        $publishedAt = $article->fresh()->published_at;

        $actualPublishTime = $dueAt->addMinutes(4);
        $this->assertSame($actualPublishTime->format('Y-m-d H:i:s'), $publishedAt->utc()->format('Y-m-d H:i:s'));
        $this->assertFalse($article->fresh()->isScheduled());
        $this->assertNotNull($article->fresh()->scheduled_at);

        $this->artisan('articles:publish-scheduled')->assertSuccessful();
        $this->assertSame(
            $publishedAt->utc()->format('Y-m-d H:i:s'),
            $article->fresh()->published_at->utc()->format('Y-m-d H:i:s'),
        );
        $this->actingAs(User::factory()->create(['role' => User::ROLE_USER]));
        $this->get(route('education.show', $article))->assertOk()->assertSee('Due article');

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));
        $events = $this->getJson(route('admin.articles.calendar.events', [
            'date' => '2026-12-02', 'view' => 'month', 'status' => 'all',
        ]))->assertOk()->json('events');
        $this->assertCount(1, array_filter($events, fn (array $event): bool => $event['articleId'] === $article->id));
        $this->assertSame('published', collect($events)->firstWhere('articleId', $article->id)['status']);
    }

    public function test_rescheduling_and_cancellation_are_respected_by_the_scheduler(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 00:00:00', 'UTC'));
        $this->admin();
        $article = $this->schedule('Moveable schedule', '2026-12-02T09:01');

        $this->put(route('admin.articles.update', $article), [
            ...$this->articleData('Moveable schedule'),
            'scheduled_at' => '2026-12-02T09:05',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-02 01:05:00', $article->fresh()->scheduled_at->utc()->format('Y-m-d H:i:s'));

        $this->patch(route('admin.articles.schedule.cancel', $article))
            ->assertRedirect(route('admin.articles.index'));
        $this->assertNull($article->fresh()->scheduled_at);
        $this->assertNull($article->fresh()->published_at);

        $this->travelTo(CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'));
        $this->artisan('articles:publish-scheduled')->assertSuccessful();
        $this->assertNull($article->fresh()->published_at);
    }

    public function test_publishing_now_consumes_a_pending_schedule_and_unpublishing_cannot_reactivate_it(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 00:00:00', 'UTC'));
        $this->admin();
        $article = $this->schedule('Publish immediately', '2026-12-02T09:05');
        $plannedAt = $article->scheduled_at->utc()->format('Y-m-d H:i:s');

        $this->patch(route('admin.articles.publish', $article))
            ->assertRedirect(route('admin.articles.index'));
        $this->assertNotNull($article->fresh()->published_at);
        $this->assertSame($plannedAt, $article->fresh()->scheduled_at->utc()->format('Y-m-d H:i:s'));

        $this->patch(route('admin.articles.unpublish', $article))
            ->assertRedirect(route('admin.articles.index'));
        $this->assertNull($article->fresh()->published_at);
        $this->assertNull($article->fresh()->scheduled_at);

        $this->travelTo(CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'));
        $this->artisan('articles:publish-scheduled')->assertSuccessful();
        $this->assertNull($article->fresh()->published_at);
    }

    public function test_failed_article_does_not_prevent_other_due_articles_from_publishing(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 00:00:00', 'UTC'));
        $this->admin();
        $invalid = $this->schedule('Invalid due article', '2026-12-02T09:01');
        $valid = $this->schedule('Valid due article', '2026-12-02T09:01');
        $invalid->forceFill(['summary' => ''])->save();

        $this->travelTo(CarbonImmutable::parse('2026-12-02 01:02:00', 'UTC'));
        $this->artisan('articles:publish-scheduled')->assertExitCode(1);

        $this->assertNull($invalid->fresh()->published_at);
        $this->assertNotNull($valid->fresh()->published_at);
    }

    public function test_calendar_is_available_to_admin_and_superadmin_and_protected_from_users(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));
        $this->get(route('admin.articles.calendar'))->assertOk()->assertSee('Article list')->assertSee('Calendar');
        $this->getJson(route('admin.articles.calendar.events', [
            'date' => '2026-12-02', 'view' => 'month', 'status' => 'all',
        ]))->assertOk();

        $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]));
        $this->get(route('admin.articles.calendar'))->assertOk();
        $this->getJson(route('admin.articles.calendar.events', [
            'date' => '2026-12-02', 'view' => 'week', 'status' => 'scheduled',
        ]))->assertOk();

        $this->actingAs(User::factory()->create(['role' => User::ROLE_USER]));
        $this->get(route('admin.articles.calendar'))->assertForbidden();
        $this->getJson(route('admin.articles.calendar.events', [
            'date' => '2026-12-02', 'view' => 'month', 'status' => 'all',
        ]))->assertForbidden();
    }

    public function test_calendar_filters_by_malaysia_date_and_shows_one_published_event_after_schedule(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 00:00:00', 'UTC'));
        $this->admin();
        $published = EducationalArticle::forceCreate([
            'title' => 'Before Malaysia midnight',
            'summary' => 'Published content.',
            'body' => 'General content.',
            'published_at' => '2026-11-30 15:59:59',
        ]);
        $scheduled = EducationalArticle::forceCreate([
            'title' => 'After Malaysia midnight',
            'summary' => 'Scheduled content.',
            'body' => 'General content.',
            'scheduled_at' => '2026-11-30 16:00:00',
        ]);

        $november = $this->getJson(route('admin.articles.calendar.events', [
            'date' => '2026-11-15', 'view' => 'month', 'status' => 'all',
        ]))->assertOk()->json('events');
        $december = $this->getJson(route('admin.articles.calendar.events', [
            'date' => '2026-12-15', 'view' => 'month', 'status' => 'all',
        ]))->assertOk()->json('events');
        $publishedOnly = $this->getJson(route('admin.articles.calendar.events', [
            'date' => '2026-12-15', 'view' => 'month', 'status' => 'published',
        ]))->assertOk()->json('events');
        $scheduledOnly = $this->getJson(route('admin.articles.calendar.events', [
            'date' => '2026-12-15', 'view' => 'month', 'status' => 'scheduled',
        ]))->assertOk()->json('events');

        $this->assertSame('2026-11-30', collect($november)->firstWhere('articleId', $published->id)['date']);
        $this->assertSame('2026-12-01', collect($december)->firstWhere('articleId', $scheduled->id)['date']);
        $this->assertNotContains($published->id, array_column($december, 'articleId'));
        $this->assertNotContains($scheduled->id, array_column($november, 'articleId'));
        $this->assertNotContains($scheduled->id, array_column($publishedOnly, 'articleId'));
        $this->assertNotContains($published->id, array_column($scheduledOnly, 'articleId'));
        $this->assertSame(route('admin.articles.index', ['focus_article' => $published->id]).'#article-'.$published->id,
            collect($november)->firstWhere('articleId', $published->id)['manageUrl']);
        $this->assertSame(route('admin.articles.index', ['focus_article' => $scheduled->id]).'#article-'.$scheduled->id,
            collect($december)->firstWhere('articleId', $scheduled->id)['manageUrl']);
    }

    public function test_calendar_article_link_focuses_management_card_even_when_hidden_by_filters_or_pagination(): void
    {
        $this->admin();
        $articles = collect(range(1, 12))->map(fn (int $index) => EducationalArticle::forceCreate([
            'title' => sprintf('Calendar focus article %02d', $index),
            'summary' => 'A concise educational summary.',
            'body' => 'General health education content.',
            'published_at' => now()->subDays($index),
        ]));
        $target = $articles->first();

        $this->get(route('admin.articles.index', [
            'focus_article' => $target->getKey(),
            'search' => 'no matching article',
            'status' => 'scheduled',
            'page' => 9,
        ]))
            ->assertOk()
            ->assertSee('id="article-'.$target->getKey().'"', false)
            ->assertSee('data-calendar-target', false)
            ->assertSee('Calendar focus article 01')
            ->assertDontSee('Calendar focus article 02');

        $deleted = $articles->last();
        $deleted->delete();
        $this->get(route('admin.articles.index', ['focus_article' => $deleted->getKey()]))->assertNotFound();
    }

    public function test_calendar_returns_all_publication_counts_for_a_day_without_double_counting(): void
    {
        $this->admin();
        foreach ([
            ['title' => 'Published one', 'published_at' => '2026-12-03 02:00:00'],
            ['title' => 'Published two', 'published_at' => '2026-12-03 04:00:00'],
            ['title' => 'Scheduled one', 'scheduled_at' => '2026-12-03 06:00:00'],
        ] as $timestamps) {
            EducationalArticle::forceCreate([
                'title' => $timestamps['title'],
                'summary' => 'A concise educational summary.',
                'body' => 'General health education content.',
                ...array_diff_key($timestamps, ['title' => true]),
            ]);
        }

        $events = $this->getJson(route('admin.articles.calendar.events', [
            'date' => '2026-12-03', 'view' => 'month', 'status' => 'all',
        ]))->assertOk()->json('events');
        $this->assertCount(3, $events);
        $this->assertSame(2, collect($events)->where('status', 'published')->count());
        $this->assertSame(1, collect($events)->where('status', 'scheduled')->count());
        $this->assertCount(2, $this->getJson(route('admin.articles.calendar.events', [
            'date' => '2026-12-03', 'view' => 'month', 'status' => 'published',
        ]))->assertOk()->json('events'));
        $this->assertCount(1, $this->getJson(route('admin.articles.calendar.events', [
            'date' => '2026-12-03', 'view' => 'month', 'status' => 'scheduled',
        ]))->assertOk()->json('events'));
    }

    public function test_publishing_now_and_ordinary_published_edits_preserve_actual_publication_time(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 00:00:00', 'UTC'));
        $this->admin();
        $this->post(route('admin.articles.store'), [
            ...$this->articleData('Immediate article'),
            'intent' => 'publish',
        ])->assertSessionHasNoErrors();
        $article = EducationalArticle::query()->where('title', 'Immediate article')->firstOrFail();
        $originalPublishedAt = $article->published_at->utc()->format('Y-m-d H:i:s');

        $this->travelTo(CarbonImmutable::parse('2026-12-03 00:00:00', 'UTC'));
        $this->put(route('admin.articles.update', $article), [
            ...$this->articleData('Immediate article'),
            'intent' => 'publish',
        ])->assertSessionHasNoErrors();

        $this->assertSame($originalPublishedAt, $article->fresh()->published_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_published_articles_cannot_be_converted_into_future_schedules(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 00:00:00', 'UTC'));
        $this->admin();
        $this->post(route('admin.articles.store'), [
            ...$this->articleData('Already published'),
            'intent' => 'publish',
        ])->assertSessionHasNoErrors();
        $article = EducationalArticle::query()->where('title', 'Already published')->firstOrFail();
        $publishedAt = $article->published_at->utc()->format('Y-m-d H:i:s');

        $this->put(route('admin.articles.update', $article), [
            ...$this->articleData('Already published'),
            'intent' => 'schedule',
            'scheduled_at' => '2026-12-03T09:00',
        ])->assertSessionHasErrors('intent');

        $this->assertSame($publishedAt, $article->fresh()->published_at->utc()->format('Y-m-d H:i:s'));
        $this->assertNull($article->fresh()->scheduled_at);
    }
}
