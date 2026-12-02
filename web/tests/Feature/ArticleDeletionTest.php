<?php

namespace Tests\Feature;

use App\Mail\EducationalArticleReplyMail;
use App\Mail\RoutineNotificationMail;
use App\Models\ArticleFeedbackReplyDelivery;
use App\Models\ArticleReadingActivity;
use App\Models\EducationalArticle;
use App\Models\NotificationDelivery;
use App\Models\RecommendationRule;
use App\Models\User;
use App\Services\ArticlePublicationService;
use App\Services\EducationalArticleReplyService;
use App\Services\NotificationDeliveryService;
use App\Services\NotificationDeliveryStore;
use App\Services\RoutineNotificationGenerator;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class ArticleDeletionTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    private function article(array $attributes = []): EducationalArticle
    {
        return EducationalArticle::forceCreate([
            'title' => 'Education to remove', 'summary' => 'General education.', 'body' => 'Article content.',
            'article_preferences' => ['movement_interest' => ['walking']],
            'references' => [['url' => 'https://example.org/education']], ...$attributes,
        ]);
    }

    #[TestWith(['draft'])]
    #[TestWith(['scheduled'])]
    #[TestWith(['published'])]
    public function test_admin_can_soft_delete_an_article_in_every_publication_state(string $state): void
    {
        $this->freezeTime();
        $article = $this->article([
            'published_at' => $state === 'published' ? now() : null,
            'scheduled_at' => $state === 'scheduled' ? now()->addHour() : null,
        ]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->delete(route('admin.articles.destroy', $article))
            ->assertRedirect(route('admin.articles.index'))
            ->assertSessionHas('status', 'Article deleted. It is no longer available to readers and any scheduled publication has been cancelled.');

        $this->assertSoftDeleted($article);
        $this->assertNull($article->fresh()->scheduled_at);
        $this->assertSame('Article content.', $article->fresh()->body);
        Mail::assertNothingSent();
    }

    public function test_guests_regular_users_and_inactive_admins_cannot_delete(): void
    {
        $article = $this->article();
        $url = route('admin.articles.destroy', $article);
        $this->delete($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => User::ROLE_USER]))->delete($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => false]))
            ->delete($url)->assertForbidden();

        $this->assertNotSoftDeleted($article);
    }

    public function test_delete_requires_a_csrf_token_when_request_forgery_protection_is_enabled(): void
    {
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $article = $this->article();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->delete(route('admin.articles.destroy', $article))->assertStatus(419);

        $this->assertNotSoftDeleted($article);
    }

    public function test_repeated_delete_is_safe_and_missing_articles_are_not_found(): void
    {
        $this->freezeTime();
        $article = $this->article();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]));
        $this->delete(route('admin.articles.destroy', $article))->assertRedirect();
        $deletedAt = $article->fresh()->deleted_at;
        $this->travel(1)->hour();

        $this->delete(route('admin.articles.destroy', $article))->assertRedirect()
            ->assertSessionHas('status', 'This article has already been deleted.');
        $this->assertTrue($article->fresh()->deleted_at->equalTo($deletedAt));
        $this->delete(route('admin.articles.destroy', 999999))->assertNotFound();
    }

    #[TestWith([10, 1])]
    #[TestWith([11, 2])]
    #[TestWith([0, 1])]
    public function test_deletion_retains_filters_and_uses_the_last_available_page(int $remaining, int $expectedPage): void
    {
        $this->freezeTime();
        $article = $this->article();
        for ($index = 0; $index < $remaining; $index++) {
            $this->article(['title' => 'Education remaining '.$index]);
        }
        $this->article(['title' => 'Unrelated published article', 'published_at' => now()]);
        $filters = ['search' => 'Education', 'category' => 'movement_interest',
            'preference' => 'movement_interest:walking', 'status' => 'draft', 'date_basis' => 'created_at', 'from' => '2026-01-01', 'to' => '2027-01-01'];
        $expected = [...$filters, ...($expectedPage > 1 ? ['page' => $expectedPage] : [])];

        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->delete(route('admin.articles.destroy', ['article' => $article, ...$filters, 'page' => 2]))
            ->assertRedirect(route('admin.articles.index', $expected));

        $listing = $this->get($response->headers->get('Location'))->assertOk()->assertDontSee($article->title);
        $this->assertSame($expectedPage, $listing->viewData('articles')->currentPage());
        $this->assertSame($remaining, $listing->viewData('articles')->total());
    }

    public function test_deletion_preserves_reviews_reading_activity_and_recommendation_references(): void
    {
        $user = User::factory()->create();
        $article = $this->article(['published_at' => now()]);
        $review = $article->reviews()->create(['user_id' => $user->id, 'rating' => 4, 'feedback_text' => 'Keep this feedback.']);
        $activity = ArticleReadingActivity::create(['user_id' => $user->id, 'educational_article_id' => $article->id,
            'week_started_on' => now()->startOfWeek()->toDateString(), 'completed_at' => now()]);
        $rule = RecommendationRule::create(['name' => 'Walking guidance', 'category' => 'physical_activity',
            'conditions' => [], 'recommendation_text' => 'General guidance.', 'priority' => 1,
            'is_active' => true, 'education_article_id' => $article->id]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->delete(route('admin.articles.destroy', $article))->assertRedirect();

        $this->assertDatabaseHas('educational_article_reviews', ['id' => $review->id, 'rating' => 4, 'feedback_text' => 'Keep this feedback.']);
        $this->assertModelExists($activity);
        $this->assertDatabaseHas('recommendation_rules', ['id' => $rule->id, 'education_article_id' => $article->id]);
        $this->assertNull($rule->fresh()->educationArticle);
        $this->get(route('admin.article-feedback.index'))->assertOk()->assertSee('Keep this feedback.');
        $this->get(route('admin.article-feedback.show', $review))->assertOk()->assertSee('Keep this feedback.');
    }

    public function test_deleted_articles_are_excluded_from_listings_related_articles_and_reader_endpoints(): void
    {
        $user = User::factory()->create(['movement_interest' => 'walking']);
        $article = $this->article(['published_at' => now()]);
        $other = $this->article(['title' => 'Available article', 'published_at' => now()]);
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->delete(route('admin.articles.destroy', $article))->assertRedirect();
        $listing = $this->get(route('admin.articles.index', ['search' => 'Education to remove']))->assertOk();
        $this->assertSame([], $listing->viewData('articles')->modelKeys());
        $this->get(route('admin.articles.edit', $article))->assertNotFound();
        $this->get(route('admin.education.show', $article))->assertNotFound();
        $this->patch(route('admin.articles.publish', $article))->assertNotFound();
        $this->getJson(route('admin.articles.calendar.events', ['date' => now()->toDateString(), 'view' => 'month', 'status' => 'all']))
            ->assertOk()->assertJsonMissing(['articleId' => $article->id]);

        $this->actingAs($user);
        $this->get(route('education.index'))->assertOk()->assertDontSee($article->title)->assertSee($other->title);
        $this->get(route('dashboard'))->assertOk()->assertDontSee($article->title);
        $this->get(route('education.show', $other))->assertOk()->assertDontSee($article->title);
        $this->get(route('education.show', $article))->assertNotFound();
        $this->get(route('education.pdf', $article))->assertNotFound();
        $this->postJson(route('education.reviews.store', $article), ['rating' => 5])->assertNotFound();
        $this->postJson(route('education.reading-activity', $article))->assertNotFound();
    }

    public function test_scheduled_publication_and_stale_publication_work_cannot_publish_deleted_articles(): void
    {
        $this->freezeTime();
        $article = $this->article(['scheduled_at' => now()->addHour()]);
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->delete(route('admin.articles.destroy', $article))->assertRedirect();
        $this->travel(2)->hours();

        $this->artisan('articles:publish-scheduled')->expectsOutput('Published 0 scheduled article(s); skipped 0; failed 0.')->assertSuccessful();
        $this->assertFalse(app(ArticlePublicationService::class)->publishScheduled($article->id, now()));
        $this->assertFalse(app(ArticlePublicationService::class)->publishNow($article->id, now()));
        $this->assertNull($article->fresh()->published_at);
        $this->assertNull($article->fresh()->scheduled_at);
    }

    public function test_cached_recommendations_keep_their_history_without_linking_to_a_deleted_article(): void
    {
        $user = User::factory()->create();
        $article = $this->article(['published_at' => now()]);
        RecommendationRule::create(['name' => 'General guidance', 'category' => 'general_wellbeing',
            'conditions' => [], 'recommendation_text' => 'Consider general wellbeing.', 'priority' => 1,
            'is_active' => true, 'education_article_id' => $article->id]);
        $record = $user->healthRecords()->create(['assessment_date' => '2026-11-01 00:00:00', 'bmi' => 25, 'age' => 35]);
        $user->predictionResults()->create(['health_record_id' => $record->id, 'assessment_date' => '2026-11-01 00:00:00',
            'model_name' => 'logistic_regression', 'model_version' => 'recommendation-test-1',
            'predicted_outcome' => 0, 'probability_of_outcome_1' => 0.24]);
        $response = $this->actingAs($user)->get(route('recommendations.index'))->assertOk()->assertSee(route('education.show', $article));
        $recommendation = $response->viewData('recommendation');
        $item = $recommendation->items->first();

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->delete(route('admin.articles.destroy', $article))->assertRedirect();

        $response = $this->actingAs($user)->get(route('recommendations.index'))->assertOk()->assertDontSee(route('education.show', $article));
        $this->assertSame($recommendation->id, $response->viewData('recommendation')->id);
        $this->assertDatabaseHas('recommendation_items', ['id' => $item->id, 'education_article_id' => $article->id]);
        $this->assertNull($item->fresh()->educationArticle);
    }

    public function test_pending_article_notifications_are_cancelled_and_no_new_notifications_are_generated(): void
    {
        $this->freezeTime();
        Mail::fake();
        config(['notifications.routine_delivery_enabled' => true, 'notifications.routine_email_enabled' => true,
            'notifications.education_delivery_not_before' => now()->subDay()->toIso8601String()]);
        $user = User::factory()->create(['movement_interest' => 'walking',
            'education_notifications_enabled' => true, 'education_notifications_enabled_at' => now()->subHour()]);
        $article = $this->article(['published_at' => now()]);
        $review = $article->reviews()->create(['user_id' => $user->id, 'rating' => 5,
            'admin_response' => 'Historical response.', 'admin_replied_at' => now()]);
        $reply = ArticleFeedbackReplyDelivery::create(['review_id' => $review->id, 'user_id' => $user->id,
            'email_state' => 'retryable', 'next_attempt_at' => now()->addMinutes(5)]);
        $delivery = app(RoutineNotificationGenerator::class)->education($user)[0];
        $notificationId = $delivery->in_app_notification_id;

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->delete(route('admin.articles.destroy', $article))->assertRedirect();

        foreach ([$delivery->fresh(), $reply->fresh()] as $cancelled) {
            $this->assertSame('cancelled', $cancelled->email_state);
            $this->assertSame('article_deleted', $cancelled->failure_code);
            $this->assertNull($cancelled->next_attempt_at);
        }
        $this->assertDatabaseHas('in_app_notifications', ['id' => $notificationId, 'action_url' => route('education.index')]);
        $this->assertSame([], app(RoutineNotificationGenerator::class)->education($user));
        $this->assertFalse(app(NotificationDeliveryStore::class)->deliveryIsAvailable($user, $delivery));
        $this->assertSame('cancelled', app(NotificationDeliveryService::class)->sendEmail($user, $delivery->id));
        $this->assertCount(0, app(NotificationDeliveryStore::class)->pendingEmailDeliveries($user->id, 0, 100));
        $this->assertSame(0, app(EducationalArticleReplyService::class)->processPendingEmails());
        $this->assertDatabaseCount('notification_deliveries', 1);
        $this->assertDatabaseCount('article_feedback_reply_deliveries', 1);
        $this->assertSame('Historical response.', $review->fresh()->admin_response);
        Mail::assertNothingSent();
    }

    #[TestWith(['publication'])]
    #[TestWith(['feedback'])]
    public function test_deletion_during_email_preparation_stops_delivery_before_transport(string $type): void
    {
        $this->freezeTime();
        Mail::fake();
        config(['notifications.routine_delivery_enabled' => true, 'notifications.routine_email_enabled' => true,
            'notifications.education_delivery_not_before' => now()->subDay()->toIso8601String()]);
        $user = User::factory()->create(['movement_interest' => 'walking',
            'education_notifications_enabled' => true, 'education_notifications_enabled_at' => now()->subHour()]);
        $article = $this->article(['published_at' => now()]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $delete = function () use ($article, $admin): void {
            $this->actingAs($admin)->delete(route('admin.articles.destroy', $article))->assertRedirect();
        };

        if ($type === 'publication') {
            $delivery = app(RoutineNotificationGenerator::class)->education($user)[0];
            $service = new class(app(NotificationDeliveryStore::class)) extends NotificationDeliveryService
            {
                public \Closure $deleteArticle;

                protected function prepareEmail(NotificationDelivery $delivery): RoutineNotificationMail
                {
                    $mail = parent::prepareEmail($delivery);
                    ($this->deleteArticle)();

                    return $mail;
                }
            };
            $service->deleteArticle = $delete;
            $this->assertSame('cancelled', $service->sendEmail($user, $delivery->id));
        } else {
            $review = $article->reviews()->create(['user_id' => $user->id, 'rating' => 4]);
            $service = new class extends EducationalArticleReplyService
            {
                public \Closure $deleteArticle;

                protected function prepareEmail(int $reviewId): EducationalArticleReplyMail
                {
                    $mail = parent::prepareEmail($reviewId);
                    ($this->deleteArticle)();

                    return $mail;
                }
            };
            $service->deleteArticle = $delete;
            $this->assertTrue($service->send($review, $admin, 'General educational response.'));
            $delivery = ArticleFeedbackReplyDelivery::where('review_id', $review->id)->firstOrFail();
            $this->assertSame('cancelled', $delivery->email_state);
        }

        $this->assertSoftDeleted($article);
        $this->assertSame('cancelled', $delivery->fresh()->email_state);
        Mail::assertNothingSent();
    }

    public function test_replying_after_deletion_cannot_create_a_notification_or_change_feedback(): void
    {
        $article = $this->article();
        $user = User::factory()->create();
        $review = $article->reviews()->create(['user_id' => $user->id, 'rating' => 5]);
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));
        $this->delete(route('admin.articles.destroy', $article))->assertRedirect();

        $this->from(route('admin.article-feedback.show', $review))->post(route('admin.article-feedback.reply', $review), [
            'template' => 'custom', 'reply_text' => 'General educational response.', 'safety_acknowledged' => '1', 'send_confirmed' => '1',
        ])->assertRedirect(route('admin.article-feedback.show', $review))->assertSessionHasErrors('reply');

        $this->assertNull($review->fresh()->admin_response);
        $this->assertSame(0, $user->inAppNotifications()->count());
        $this->assertDatabaseCount('article_feedback_reply_deliveries', 0);
        Mail::assertNothingSent();
    }

    public function test_a_database_failure_rolls_back_deletion_schedule_and_notification_changes(): void
    {
        $article = $this->article(['scheduled_at' => now()->addHour()]);
        $user = User::factory()->create();
        $review = $article->reviews()->create(['user_id' => $user->id, 'rating' => 4]);
        $delivery = ArticleFeedbackReplyDelivery::create(['review_id' => $review->id, 'user_id' => $user->id, 'email_state' => 'pending']);
        DB::statement("CREATE TRIGGER fail_reply_cancellation BEFORE UPDATE ON article_feedback_reply_deliveries BEGIN SELECT RAISE(ABORT, 'Cancellation failed'); END");

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->delete(route('admin.articles.destroy', $article))->assertRedirect(route('admin.articles.index', ['page' => 1]))
            ->assertSessionHasErrors('delete');

        $this->assertNotSoftDeleted($article);
        $this->assertNotNull($article->fresh()->scheduled_at);
        $this->assertSame('pending', $delivery->fresh()->email_state);
    }

    public function test_each_card_has_a_safe_confirmation_and_existing_actions_without_changing_records(): void
    {
        $this->freezeTime();
        $this->article(['title' => '']);
        $this->article(['title' => 'Scheduled education', 'scheduled_at' => now()->addHour()]);
        $this->article(['title' => 'Published " <script>alert(1)</script>', 'published_at' => now()]);
        $before = EducationalArticle::all()->toArray();

        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->get(route('admin.articles.index'))->assertOk()->assertSee('Untitled article')
            ->assertSee('Delete article')->assertSee('cancels any scheduled publication')
            ->assertSee('Cancel')->assertSee('Edit')->assertSee('Publish now')->assertSee('Unpublish')
            ->assertDontSee('<script>alert(1)</script>', false);

        $this->assertSame(3, substr_count($response->getContent(), 'class="danger article-delete-action"'));
        $this->assertSame($before, EducationalArticle::all()->toArray());
        if ($directory = getenv('ARTICLE_DELETION_BROWSER_FIXTURES')) {
            if (! is_dir($directory)) {
                mkdir($directory, 0777, true);
            }
            file_put_contents($directory.'/index.html', $response->getContent());
        }
    }
}
