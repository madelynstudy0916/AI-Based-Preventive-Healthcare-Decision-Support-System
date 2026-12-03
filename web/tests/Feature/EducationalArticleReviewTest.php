<?php

namespace Tests\Feature;

use App\Mail\EducationalArticleReplyMail;
use App\Models\ArticleFeedbackReplyDelivery;
use App\Models\EducationalArticle;
use App\Models\EducationalArticleReview;
use App\Models\User;
use App\Services\EducationalArticleReplyService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Testing\Fakes\MailFake;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EducationalArticleReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_submit_a_five_star_rating_with_feedback(): void
    {
        $user = User::factory()->create();
        $article = $this->article();

        $this->actingAs($user)->post(route('education.reviews.store', $article), [
            'rating' => 5,
            'feedback_text' => 'Clear and useful.',
        ])->assertRedirect(route('education.show', $article));

        $this->assertDatabaseHas('educational_article_reviews', [
            'educational_article_id' => $article->id,
            'user_id' => $user->id,
            'rating' => 5,
            'feedback_text' => 'Clear and useful.',
        ]);
    }

    public function test_json_submission_returns_a_success_result_after_the_review_is_saved(): void
    {
        $user = User::factory()->create();
        $article = $this->article();

        $this->actingAs($user)->postJson(route('education.reviews.store', $article), [
            'rating' => 5,
            'feedback_text' => 'Clear and useful.',
        ])->assertCreated()
            ->assertJsonPath('message', 'Thank you for reviewing this article. Your review has been submitted successfully.')
            ->assertJsonPath('review.rating', 5)
            ->assertJsonPath('review.feedback_text', 'Clear and useful.');

        $this->assertDatabaseHas('educational_article_reviews', [
            'educational_article_id' => $article->id,
            'user_id' => $user->id,
            'rating' => 5,
            'feedback_text' => 'Clear and useful.',
        ]);
    }

    public function test_json_duplicate_submission_returns_conflict_without_overwriting_saved_review(): void
    {
        $user = User::factory()->create();
        $article = $this->article();
        $article->reviews()->create(['user_id' => $user->id, 'rating' => 4, 'feedback_text' => 'Original note']);

        $this->actingAs($user)->postJson(route('education.reviews.store', $article), [
            'rating' => 1,
            'feedback_text' => 'Replacement note',
        ])->assertStatus(409)
            ->assertJsonPath('already_submitted', true);

        $this->assertDatabaseCount('educational_article_reviews', 1);
        $this->assertDatabaseHas('educational_article_reviews', [
            'educational_article_id' => $article->id,
            'user_id' => $user->id,
            'rating' => 4,
            'feedback_text' => 'Original note',
        ]);
    }

    public function test_json_validation_failure_returns_field_errors_without_saving(): void
    {
        $user = User::factory()->create();
        $article = $this->article();

        $this->actingAs($user)->postJson(route('education.reviews.store', $article), ['rating' => 6])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rating');

        $this->assertDatabaseCount('educational_article_reviews', 0);
    }

    public function test_user_can_submit_rating_without_written_feedback(): void
    {
        $user = User::factory()->create();
        $article = $this->article();

        $this->actingAs($user)->post(route('education.reviews.store', $article), ['rating' => 4])->assertRedirect();

        $this->assertDatabaseHas('educational_article_reviews', ['user_id' => $user->id, 'rating' => 4, 'feedback_text' => null]);
    }

    public function test_duplicate_submission_does_not_overwrite_the_original_review_or_reviewed_at(): void
    {
        $user = User::factory()->create();
        $article = $this->article();
        $reviewedAt = now()->subDay()->startOfSecond();
        $review = $article->reviews()->create(['user_id' => $user->id, 'rating' => 2, 'feedback_text' => 'Original text', 'reviewed_at' => $reviewedAt]);

        $this->actingAs($user)->post(route('education.reviews.store', $article), ['rating' => 5, 'feedback_text' => 'Replacement text'])
            ->assertRedirect(route('education.show', $article))
            ->assertSessionHasErrorsIn('review', 'review');

        $this->assertSame(1, EducationalArticleReview::where('educational_article_id', $article->id)->where('user_id', $user->id)->count());
        $this->assertSame($review->id, $review->fresh()->id);
        $this->assertSame(2, $review->fresh()->rating);
        $this->assertSame('Original text', $review->fresh()->feedback_text);
        $this->assertSame($reviewedAt->toDateTimeString(), $review->fresh()->reviewed_at->toDateTimeString());
    }

    public function test_user_cannot_update_a_review_through_a_direct_http_method(): void
    {
        $user = User::factory()->create();
        $article = $this->article();
        $review = $article->reviews()->create(['user_id' => $user->id, 'rating' => 3, 'feedback_text' => 'Keep this']);

        $this->actingAs($user)->put(route('education.reviews.store', $article), ['rating' => 1, 'feedback_text' => 'Changed'])
            ->assertStatus(405);

        $this->assertSame(3, $review->fresh()->rating);
        $this->assertSame('Keep this', $review->fresh()->feedback_text);
    }

    public function test_unique_database_constraint_prevents_duplicate_reviews(): void
    {
        $user = User::factory()->create();
        $article = $this->article();
        $article->reviews()->create(['user_id' => $user->id, 'rating' => 3]);

        $this->expectException(QueryException::class);
        $article->reviews()->create(['user_id' => $user->id, 'rating' => 4]);
    }

    public function test_rating_must_be_an_integer_from_one_to_five(): void
    {
        $user = User::factory()->create();
        $article = $this->article();

        foreach ([0, 6, '3.5', 'abc'] as $rating) {
            $this->actingAs($user)->post(route('education.reviews.store', $article), ['rating' => $rating])
                ->assertSessionHasErrors('rating');
        }
        $this->assertDatabaseCount('educational_article_reviews', 0);
    }

    public function test_database_check_constraint_rejects_out_of_range_rating(): void
    {
        $user = User::factory()->create();
        $article = $this->article();

        $this->expectException(QueryException::class);
        DB::table('educational_article_reviews')->insert([
            'educational_article_id' => $article->id, 'user_id' => $user->id,
            'rating' => 8, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_guest_cannot_submit_feedback(): void
    {
        $this->post(route('education.reviews.store', $this->article()), ['rating' => 5])->assertRedirect(route('login'));
    }

    public function test_user_cannot_change_another_users_review_by_spoofing_user_id(): void
    {
        $author = User::factory()->create();
        $other = User::factory()->create();
        $article = $this->article();
        $review = $article->reviews()->create(['user_id' => $author->id, 'rating' => 2, 'feedback_text' => 'Private']);

        $this->actingAs($other)->post(route('education.reviews.store', $article), [
            'user_id' => $author->id, 'rating' => 5, 'feedback_text' => 'Attempted change',
        ])->assertRedirect();

        $this->assertSame(2, $review->fresh()->rating);
        $this->assertSame('Private', $review->fresh()->feedback_text);
        $this->assertDatabaseHas('educational_article_reviews', ['educational_article_id' => $article->id, 'user_id' => $other->id, 'rating' => 5]);
    }

    public function test_unpublished_article_cannot_receive_a_review(): void
    {
        $user = User::factory()->create();
        $article = $this->article(false);

        $this->actingAs($user)->post(route('education.reviews.store', $article), ['rating' => 5])->assertNotFound();
        $this->assertDatabaseCount('educational_article_reviews', 0);
    }

    public function test_article_rating_average_count_and_unrated_empty_state_are_displayed(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $article = $this->article();
        $unrated = $this->article();
        $article->reviews()->create(['user_id' => $firstUser->id, 'rating' => 4, 'feedback_text' => 'Private feedback']);
        $article->reviews()->create(['user_id' => $secondUser->id, 'rating' => 5]);

        $this->actingAs(User::factory()->create())->get(route('education.index'))
            ->assertOk()->assertSee('4.5 / 5.0')->assertSee('2 ratings')->assertSee('No ratings yet');
        $this->get(route('education.show', $article))->assertOk()->assertSee('4.5 / 5.0')->assertSee('2 ratings')
            ->assertDontSee('Private feedback');
        $this->get(route('education.show', $unrated))->assertOk()->assertSee('No ratings yet');
        $this->assertSame(2, $article->reviews()->count());
        $this->assertSame(4.5, (float) $article->reviews()->avg('rating'));
    }

    public function test_article_author_sees_a_read_only_summary_after_submission_and_refresh(): void
    {
        $user = User::factory()->create();
        $article = $this->article();
        $article->reviews()->create(['user_id' => $user->id, 'rating' => 4, 'feedback_text' => 'My helpful note']);

        $this->actingAs($user)->get(route('education.show', $article))->assertOk()
            ->assertSee('Your Article Review')->assertSee('4 out of 5 — Helpful')->assertSee('My helpful note')
            ->assertSee('Submitted on')->assertSee('Your review cannot be edited or submitted again.')
            ->assertDontSee('action="'.route('education.reviews.store', $article).'"', false)
            ->assertDontSee('Update Feedback')->assertDontSee('Confirm Submission');
        $this->get(route('education.show', $article))->assertOk()->assertSee('Your Article Review')
            ->assertDontSee('action="'.route('education.reviews.store', $article).'"', false);
    }

    public function test_user_who_submitted_without_text_cannot_add_feedback_later(): void
    {
        $user = User::factory()->create();
        $article = $this->article();
        $review = $article->reviews()->create(['user_id' => $user->id, 'rating' => 4]);

        $this->actingAs($user)->post(route('education.reviews.store', $article), ['rating' => 4, 'feedback_text' => 'Later note'])
            ->assertRedirect()->assertSessionHasErrorsIn('review', 'review');

        $this->assertNull($review->fresh()->feedback_text);
        $this->assertSame(4, $review->fresh()->rating);
        $this->get(route('education.show', $article))->assertOk()
            ->assertDontSee('action="'.route('education.reviews.store', $article).'"', false)
            ->assertSee('No written feedback was submitted.');
    }

    public function test_first_time_review_form_requires_confirmation_and_exposes_accessible_rating_labels(): void
    {
        $user = User::factory()->create();
        $article = $this->article();

        $this->actingAs($user)->get(route('education.show', $article))->assertOk()
            ->assertSee('role="radiogroup"', false)
            ->assertSee('4 out of 5 — Helpful', false)
            ->assertSee('data-rating-selection', false)
            ->assertSee('Please review your submission carefully.')
            ->assertSee('Cancel')->assertSee('Confirm Submission')
            ->assertSee('class="cp-review-cancel secondary"', false)
            ->assertSee('data-review-confirmation', false)
            ->assertSee('Please do not include personal medical information in your feedback.');
    }

    public function test_star_and_education_styles_include_keyboard_focus_and_mobile_layout_rules(): void
    {
        $feedbackCss = file_get_contents(resource_path('css/article-feedback.css'));
        $educationCss = file_get_contents(resource_path('css/education.css'));

        $this->assertStringContainsString('input:focus-visible', $feedbackCss);
        $this->assertStringContainsString('aria-hidden="true">★</span>', file_get_contents(resource_path('views/education/show.blade.php')));
        $this->assertStringContainsString('data-hover-rating', $feedbackCss);
        $this->assertStringContainsString('cp-education-read-action:focus-visible', file_get_contents(resource_path('css/education.css')));
        $this->assertStringContainsString('video-thumbnail:is(:hover, :focus-visible)', file_get_contents(resource_path('css/article-detail.css')));
        $this->assertStringContainsString('@media (max-width: 680px)', $educationCss);
        $this->assertStringContainsString('@media (max-width: 380px)', $educationCss);
        $this->assertStringContainsString('grid-template-columns: 1fr', $educationCss);
    }

    public function test_administrator_is_redirected_from_regular_review_submission(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $article = $this->article();

        $this->actingAs($admin)->post(route('education.reviews.store', $article), ['rating' => 5])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertDatabaseCount('educational_article_reviews', 0);
    }

    public function test_other_users_cannot_see_private_written_feedback_on_article_pages(): void
    {
        $author = User::factory()->create();
        $reader = User::factory()->create();
        $article = $this->article();
        $article->reviews()->create(['user_id' => $author->id, 'rating' => 5, 'feedback_text' => 'Only my private note']);

        $this->actingAs($reader)->get(route('education.show', $article))->assertOk()
            ->assertSee('5.0 / 5.0')->assertSee('1 rating')->assertDontSee('Only my private note');
    }

    public function test_admin_can_view_feedback_and_regular_users_cannot_access_management(): void
    {
        $user = User::factory()->create();
        $article = $this->article();
        $article->reviews()->create(['user_id' => $user->id, 'rating' => 4, 'feedback_text' => 'Admin-only written note']);

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.article-feedback.index'))
            ->assertOk()->assertSee('Total Ratings')->assertSee('Overall Average Rating')->assertSee('Written Feedback')
            ->assertSee('Pending Review')->assertSee($article->title)->assertSee($user->name)->assertSee('Admin-only written note');
        $this->actingAs(User::factory()->create())->get(route('admin.article-feedback.index'))->assertForbidden();
    }

    public function test_admin_can_filter_and_mark_feedback_as_reviewed(): void
    {
        $user = User::factory()->create();
        $article = $this->article();
        $review = $article->reviews()->create(['user_id' => $user->id, 'rating' => 3]);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.article-feedback.index', ['article' => $article->id, 'status' => 'pending']))
            ->assertOk()->assertSee('Selected article')->assertSee($article->title);
        $this->patch(route('admin.article-feedback.reviewed', $review))->assertRedirect();
        $this->assertNotNull($review->fresh()->reviewed_at);
        $this->get(route('admin.article-feedback.index', ['status' => 'pending']))->assertOk()->assertDontSee('Mark reviewed');
    }

    public function test_admin_feedback_actions_reflect_reply_state_and_keep_replied_detail_read_only(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $article = $this->article();
        $notReplied = $article->reviews()->create(['user_id' => User::factory()->create()->id, 'rating' => 3]);
        $replied = $article->reviews()->create([
            'user_id' => User::factory()->create()->id,
            'rating' => 5,
            'admin_response' => 'A private official response.',
            'admin_replied_at' => now(),
            'reviewed_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('admin.article-feedback.index'))->assertOk()
            ->assertSee('View &amp; Reply', false)
            ->assertSee('View Response')
            ->assertSee('Pending Review')->assertSee('Reviewed')
            ->assertSee('Not Replied')->assertSee('Replied')
            ->assertSee(route('admin.article-feedback.show', $notReplied), false)
            ->assertSee(route('admin.article-feedback.show', $replied), false);

        $this->get(route('admin.article-feedback.show', $replied))->assertOk()
            ->assertSee('Article and Review Information')
            ->assertSee('Original User Feedback')
            ->assertSee('Private Admin Response')
            ->assertSee('A private official response.')
            ->assertSee('cannot be edited')
            ->assertDontSee('data-admin-reply-form', false);

        $this->get(route('admin.article-feedback.show', $notReplied))->assertOk()
            ->assertSee('data-admin-reply-form', false)
            ->assertSee('data-reply-confirmation', false)
            ->assertSee('class="cp-review-cancel secondary"', false)
            ->assertSee('safety_acknowledged');
    }

    public function test_admin_can_send_a_predefined_private_reply_and_notify_only_the_review_author(): void
    {
        Mail::fake();
        $author = User::factory()->create();
        $otherUser = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $article = $this->article();
        $review = $article->reviews()->create([
            'user_id' => $author->id,
            'rating' => 4,
            'feedback_text' => 'The article was clear.',
        ]);
        $reply = EducationalArticleReplyService::TEMPLATES['appreciation']['content'];

        $this->actingAs($admin)->get(route('admin.article-feedback.index'))
            ->assertOk()->assertSee('View & Reply')->assertSee('Not Replied');
        $this->actingAs($admin)->get(route('admin.article-feedback.show', $review))
            ->assertOk()->assertSee($article->title)->assertSee($author->name)
            ->assertSee('The article was clear.')->assertSee('Pending Review')->assertSee('Appreciation')
            ->assertSee('Custom Reply')->assertSee('data-reply-confirmation', false);

        $this->post(route('admin.article-feedback.reply', $review), [
            'template' => 'appreciation',
            'reply_text' => $reply,
            'safety_acknowledged' => '1',
            'send_confirmed' => '1',
            'user_id' => $otherUser->id,
        ])->assertRedirect(route('admin.article-feedback.show', $review))
            ->assertSessionHas('status', 'The private response was sent to the review author.');

        $savedReview = $review->fresh();
        $this->assertSame(4, $savedReview->rating);
        $this->assertSame('The article was clear.', $savedReview->feedback_text);
        $this->assertSame($author->id, $savedReview->user_id);
        $this->assertSame($reply, $savedReview->admin_response);
        $this->assertSame($admin->id, $savedReview->admin_replied_by);
        $this->assertNotNull($savedReview->admin_replied_at);
        $this->assertNotNull($savedReview->reviewed_at);
        $this->assertDatabaseCount('in_app_notifications', 1);
        $this->assertDatabaseHas('in_app_notifications', [
            'user_id' => $author->id,
            'type' => 'article_feedback_replied',
            'deduplication_key' => "article-feedback-reply:{$review->id}",
            'title' => 'CarePulse replied to your article feedback',
            'message' => 'An administrator has replied to your feedback on “'.$article->title.'”.',
            'action_url' => route('education.private-feedback.show', $review->id),
        ]);
        $this->assertSame(0, $otherUser->inAppNotifications()->count());
        $delivery = ArticleFeedbackReplyDelivery::query()->where('review_id', $review->id)->firstOrFail();
        $this->assertSame(1, $delivery->email_attempts);
        $this->assertSame('sent', $delivery->email_state);
        Mail::assertSent(EducationalArticleReplyMail::class, fn ($mail) => $mail->hasTo($author->email)
            && $mail->replyUrl === route('education.private-feedback.show', $review->id));
        Mail::assertSentTimes(EducationalArticleReplyMail::class, 1);
        $emailBody = Mail::sent(EducationalArticleReplyMail::class)->firstOrFail()->render();
        $sentReplyMail = Mail::sent(EducationalArticleReplyMail::class)->firstOrFail();
        $this->assertSame('CarePulse replied to your article feedback', $sentReplyMail->envelope()->subject);
        $this->assertStringContainsString('An administrator has replied', $emailBody);
        $this->assertStringContainsString('View reply', $emailBody);
        $this->assertStringContainsString($article->title, $emailBody);
        $this->assertStringNotContainsString('The article was clear.', $emailBody);
        $this->assertStringNotContainsString($reply, $emailBody);

        $this->actingAs($author)->get(route('education.private-feedback.show', $review->id))
            ->assertRedirect(route('education.show', $article).'#my-review-admin-response');
        $this->actingAs($author)->get(route('education.show', $article))
            ->assertOk()->assertSee('Response from CarePulse Education Team')
            ->assertSee($reply)->assertSee('MYT')->assertSee('id="my-review-admin-response"', false);
        $this->actingAs($otherUser)->get(route('education.show', $article))
            ->assertOk()->assertDontSee($reply)->assertDontSee('Response from CarePulse Education Team');
        $this->actingAs($admin)->get(route('admin.article-feedback.show', $review))
            ->assertOk()->assertSee('Existing Admin Response')->assertSee($reply)
            ->assertDontSee('name="reply_text"', false);
    }

    public function test_admin_can_send_custom_reply_and_duplicate_or_stale_submissions_are_rejected(): void
    {
        Mail::fake();
        $author = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $article = $this->article();
        $review = $article->reviews()->create(['user_id' => $author->id, 'rating' => 5, 'feedback_text' => 'Original']);
        $staleCopy = EducationalArticleReview::findOrFail($review->id);

        $this->actingAs($admin)->from(route('admin.article-feedback.show', $review))
            ->post(route('admin.article-feedback.reply', $review), [
                'template' => 'custom',
                'reply_text' => 'Thank you. We will review this educational content.',
                'safety_acknowledged' => '1',
                'send_confirmed' => '1',
            ])->assertRedirect(route('admin.article-feedback.show', $review));

        $this->assertSame('Thank you. We will review this educational content.', $review->fresh()->admin_response);
        $this->assertFalse(app(EducationalArticleReplyService::class)->send(
            $staleCopy,
            $admin,
            'A second response must not be saved.',
        ));
        $this->from(route('admin.article-feedback.show', $review))
            ->post(route('admin.article-feedback.reply', $review), [
                'template' => 'custom',
                'reply_text' => 'A duplicate response.',
                'safety_acknowledged' => '1',
                'send_confirmed' => '1',
            ])->assertRedirect(route('admin.article-feedback.show', $review))
            ->assertSessionHasErrors('reply');

        $this->assertSame('Thank you. We will review this educational content.', $review->fresh()->admin_response);
        $this->assertSame(1, $author->inAppNotifications()->count());
        Mail::assertSentTimes(EducationalArticleReplyMail::class, 1);
        $this->assertDatabaseCount('article_feedback_reply_deliveries', 1);
    }

    #[DataProvider('ineligibleReplyRecipients')]
    public function test_reply_email_is_cancelled_for_inactive_unverified_or_admin_recipients(string $eligibility): void
    {
        Mail::fake();
        $recipient = match ($eligibility) {
            'inactive' => User::factory()->create(['is_active' => false]),
            'unverified' => User::factory()->unverified()->create(),
            'admin' => User::factory()->create(['role' => 'admin']),
        };
        $review = $this->article()->reviews()->create(['user_id' => $recipient->id, 'rating' => 4]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.article-feedback.reply', $review), [
            'template' => 'appreciation',
            'reply_text' => EducationalArticleReplyService::TEMPLATES['appreciation']['content'],
            'safety_acknowledged' => '1',
            'send_confirmed' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('article_feedback_reply_deliveries', [
            'review_id' => $review->id,
            'user_id' => $recipient->id,
            'email_state' => 'cancelled',
            'failure_code' => 'recipient_ineligible',
            'email_attempts' => 0,
        ]);
        $this->assertSame(1, $recipient->inAppNotifications()->count());
        Mail::assertNothingSent();
    }

    public static function ineligibleReplyRecipients(): array
    {
        return [['inactive'], ['unverified'], ['admin']];
    }

    public function test_reply_transport_failure_is_uncertain_and_never_automatically_retried(): void
    {
        $author = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $review = $this->article()->reviews()->create(['user_id' => $author->id, 'rating' => 5]);
        $transport = new class(new MailManager($this->app)) extends MailFake
        {
            public int $attempts = 0;

            public function send($view, array $data = [], $callback = null): void
            {
                $this->attempts++;
                throw new \RuntimeException('private transport diagnostic');
            }
        };
        Mail::swap($transport);

        $this->actingAs($admin)->post(route('admin.article-feedback.reply', $review), [
            'template' => 'appreciation',
            'reply_text' => EducationalArticleReplyService::TEMPLATES['appreciation']['content'],
            'safety_acknowledged' => '1',
            'send_confirmed' => '1',
        ])->assertRedirect();

        $delivery = ArticleFeedbackReplyDelivery::query()->where('review_id', $review->id)->firstOrFail();
        $this->assertSame('uncertain', $delivery->email_state);
        $this->assertSame('transport_uncertain', $delivery->failure_code);
        $this->travel(2)->days();
        $this->assertSame(0, app(EducationalArticleReplyService::class)->processPendingEmails());
        $this->assertSame(1, $transport->attempts);
        $this->assertSame(1, $delivery->fresh()->email_attempts);
    }

    public function test_reply_preparation_failures_retry_within_the_event_lifetime(): void
    {
        Mail::fake();
        $replies = new PreparingTestArticleReplyService;
        app()->instance(EducationalArticleReplyService::class, $replies);
        $author = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $review = $this->article()->reviews()->create(['user_id' => $author->id, 'rating' => 4]);

        $this->actingAs($admin)->post(route('admin.article-feedback.reply', $review), [
            'template' => 'appreciation',
            'reply_text' => EducationalArticleReplyService::TEMPLATES['appreciation']['content'],
            'safety_acknowledged' => '1',
            'send_confirmed' => '1',
        ])->assertRedirect();

        $delivery = ArticleFeedbackReplyDelivery::query()->where('review_id', $review->id)->firstOrFail();
        $this->assertSame('retryable', $delivery->email_state);
        $this->assertSame(1, $delivery->email_attempts);
        $this->assertSame('preparation_failed', $delivery->failure_code);
        $this->assertSame(0, $replies->processPendingEmails());

        $this->travel(5)->minutes();
        $replies->failPreparation = false;
        $this->assertSame(1, $replies->processPendingEmails());
        $this->assertSame('sent', $delivery->fresh()->email_state);
        $this->assertSame(2, $delivery->fresh()->email_attempts);
        Mail::assertSentTimes(EducationalArticleReplyMail::class, 1);
    }

    public function test_deleted_feedback_source_cancels_a_pending_reply_email_without_losing_its_ledger(): void
    {
        Mail::fake();
        $replies = new PreparingTestArticleReplyService;
        app()->instance(EducationalArticleReplyService::class, $replies);
        $author = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $article = $this->article();
        $review = $article->reviews()->create(['user_id' => $author->id, 'rating' => 4]);

        $this->actingAs($admin)->post(route('admin.article-feedback.reply', $review), [
            'template' => 'appreciation',
            'reply_text' => EducationalArticleReplyService::TEMPLATES['appreciation']['content'],
            'safety_acknowledged' => '1',
            'send_confirmed' => '1',
        ])->assertRedirect();

        $delivery = ArticleFeedbackReplyDelivery::query()->where('review_id', $review->id)->firstOrFail();
        $article->delete();
        $this->travel(5)->minutes();
        $this->assertSame(1, $replies->processPendingEmails());
        $this->assertSame('cancelled', $delivery->fresh()->email_state);
        $this->assertSame('source_unavailable', $delivery->fresh()->failure_code);
        Mail::assertNothingSent();
    }

    public function test_empty_oversized_or_unconfirmed_replies_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $author = User::factory()->create();
        $review = $this->article()->reviews()->create(['user_id' => $author->id, 'rating' => 3]);
        $url = route('admin.article-feedback.reply', $review);

        foreach ([
            [['template' => 'custom', 'reply_text' => '', 'safety_acknowledged' => '1', 'send_confirmed' => '1'], 'reply_text'],
            [['template' => 'custom', 'reply_text' => str_repeat('x', EducationalArticleReplyService::MAX_REPLY_LENGTH + 1), 'safety_acknowledged' => '1', 'send_confirmed' => '1'], 'reply_text'],
            [['template' => 'custom', 'reply_text' => 'A valid custom reply.', 'safety_acknowledged' => '1'], 'send_confirmed'],
            [['template' => 'custom', 'reply_text' => 'A valid custom reply.', 'send_confirmed' => '1'], 'safety_acknowledged'],
        ] as [$data, $errorField]) {
            $this->actingAs($admin)->from(route('admin.article-feedback.show', $review))
                ->post($url, $data)
                ->assertRedirect(route('admin.article-feedback.show', $review))
                ->assertSessionHasErrors($errorField);
        }

        $this->assertNull($review->fresh()->admin_response);
        $this->assertSame(0, $author->inAppNotifications()->count());
    }

    public function test_regular_users_cannot_open_or_send_admin_replies_and_only_review_author_sees_reply(): void
    {
        $author = User::factory()->create();
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $article = $this->article();
        $review = $article->reviews()->create([
            'user_id' => $userB->id,
            'rating' => 3,
            'feedback_text' => 'Private original feedback.',
            'admin_response' => 'Private official reply.',
            'admin_replied_by' => $admin->id,
            'admin_replied_at' => now(),
        ]);
        $userB->inAppNotifications()->create([
            'type' => 'article_feedback_replied',
            'deduplication_key' => "article-feedback-reply:{$review->id}",
            'title' => 'CarePulse replied to your article feedback',
            'message' => 'An administrator has replied to your feedback on “'.$article->title.'”.',
            'action_url' => route('education.private-feedback.show', $review->id),
            'data' => ['educational_article_id' => $article->id, 'educational_article_review_id' => $review->id],
        ]);

        $this->actingAs($userA)->get(route('admin.article-feedback.show', $review))->assertForbidden();
        $this->post(route('admin.article-feedback.reply', $review), [
            'template' => 'custom', 'reply_text' => 'Attempted reply.',
            'safety_acknowledged' => '1', 'send_confirmed' => '1',
        ])->assertForbidden();
        $this->actingAs($userA)->get(route('education.show', $article))
            ->assertOk()->assertDontSee('Private official reply.')->assertDontSee('Private original feedback.');
        $this->actingAs($userB)->get(route('education.show', $article))
            ->assertOk()->assertSee('Private official reply.')->assertSee('Private original feedback.');
        $this->actingAs($userB)->get(route('education.private-feedback.show', $review->id))
            ->assertRedirect(route('education.show', $article).'#my-review-admin-response');
        $this->actingAs($userA)->get(route('education.private-feedback.show', $review->id))->assertNotFound();
        $this->assertSame($userB->id, $review->fresh()->user_id);
        $this->assertSame('Private official reply.', $review->fresh()->admin_response);
        $this->assertSame(0, $author->inAppNotifications()->count());
    }

    public function test_notification_failure_rolls_back_reply_and_review_status(): void
    {
        $author = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $review = $this->article()->reviews()->create(['user_id' => $author->id, 'rating' => 4]);
        DB::unprepared("CREATE TRIGGER fail_article_feedback_notification BEFORE INSERT ON in_app_notifications BEGIN SELECT RAISE(ABORT, 'simulated notification failure'); END");

        try {
            $this->actingAs($admin)->from(route('admin.article-feedback.show', $review))
                ->post(route('admin.article-feedback.reply', $review), [
                    'template' => 'appreciation',
                    'reply_text' => EducationalArticleReplyService::TEMPLATES['appreciation']['content'],
                    'safety_acknowledged' => '1', 'send_confirmed' => '1',
                ])->assertRedirect(route('admin.article-feedback.show', $review))
                ->assertSessionHasErrors('reply');
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS fail_article_feedback_notification');
        }

        $this->assertNull($review->fresh()->admin_response);
        $this->assertNull($review->fresh()->admin_replied_at);
        $this->assertNull($review->fresh()->reviewed_at);
        $this->assertSame(0, $author->inAppNotifications()->count());
    }

    public function test_reply_migration_refuses_rollback_after_private_response_data_exists(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $author = User::factory()->create();
        $review = $this->article()->reviews()->create([
            'user_id' => $author->id,
            'rating' => 4,
            'admin_response' => 'Keep this private reply.',
            'admin_replied_by' => $admin->id,
            'admin_replied_at' => now(),
        ]);
        $migration = require database_path('migrations/2026_11_19_000002_add_private_admin_replies_to_educational_article_reviews.php');

        try {
            $migration->down();
            $this->fail('Rollback should not remove stored private responses.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('private Admin responses', $exception->getMessage());
        }

        $this->assertSame('Keep this private reply.', $review->fresh()->admin_response);
        $this->assertContains('admin_response', Schema::getColumnListing('educational_article_reviews'));
    }

    public function test_reply_delivery_migration_refuses_rollback_after_delivery_history_exists(): void
    {
        Mail::fake();
        $author = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $review = $this->article()->reviews()->create(['user_id' => $author->id, 'rating' => 5]);
        app(EducationalArticleReplyService::class)->send(
            $review,
            $admin,
            EducationalArticleReplyService::TEMPLATES['appreciation']['content'],
        );
        $migration = require database_path('migrations/2026_11_23_000002_create_article_feedback_reply_deliveries_table.php');

        try {
            $migration->down();
            $this->fail('Rollback should not remove article feedback email history.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('delivery records exist', $exception->getMessage());
        }

        $this->assertDatabaseCount('article_feedback_reply_deliveries', 1);
    }

    public function test_reply_status_filters_are_separate_from_review_status_and_rating_statistics(): void
    {
        $author = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $article = $this->article();
        $notReplied = $article->reviews()->create(['user_id' => $author->id, 'rating' => 2]);
        $replied = $article->reviews()->create([
            'user_id' => User::factory()->create()->id,
            'rating' => 5,
            'admin_response' => 'A response.',
            'admin_replied_by' => $admin->id,
            'admin_replied_at' => now(),
            'reviewed_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('admin.article-feedback.index', ['reply_status' => 'not_replied']))
            ->assertOk()->assertSee('href="'.route('admin.article-feedback.show', $notReplied).'"', false)
            ->assertDontSee('href="'.route('admin.article-feedback.show', $replied).'"', false)
            ->assertSee('Total Ratings')->assertSee('3.5 / 5.0');
        $this->get(route('admin.article-feedback.index', ['reply_status' => 'replied', 'status' => 'reviewed']))
            ->assertOk()->assertSee('href="'.route('admin.article-feedback.show', $replied).'"', false)
            ->assertDontSee('href="'.route('admin.article-feedback.show', $notReplied).'"', false);
        $this->assertSame(2, EducationalArticleReview::count());
    }

    public function test_successful_reply_notification_uses_existing_unread_count_and_read_action(): void
    {
        $author = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $article = $this->article();
        $review = $article->reviews()->create(['user_id' => $author->id, 'rating' => 4]);

        $this->actingAs($admin)->post(route('admin.article-feedback.reply', $review), [
            'template' => 'general_health_enquiry',
            'reply_text' => EducationalArticleReplyService::TEMPLATES['general_health_enquiry']['content'],
            'safety_acknowledged' => '1', 'send_confirmed' => '1',
        ])->assertRedirect();

        $notification = $author->inAppNotifications()->firstOrFail();
        $this->actingAs($author)->get(route('notifications.index'))
            ->assertOk()->assertSee('1 unread notification(s)')
            ->assertSee(route('education.private-feedback.show', $review->id))
            ->assertSee('An administrator has replied')
            ->assertDontSee(EducationalArticleReplyService::TEMPLATES['general_health_enquiry']['content']);
        $this->patch(route('notifications.read', $notification))->assertRedirect(route('notifications.index'));
        $this->get(route('notifications.index'))->assertOk()->assertSee('0 unread notification(s)');
    }

    public function test_private_feedback_notification_remains_usable_after_article_is_unpublished(): void
    {
        $author = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $article = $this->article();
        $article->forceFill(['body' => 'UNPUBLISHED_ARTICLE_BODY_SECRET'])->save();
        $review = $article->reviews()->create(['user_id' => $author->id, 'rating' => 5, 'feedback_text' => 'My private feedback.']);

        $this->actingAs($admin)->post(route('admin.article-feedback.reply', $review), [
            'template' => 'appreciation',
            'reply_text' => EducationalArticleReplyService::TEMPLATES['appreciation']['content'],
            'safety_acknowledged' => '1', 'send_confirmed' => '1',
        ])->assertRedirect();

        $article->forceFill(['published_at' => null])->save();
        $notification = $author->inAppNotifications()->firstOrFail();
        $this->assertSame(route('education.private-feedback.show', $review->id), $notification->action_url);

        $this->actingAs($author)->get($notification->action_url)->assertOk()
            ->assertSee('Your original feedback')->assertSee('My private feedback.')
            ->assertSee('Response from CarePulse Education Team')
            ->assertDontSee('UNPUBLISHED_ARTICLE_BODY_SECRET')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->actingAs($author)->get(route('education.show', $article))
            ->assertRedirect(route('education.private-feedback.show', $review->id));
    }

    public function test_deleted_article_notification_shows_safe_unavailable_state_and_preserves_feedback(): void
    {
        $author = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $article = $this->article();
        $review = $article->reviews()->create(['user_id' => $author->id, 'rating' => 4, 'feedback_text' => 'Private deleted feedback']);
        $this->actingAs($admin)->post(route('admin.article-feedback.reply', $review), [
            'template' => 'appreciation',
            'reply_text' => 'Private deleted response',
            'safety_acknowledged' => '1', 'send_confirmed' => '1',
        ])->assertRedirect();

        $notification = $author->inAppNotifications()->firstOrFail();
        $article->delete();
        $this->assertSoftDeleted($article);
        $this->assertModelExists($review);

        $this->actingAs($author)->get($notification->action_url)->assertOk()
            ->assertSee('This feedback is no longer available')
            ->assertDontSee('Private deleted feedback')->assertDontSee('Private deleted response');
        // Older notices can still point to the article URL, so that stale route must fail safely too.
        $notification->forceFill(['action_url' => route('education.show', $article).'#my-review-admin-response'])->save();
        $this->get(route('education.show', $article))->assertOk()
            ->assertSee('This feedback is no longer available')
            ->assertDontSee('Private deleted feedback')->assertDontSee('Private deleted response');
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_private_feedback_page_escapes_admin_reply_html_and_javascript(): void
    {
        $author = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $article = $this->article();
        $review = $article->reviews()->create([
            'user_id' => $author->id,
            'rating' => 5,
            'feedback_text' => '<img src=x onerror=alert(1)>',
            'admin_response' => '<script>alert("reply")</script>',
            'admin_replied_by' => $admin->id,
            'admin_replied_at' => now(),
        ]);
        $article->forceFill(['published_at' => null])->save();
        $author->inAppNotifications()->create([
            'type' => 'article_feedback_replied',
            'deduplication_key' => "article-feedback-reply:{$review->id}",
            'title' => 'CarePulse replied to your article feedback',
            'message' => 'An administrator has replied to your feedback on “'.$article->title.'”.',
            'action_url' => route('education.private-feedback.show', $review->id),
            'data' => ['educational_article_id' => $article->id, 'educational_article_review_id' => $review->id],
        ]);

        $this->actingAs($author)->get(route('education.private-feedback.show', $review->id))->assertOk()
            ->assertSee('&lt;script&gt;alert(&quot;reply&quot;)&lt;/script&gt;', false)
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)
            ->assertDontSee('<script>alert("reply")</script>', false)
            ->assertDontSee('<img src=x onerror=alert(1)>', false);
    }

    public function test_feedback_html_is_escaped_in_admin_page(): void
    {
        $user = User::factory()->create();
        $article = $this->article();
        $article->reviews()->create(['user_id' => $user->id, 'rating' => 4, 'feedback_text' => '<script>alert("x")</script>']);

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.article-feedback.index'))
            ->assertOk()->assertSee('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert("x")</script>', false);
    }

    public function test_article_rating_relationships_preserve_reviews_when_an_article_is_soft_deleted(): void
    {
        $user = User::factory()->create();
        $article = $this->article();
        $review = $article->reviews()->create(['user_id' => $user->id, 'rating' => 5]);

        $this->assertSame($article->id, $review->educationalArticle->id);
        $this->assertSame($user->id, $review->user->id);
        $this->assertSame($review->id, $user->educationalArticleReviews()->first()->id);
        $article->delete();
        $this->assertModelExists($review);
        $this->assertNull($review->fresh()->educationalArticle);
    }

    public function test_sqlite_migration_has_expected_columns_and_cascading_foreign_keys(): void
    {
        $columns = Schema::getColumnListing('educational_article_reviews');
        $this->assertEqualsCanonicalizing([
            'id', 'educational_article_id', 'user_id', 'rating', 'feedback_text', 'reviewed_at',
            'admin_response', 'admin_replied_by', 'admin_replied_at', 'created_at', 'updated_at',
        ], $columns);

        $foreignKeys = Schema::getForeignKeys('educational_article_reviews');
        $this->assertTrue(collect($foreignKeys)->contains(fn (array $foreignKey): bool => $foreignKey['columns'] === ['educational_article_id']
            && $foreignKey['foreign_table'] === 'educational_articles'
            && $foreignKey['foreign_columns'] === ['id']
            && $foreignKey['on_delete'] === 'cascade'
        ));
        $this->assertTrue(collect($foreignKeys)->contains(fn (array $foreignKey): bool => $foreignKey['columns'] === ['user_id']
            && $foreignKey['foreign_table'] === 'users'
            && $foreignKey['foreign_columns'] === ['id']
            && $foreignKey['on_delete'] === 'cascade'
        ));
        $this->assertTrue(collect($foreignKeys)->contains(fn (array $foreignKey): bool => $foreignKey['columns'] === ['admin_replied_by']
            && $foreignKey['foreign_table'] === 'users'
            && $foreignKey['foreign_columns'] === ['id']
            && $foreignKey['on_delete'] === 'set null'
        ));

        $indexes = Schema::getIndexes('educational_article_reviews');
        $this->assertTrue(collect($indexes)->contains(fn (array $index): bool => $index['unique'] && $index['columns'] === ['educational_article_id', 'user_id']));
        $this->assertTrue(collect($indexes)->contains(fn (array $index): bool => $index['columns'] === ['educational_article_id', 'rating']));
        $this->assertTrue(collect($indexes)->contains(fn (array $index): bool => $index['columns'] === ['user_id']));
        $this->assertTrue(collect($indexes)->contains(fn (array $index): bool => $index['columns'] === ['reviewed_at']));
        $this->assertTrue(collect($indexes)->contains(fn (array $index): bool => $index['columns'] === ['admin_replied_at']));
    }

    public function test_repair_migration_is_safe_when_run_again_on_a_complete_sqlite_schema(): void
    {
        $repair = require database_path('migrations/2026_11_19_000001_repair_educational_article_reviews_table.php');
        $repair->up();

        $this->assertEqualsCanonicalizing([
            'id', 'educational_article_id', 'user_id', 'rating', 'feedback_text', 'reviewed_at',
            'admin_response', 'admin_replied_by', 'admin_replied_at', 'created_at', 'updated_at',
        ], Schema::getColumnListing('educational_article_reviews'));
    }

    public function test_repair_migration_refuses_rollback_when_column_ownership_is_unknown(): void
    {
        $before = Schema::getColumnListing('educational_article_reviews');
        $repair = require database_path('migrations/2026_11_19_000001_repair_educational_article_reviews_table.php');

        try {
            $repair->down();
            $this->fail('Rollback should refuse to remove columns with unknown ownership.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('intentionally irreversible', $exception->getMessage());
        }

        $this->assertSame($before, Schema::getColumnListing('educational_article_reviews'));
    }

    public function test_repair_migration_reports_an_incompatible_existing_foreign_key(): void
    {
        Schema::table('educational_article_reviews', function (Blueprint $table): void {
            $table->foreign('user_id', 'reviews_user_id_wrong_foreign')
                ->references('id')->on('educational_articles')->cascadeOnDelete();
        });
        $repair = require database_path('migrations/2026_11_19_000001_repair_educational_article_reviews_table.php');

        try {
            $repair->up();
            $this->fail('An incompatible existing foreign key should stop the repair.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Incompatible foreign key', $exception->getMessage());
            $this->assertStringContainsString('refusing to add a duplicate', $exception->getMessage());
        }

        $userForeignKeys = array_filter(Schema::getForeignKeys('educational_article_reviews'), fn (array $foreignKey): bool => in_array('user_id', $foreignKey['columns'], true));
        $this->assertCount(2, $userForeignKeys);
    }

    private function article(bool $published = true): EducationalArticle
    {
        $article = EducationalArticle::create(['title' => 'Helpful article', 'summary' => 'A summary.', 'body' => 'Learning content.']);
        if ($published) {
            $article->forceFill(['published_at' => now()])->save();
        }

        return $article;
    }
}

class PreparingTestArticleReplyService extends EducationalArticleReplyService
{
    public bool $failPreparation = true;

    protected function prepareEmail(int $reviewId): EducationalArticleReplyMail
    {
        if ($this->failPreparation) {
            throw new \RuntimeException('Private preparation diagnostic.');
        }

        return parent::prepareEmail($reviewId);
    }
}
