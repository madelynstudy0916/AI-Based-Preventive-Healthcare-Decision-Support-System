<?php

namespace Tests\Feature;

use App\Models\EducationalArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EducationalArticleTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_edit_publish_and_unpublish_an_article(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $this->get(route('admin.articles.index'))->assertOk();
        $this->get(route('admin.articles.create'))->assertOk();

        $this->post(route('admin.articles.store'), [
            'title' => 'Everyday movement',
            'summary' => 'A general overview of regular movement.',
            'body' => 'Regular movement can support general wellbeing.',
            'category' => 'activity',
            'target_preference' => 'walking',
            'takeaways' => ['Use regular movement for general learning.'],
            'practical_example' => 'A general everyday example.',
            'source_name' => 'Education source',
            'source_url' => 'https://example.org/education',
            'reviewed_at' => '2026-10-12',
            'youtube_urls' => ['https://www.youtube.com/watch?v=abcdefghijk'],
        ])->assertRedirect(route('admin.articles.index'));

        $article = EducationalArticle::firstOrFail();
        $this->assertNull($article->published_at);
        $this->assertSame('activity', $article->category);
        $this->assertSame('walking', $article->target_preference);
        $this->assertSame(['Use regular movement for general learning.'], $article->takeaways);
        $this->assertSame('Education source', $article->source_name);
        $this->assertSame(['https://www.youtube.com/watch?v=abcdefghijk'], $article->youtube_urls);
        $this->get(route('admin.articles.edit', $article))->assertOk();

        $this->put(route('admin.articles.update', $article), [
            'title' => 'Everyday activity',
            'summary' => 'Updated general information about movement.',
            'body' => 'Choose activities that fit your everyday routine.',
            'category' => 'activity',
            'target_preference' => '',
            'source_name' => 'Updated education source',
            'source_url' => 'https://example.org/updated',
            'reviewed_at' => '2026-10-13',
            'takeaways' => ['Updated takeaway'],
            'practical_example' => 'Updated everyday example.',
            'youtube_urls' => ['https://youtu.be/abcdefghijk'],
        ])->assertRedirect(route('admin.articles.index'));
        $this->assertNull($article->fresh()->target_preference);
        $this->assertSame(['Updated takeaway'], $article->fresh()->takeaways);
        $this->assertSame('Updated everyday example.', $article->fresh()->practical_example);
        $this->assertSame(['https://youtu.be/abcdefghijk'], $article->fresh()->youtube_urls);

        $this->patch(route('admin.articles.publish', $article))
            ->assertRedirect(route('admin.articles.index'));
        $this->assertNotNull($article->fresh()->published_at);

        $this->patch(route('admin.articles.unpublish', $article))
            ->assertRedirect(route('admin.articles.index'));
        $this->assertNull($article->fresh()->published_at);
    }

    public function test_regular_user_cannot_access_article_management(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $article = EducationalArticle::create([
            'title' => 'Everyday movement',
            'summary' => 'A general overview.',
            'body' => 'General educational content.',
            'category' => 'activity',
        ]);

        $this->actingAs($user)
            ->get(route('admin.articles.index'))
            ->assertForbidden();
        $this->get(route('admin.articles.create'))->assertForbidden();
        $this->post(route('admin.articles.store'), [
            'title' => 'Not allowed',
            'summary' => 'Not allowed.',
            'body' => 'Not allowed.',
            'category' => 'diet',
        ])->assertForbidden();
        $this->get(route('admin.articles.edit', $article))->assertForbidden();
        $this->put(route('admin.articles.update', $article), [
            'title' => 'Not allowed',
            'summary' => 'Not allowed.',
            'body' => 'Not allowed.',
            'category' => 'diet',
        ])->assertForbidden();
        $this->patch(route('admin.articles.publish', $article))->assertForbidden();
        $this->patch(route('admin.articles.unpublish', $article))->assertForbidden();
    }

    public function test_regular_user_can_only_view_published_articles(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $published = EducationalArticle::create([
            'title' => 'Everyday movement',
            'summary' => 'A general overview of regular movement.',
            'body' => 'Regular movement can support general wellbeing.',
            'category' => 'activity',
        ]);
        $published->forceFill(['published_at' => now()])->save();
        $draft = EducationalArticle::create([
            'title' => 'Draft article',
            'summary' => 'This is still in draft.',
            'body' => 'Draft content should remain private.',
            'category' => 'activity',
        ]);

        $this->actingAs($user)
            ->get(route('education.index'))
            ->assertOk()
            ->assertSee('Everyday movement')
            ->assertDontSee('Draft article');

        $this->get(route('education.show', $published))
            ->assertOk()
            ->assertSee('Regular movement can support general wellbeing.');
        $this->get(route('education.show', $draft))->assertNotFound();
    }

    public function test_guests_must_sign_in_to_read_education_articles(): void
    {
        $this->get(route('education.index'))
            ->assertRedirect(route('login'));
    }

    public function test_admin_cannot_target_a_diet_article_to_an_activity_preference(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.articles.create'))
            ->post(route('admin.articles.store'), [
                'title' => 'Unapproved match',
                'summary' => 'A general overview.',
                'body' => 'General educational content.',
                'category' => 'diet',
                'target_preference' => 'cycling',
            ])
            ->assertRedirect(route('admin.articles.create'))
            ->assertSessionHasErrors('target_preference');

        $this->assertDatabaseCount('educational_articles', 0);
    }

    public function test_admin_can_save_draft_without_source_and_publish_requires_source_and_review_date(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $article = EducationalArticle::create([
            'title' => 'Draft education content',
            'summary' => 'An unfinished draft summary.',
            'body' => 'Draft content.',
            'category' => 'diet',
        ]);

        $this->assertNull($article->source_name);
        $this->from(route('admin.articles.index'))
            ->actingAs($admin)
            ->patch(route('admin.articles.publish', $article))
            ->assertRedirect(route('admin.articles.index'))
            ->assertSessionHasErrors(['source_name', 'source_url', 'reviewed_at']);

        $this->assertNull($article->fresh()->published_at);
    }

    public function test_admin_can_upload_edit_and_remove_images_and_public_readers_see_article_media(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->post(route('admin.articles.store'), [
                'title' => 'Image-supported education',
                'summary' => 'A short content summary.',
                'body' => str_repeat('General education content. ', 70),
                'category' => 'diet',
                'takeaways' => ['First takeaway', 'Second takeaway'],
                'practical_example' => 'An everyday example provided by the author.',
                'source_name' => 'Reviewed source',
                'source_url' => 'https://example.org/source',
                'reviewed_at' => '2026-10-10',
                'cover_image' => UploadedFile::fake()->image('cover.jpg'),
                'cover_image_alt' => 'Descriptive cover image',
                'supporting_images' => [
                    0 => UploadedFile::fake()->image('supporting.png'),
                ],
                'supporting_image_alts' => [
                    0 => 'Descriptive supporting image',
                ],
                'youtube_urls' => ['https://www.youtube.com/watch?v=abcdefghijk'],
            ])
            ->assertRedirect(route('admin.articles.index'));

        $article = EducationalArticle::firstOrFail();
        $this->assertNotNull($article->cover_image_path);
        $this->assertSame('Descriptive cover image', $article->cover_image_alt);
        $this->assertCount(1, $article->supporting_images);
        $this->assertTrue(Storage::disk('public')->exists($article->cover_image_path));
        $this->assertTrue(Storage::disk('public')->exists($article->supporting_images[0]['path']));

        $this->actingAs($admin)
            ->patch(route('admin.articles.publish', $article))
            ->assertRedirect(route('admin.articles.index'));

        $this->actingAs(User::factory()->create())
            ->get(route('education.show', $article))
            ->assertOk()
            ->assertSee('First takeaway')
            ->assertSee('An everyday example provided by the author.')
            ->assertSee('Reviewed source')
            ->assertSee('Last reviewed:')
            ->assertSee('Descriptive cover image')
            ->assertSee('Descriptive supporting image')
            ->assertSee('Play video 1')
            ->assertSee('youtube-nocookie.com/embed/abcdefghijk')
            ->assertSee('min read')
            ->assertSee('id="video-dialog"', false)
            ->assertSee('id="close-video-dialog"', false)
            ->assertDontSee('autoplay', false);

        $oldCoverPath = $article->cover_image_path;
        $oldSupportingPath = $article->supporting_images[0]['path'];
        $this->actingAs($admin)
            ->put(route('admin.articles.update', $article), [
                'title' => $article->title,
                'summary' => $article->summary,
                'body' => $article->body,
                'category' => 'diet',
                'source_name' => $article->source_name,
                'source_url' => $article->source_url,
                'reviewed_at' => $article->reviewed_at->format('Y-m-d'),
                'remove_cover_image' => '1',
                'remove_supporting_images' => ['0'],
            ])
            ->assertRedirect(route('admin.articles.index'));

        $this->assertNull($article->fresh()->cover_image_path);
        $this->assertSame([], $article->fresh()->supporting_images);
        Storage::disk('public')->assertMissing($oldCoverPath);
        Storage::disk('public')->assertMissing($oldSupportingPath);
        $this->assertSame(['First takeaway', 'Second takeaway'], $article->fresh()->takeaways);
        $this->assertSame(['https://www.youtube.com/watch?v=abcdefghijk'], $article->fresh()->youtube_urls);
    }

    public function test_admin_cannot_exceed_takeaway_video_or_supporting_image_limits_or_upload_video_files(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $payload = [
            'title' => 'Draft with validation',
            'summary' => 'Short summary.',
            'body' => 'General content.',
            'category' => 'activity',
        ];

        $this->actingAs($admin)
            ->from(route('admin.articles.create'))
            ->post(route('admin.articles.store'), [
                ...$payload,
                'takeaways' => ['one', 'two', 'three', 'four'],
            ])
            ->assertRedirect(route('admin.articles.create'))
            ->assertSessionHasErrors('takeaways');

        $this->post(route('admin.articles.store'), [
            ...$payload,
            'youtube_urls' => [
                'https://youtu.be/abcdefghijk',
                'https://youtu.be/lmnopqrstuv',
                'https://youtu.be/wxyzABCDE12',
                'https://youtu.be/12345678901',
            ],
        ])->assertSessionHasErrors('youtube_urls');

        $this->post(route('admin.articles.store'), [
            ...$payload,
            'youtube_urls' => ['https://example.org/not-youtube'],
        ])->assertSessionHasErrors('youtube_urls.0');

        $this->post(route('admin.articles.store'), [
            ...$payload,
            'source_name' => 'Unsafe source URL',
            'source_url' => 'javascript://example.org',
        ])->assertSessionHasErrors('source_url');

        $this->post(route('admin.articles.store'), [
            ...$payload,
            'supporting_images' => array_fill(0, 11, UploadedFile::fake()->image('support.png')),
            'supporting_image_alts' => array_fill(0, 11, 'A descriptive image'),
        ])->assertSessionHasErrors('supporting_images');

        $this->post(route('admin.articles.store'), [
            ...$payload,
            'cover_image' => UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4'),
            'cover_image_alt' => 'Not an image',
        ])->assertSessionHasErrors('cover_image');

        $this->post(route('admin.articles.store'), [
            ...$payload,
            'cover_image' => UploadedFile::fake()->image('oversized.jpg')->size(5121),
            'cover_image_alt' => 'An image larger than the upload limit',
        ])->assertSessionHasErrors('cover_image');

        $this->assertDatabaseCount('educational_articles', 0);
    }

    public function test_editing_a_published_article_cannot_remove_required_source_or_review_date(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $article = EducationalArticle::create([
            'title' => 'Published content',
            'summary' => 'Published summary.',
            'body' => 'Published body.',
            'category' => 'activity',
            'source_name' => 'Reviewed source',
            'source_url' => 'https://example.org/source',
            'reviewed_at' => '2026-10-10',
        ]);
        $article->forceFill(['published_at' => now()])->save();

        $this->actingAs($admin)
            ->from(route('admin.articles.edit', $article))
            ->put(route('admin.articles.update', $article), [
                'title' => $article->title,
                'summary' => $article->summary,
                'body' => $article->body,
                'category' => 'activity',
                'source_name' => '',
                'source_url' => '',
                'reviewed_at' => '',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['source_name', 'source_url', 'reviewed_at']);

        $this->assertSame('Reviewed source', $article->fresh()->source_name);
    }
}
