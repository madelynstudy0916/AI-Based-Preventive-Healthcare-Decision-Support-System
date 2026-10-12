<?php

namespace Tests\Feature;

use App\Models\EducationalArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        ])->assertRedirect(route('admin.articles.index'));

        $article = EducationalArticle::firstOrFail();
        $this->assertNull($article->published_at);
        $this->assertSame('activity', $article->category);
        $this->assertSame('walking', $article->target_preference);
        $this->get(route('admin.articles.edit', $article))->assertOk();

        $this->put(route('admin.articles.update', $article), [
            'title' => 'Everyday activity',
            'summary' => 'Updated general information about movement.',
            'body' => 'Choose activities that fit your everyday routine.',
            'category' => 'activity',
            'target_preference' => '',
        ])->assertRedirect(route('admin.articles.index'));
        $this->assertNull($article->fresh()->target_preference);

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
}
