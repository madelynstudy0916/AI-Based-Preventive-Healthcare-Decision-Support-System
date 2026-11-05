<?php

namespace Tests\Feature;

use App\Models\EducationalArticle;
use App\Models\User;
use App\Services\CloudinaryImageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class EducationalArticleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $uploadIndex = 0;
        $storage = Mockery::mock(CloudinaryImageStorage::class);
        $storage->shouldReceive('upload')
            ->zeroOrMoreTimes()
            ->andReturnUsing(function (UploadedFile $file, string $folder) use (&$uploadIndex): array {
                $publicId = trim($folder, '/').'/test-'.(++$uploadIndex);

                return [
                    'url' => 'https://res.cloudinary.com/test/image/upload/'.$publicId.'.jpg',
                    'public_id' => $publicId,
                ];
            });
        $storage->shouldReceive('delete')->zeroOrMoreTimes();

        $this->app->instance(CloudinaryImageStorage::class, $storage);
    }

    public function test_admin_can_create_edit_publish_and_unpublish_an_article(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $this->get(route('admin.articles.index'))->assertOk();
        $this->get(route('admin.articles.create'))->assertOk();

        $createResponse = $this->post(route('admin.articles.store'), [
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
        ]);

        $article = EducationalArticle::firstOrFail();
        $createResponse
            ->assertRedirect(route('admin.articles.edit', $article))
            ->assertSessionHas('status', 'Draft saved. Review the article and choose Publish only when it is ready.');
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
        ])->assertRedirect(route('admin.articles.edit', $article));
        $this->assertNull($article->fresh()->target_preference);
        $this->assertSame(['Updated takeaway'], $article->fresh()->takeaways);
        $this->assertSame('Updated everyday example.', $article->fresh()->practical_example);
        $this->assertSame(['https://youtu.be/abcdefghijk'], $article->fresh()->youtube_urls);

        $this->get(route('admin.articles.edit', $article))
            ->assertOk()
            ->assertSee('This article is a draft. Saving changes does not publish it.')
            ->assertSee('Publish article')
            ->assertSee('Save article');
        $this->assertNull($article->fresh()->published_at);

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

    public function test_saving_edits_to_a_published_article_returns_it_to_draft_until_explicitly_published(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $article = EducationalArticle::create([
            'title' => 'Published education',
            'summary' => 'A short educational summary.',
            'body' => 'General educational content.',
            'category' => 'diet',
            'source_name' => 'Education source',
            'source_url' => 'https://example.org/source',
            'reviewed_at' => '2026-10-12',
            'published_at' => now(),
        ]);

        $this->actingAs($admin)
            ->put(route('admin.articles.update', $article), [
                'title' => 'Updated education',
                'summary' => 'An updated educational summary.',
                'body' => 'Updated general educational content.',
                'category' => 'diet',
                'source_name' => 'Education source',
                'source_url' => 'https://example.org/source',
                'reviewed_at' => '2026-10-13',
            ])
            ->assertRedirect(route('admin.articles.edit', $article))
            ->assertSessionHas('status', 'Draft saved. Choose Publish only when the article is ready.');

        $this->assertNull($article->fresh()->published_at);
        $this->get(route('admin.articles.edit', $article))
            ->assertOk()
            ->assertSee('This article is a draft. Saving changes does not publish it.')
            ->assertSee('Publish article');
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

    public function test_admin_can_save_a_draft_with_images_and_reopen_the_same_article_for_editing(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.articles.store'), [
                'title' => 'Draft with saved images',
                'summary' => 'A draft summary with article images.',
                'body' => 'General educational draft content.',
                'category' => 'diet',
                'cover_image' => UploadedFile::fake()->image('draft-cover.png'),
                'cover_image_alt' => 'Draft cover image',
                'supporting_images' => [
                    0 => UploadedFile::fake()->image('draft-supporting.png'),
                ],
                'supporting_image_alts' => [
                    0 => 'Draft supporting image',
                ],
                'youtube_urls' => ['https://youtu.be/abcdefghijk'],
            ])
            ->assertRedirect(route('admin.articles.edit', EducationalArticle::firstOrFail()));

        $article = EducationalArticle::query()
            ->where('title', 'Draft with saved images')
            ->firstOrFail();
        $this->assertNull($article->published_at);
        $this->assertNotNull($article->cover_image_path);
        $this->assertNotNull($article->cover_image_public_id);
        $this->assertCount(1, $article->supporting_images);
        $this->assertSame($article->cover_image_path, $article->coverImageUrl());
        $this->assertNotNull($article->supporting_images[0]['public_id']);
        $this->assertSame($article->supporting_images[0]['url'], $article->supporting_images[0]['path']);

        $this->get(route('admin.articles.edit', $article))
            ->assertOk()
            ->assertSee('Draft with saved images')
            ->assertSee('src="'.$article->coverImageUrl().'"', false)
            ->assertSee('alt="Draft cover image"', false)
            ->assertSee(
                'src="'.$article->supportingImageUrl($article->supporting_images[0]).'"',
                false,
            )
            ->assertSee('alt="Draft supporting image"', false)
            ->assertSee('https://youtu.be/abcdefghijk');
    }

    public function test_admin_can_upload_edit_and_remove_images_and_public_readers_see_article_media(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $saveResponse = $this->actingAs($admin)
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
                    1 => UploadedFile::fake()->image('supporting-two.png'),
                ],
                'supporting_image_alts' => [
                    0 => 'Descriptive supporting image',
                    1 => 'Second descriptive supporting image',
                ],
                'youtube_urls' => [
                    'https://www.youtube.com/watch?v=abcdefghijk',
                    'https://youtu.be/lmnopqrstuv',
                ],
            ]);

        $article = EducationalArticle::firstOrFail();
        $saveResponse->assertRedirect(route('admin.articles.edit', $article));
        $this->assertNotNull($article->cover_image_path);
        $this->assertStringStartsWith('https://res.cloudinary.com/test/', $article->cover_image_path);
        $this->assertStringStartsWith("carepulse/educational-articles/{$article->id}/cover/", $article->cover_image_public_id);
        $this->assertSame('Descriptive cover image', $article->cover_image_alt);
        $this->assertCount(2, $article->supporting_images);
        $this->assertStringStartsWith("carepulse/educational-articles/{$article->id}/supporting/", $article->supporting_images[0]['public_id']);
        $this->assertStringStartsWith("carepulse/educational-articles/{$article->id}/supporting/", $article->supporting_images[1]['public_id']);
        $this->assertSame($article->supporting_images[0]['url'], $article->supporting_images[0]['path']);

        $this->actingAs($admin)
            ->patch(route('admin.articles.publish', $article))
            ->assertRedirect(route('admin.articles.index'));

        $coverUrl = $article->coverImageUrl();
        $supportingImageUrl = $article->supportingImageUrl($article->supporting_images[0]);
        $secondSupportingImageUrl = $article->supportingImageUrl($article->supporting_images[1]);
        $this->assertSame($article->cover_image_path, $coverUrl);
        $this->assertSame($article->supporting_images[0]['url'], $supportingImageUrl);

        $indexResponse = $this->actingAs(User::factory()->create())
            ->get(route('education.index'))
            ->assertOk()
            ->assertSee('src="'.$coverUrl.'"', false)
            ->assertSee('alt="Descriptive cover image"', false);
        $this->assertSame(2, substr_count($indexResponse->getContent(), 'alt="Descriptive cover image"'));

        $detailResponse = $this->get(route('education.show', $article))
            ->assertOk()
            ->assertSee('First takeaway')
            ->assertSee('An everyday example provided by the author.')
            ->assertSee('Reviewed source')
            ->assertSee('Last reviewed:')
            ->assertSee('src="'.$coverUrl.'"', false)
            ->assertSee('alt="Descriptive cover image"', false)
            ->assertSee('src="'.$supportingImageUrl.'"', false)
            ->assertSee('alt="Descriptive supporting image"', false)
            ->assertSee('src="'.$secondSupportingImageUrl.'"', false)
            ->assertSee('alt="Second descriptive supporting image"', false)
            ->assertSee('src="https://i.ytimg.com/vi/abcdefghijk/hqdefault.jpg"', false)
            ->assertSee('src="https://i.ytimg.com/vi/lmnopqrstuv/hqdefault.jpg"', false)
            ->assertSee('Play video 1')
            ->assertSee('Play video 2')
            ->assertSee('youtube-nocookie.com/embed/abcdefghijk')
            ->assertSee('min read')
            ->assertSee('id="video-dialog"', false)
            ->assertSee('id="close-video-dialog"', false)
            ->assertSee('aria-label="Play related video 1 for Image-supported education"', false)
            ->assertDontSee('src="https://www.youtube-nocookie.com/embed/', false)
            ->assertDontSee('autoplay', false);

        $html = $detailResponse->getContent();
        $coverPosition = strpos($html, 'alt="Descriptive cover image"');
        $titlePosition = strpos($html, '<h1>Image-supported education</h1>');
        $this->assertNotFalse($coverPosition);
        $this->assertNotFalse($titlePosition);
        $this->assertLessThan($titlePosition, $coverPosition);

        $oldCoverPublicId = $article->cover_image_public_id;
        $oldSupportingPublicId = $article->supporting_images[0]['public_id'];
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
                'remove_supporting_images' => ['0', '1'],
            ])
            ->assertRedirect(route('admin.articles.edit', $article));

        $this->assertNull($article->fresh()->cover_image_path);
        $this->assertNull($article->fresh()->cover_image_public_id);
        $this->assertSame([], $article->fresh()->supporting_images);
        $this->assertNotSame($oldCoverPublicId, $article->fresh()->cover_image_public_id);
        $this->assertNotSame($oldSupportingPublicId, $article->fresh()->supporting_images[0]['public_id'] ?? null);
        $this->assertSame(['First takeaway', 'Second takeaway'], $article->fresh()->takeaways);
        $this->assertSame([
            'https://www.youtube.com/watch?v=abcdefghijk',
            'https://youtu.be/lmnopqrstuv',
        ], $article->fresh()->youtube_urls);
    }

    public function test_legacy_local_image_paths_still_render_on_the_published_page(): void
    {
        $diskRoot = storage_path('framework/testing/article-media-'.uniqid('', true));
        config([
            'filesystems.disks.public.root' => $diskRoot,
            'filesystems.disks.public.url' => 'http://localhost:8000/storage',
            'filesystems.disks.public.throw' => true,
        ]);
        Storage::forgetDisk('public');

        try {
            $coverPath = 'legacy/cover.png';
            $supportingPath = 'legacy/supporting.png';
            Storage::disk('public')->put($coverPath, 'legacy cover');
            Storage::disk('public')->put($supportingPath, 'legacy supporting');

            $article = EducationalArticle::create([
                'title' => 'Local disk image verification',
                'summary' => 'A summary used to verify local image persistence.',
                'body' => 'General educational text.',
                'category' => 'diet',
                'cover_image_path' => $coverPath,
                'cover_image_alt' => 'Local disk cover image',
                'supporting_images' => [[
                    'path' => $supportingPath,
                    'alt' => 'Local disk supporting image',
                ]],
                'source_name' => 'Verification source',
                'source_url' => 'https://example.org/verification',
                'reviewed_at' => '2026-10-13',
            ]);
            $article->forceFill(['published_at' => now()])->save();

            $coverUrl = Storage::disk('public')->url($coverPath);
            $supportingUrl = Storage::disk('public')->url($supportingPath);

            $this->actingAs(User::factory()->create(['role' => 'user']))
                ->get(route('education.show', $article))
                ->assertOk()
                ->assertSee($coverUrl, false)
                ->assertSee($supportingUrl, false)
                ->assertSee('alt="Local disk cover image"', false)
                ->assertSee('alt="Local disk supporting image"', false);
        } finally {
            Storage::forgetDisk('public');

            if (File::isDirectory($diskRoot)) {
                File::deleteDirectory($diskRoot);
            }
        }
    }

    public function test_cloudinary_upload_failure_keeps_the_previous_image_reference(): void
    {
        $storage = Mockery::mock(CloudinaryImageStorage::class);
        $storage->shouldReceive('upload')
            ->once()
            ->andThrow(new \RuntimeException('simulated Cloudinary failure'));
        $storage->shouldReceive('delete')->never();
        $this->app->instance(CloudinaryImageStorage::class, $storage);

        $admin = User::factory()->create(['role' => 'admin']);
        $article = EducationalArticle::create([
            'title' => 'Existing media article',
            'summary' => 'An article with an existing shared image.',
            'body' => 'General educational content.',
            'category' => 'diet',
            'cover_image_path' => 'https://res.cloudinary.com/test/image/upload/existing.jpg',
            'cover_image_public_id' => 'carepulse/educational-articles/existing',
            'cover_image_alt' => 'Existing image',
            'source_name' => 'Reviewed source',
            'source_url' => 'https://example.org/source',
            'reviewed_at' => '2026-10-13',
        ]);

        $this->actingAs($admin)
            ->from(route('admin.articles.edit', $article))
            ->put(route('admin.articles.update', $article), [
                'title' => $article->title,
                'summary' => $article->summary,
                'body' => $article->body,
                'category' => 'diet',
                'source_name' => $article->source_name,
                'source_url' => $article->source_url,
                'reviewed_at' => $article->reviewed_at->format('Y-m-d'),
                'cover_image' => UploadedFile::fake()->image('replacement.jpg'),
                'cover_image_alt' => 'Replacement image',
            ])
            ->assertRedirect(route('admin.articles.edit', $article))
            ->assertSessionHasErrors('cover_image');

        $this->assertSame(
            'https://res.cloudinary.com/test/image/upload/existing.jpg',
            $article->fresh()->cover_image_path,
        );
        $this->assertSame(
            'carepulse/educational-articles/existing',
            $article->fresh()->cover_image_public_id,
        );
    }

    public function test_cloudinary_timeout_rolls_back_new_article_and_cleans_uploaded_assets(): void
    {
        $uploadedCover = [
            'url' => 'https://res.cloudinary.com/test/image/upload/cover-timeout.jpg',
            'public_id' => 'carepulse/educational-articles/timeout/cover',
        ];
        $storage = Mockery::mock(CloudinaryImageStorage::class);
        $storage->shouldReceive('upload')->once()->andReturn($uploadedCover);
        $storage->shouldReceive('upload')
            ->once()
            ->andThrow(new \RuntimeException('Cloudinary request timed out.'));
        $storage->shouldReceive('delete')
            ->once()
            ->with($uploadedCover['public_id']);
        $this->app->instance(CloudinaryImageStorage::class, $storage);

        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.articles.create'))
            ->post(route('admin.articles.store'), [
                'title' => 'Timed out article',
                'summary' => 'An article whose image upload timed out.',
                'body' => 'General educational content.',
                'category' => 'diet',
                'cover_image' => UploadedFile::fake()->image('cover.jpg'),
                'cover_image_alt' => 'Cover image',
                'supporting_images' => [
                    0 => UploadedFile::fake()->image('supporting.jpg'),
                ],
                'supporting_image_alts' => [
                    0 => 'Supporting image',
                ],
            ])
            ->assertRedirect(route('admin.articles.create'))
            ->assertSessionHasErrors('supporting_images.0');

        $this->assertDatabaseMissing('educational_articles', [
            'title' => 'Timed out article',
        ]);
    }

    public function test_article_form_prevents_repeat_submit_and_keeps_save_separate_from_publish(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->get(route('admin.articles.create'))
            ->assertOk()
            ->assertSee('One optional JPEG/JPG, PNG, or WebP cover image, up to 5 MB.')
            ->assertSee('Up to 10 optional JPEG/JPG, PNG, or WebP supporting images, 5 MB each.')
            ->assertSee('id="article-save-button"', false)
            ->assertSee('articleFormSubmitting = true', false)
            ->assertSee('saveButton.disabled = true', false)
            ->assertSee('Saving article and uploaded images', false)
            ->assertDontSee('data-publish-form', false);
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
            'cover_image' => UploadedFile::fake()->create('fake.jpg', 100, 'image/jpeg'),
            'cover_image_alt' => 'Not actual image content',
        ])->assertSessionHasErrors('cover_image');

        $this->post(route('admin.articles.store'), [
            ...$payload,
            'cover_image' => UploadedFile::fake()->image('oversized.jpg')->size(5121),
            'cover_image_alt' => 'An image larger than the upload limit',
        ])->assertSessionHasErrors('cover_image');

        $this->assertDatabaseCount('educational_articles', 0);
    }

    public function test_article_upload_accepts_images_up_to_five_megabytes_each(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $supportingImages = [
            UploadedFile::fake()->image('support.png')->size(5000),
        ];
        for ($index = 1; $index < 10; $index++) {
            $supportingImages[] = UploadedFile::fake()->image("support-{$index}.png");
        }

        $this->actingAs($admin)
            ->post(route('admin.articles.store'), [
                'title' => 'Article media limits',
                'summary' => 'A summary for media limit verification.',
                'body' => 'General educational content.',
                'category' => 'diet',
                'cover_image' => UploadedFile::fake()->image('cover.png')->size(5120),
                'cover_image_alt' => 'Article cover',
                'supporting_images' => $supportingImages,
                'supporting_image_alts' => array_fill(0, 10, 'Supporting image'),
            ])
            ->assertRedirect(route('admin.articles.edit', EducationalArticle::firstOrFail()));

        $article = EducationalArticle::firstOrFail();
        $this->assertNotNull($article->cover_image_path);
        $this->assertCount(10, $article->supporting_images);
        $this->assertStringStartsWith('https://res.cloudinary.com/test/', $article->cover_image_path);
        foreach ($article->supporting_images as $image) {
            $this->assertStringStartsWith('https://res.cloudinary.com/test/', $image['url']);
            $this->assertSame($image['url'], $image['path']);
        }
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
