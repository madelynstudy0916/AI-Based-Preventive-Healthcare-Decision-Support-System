<?php

namespace App\Services;

use App\Models\EducationalArticle;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class ArticlePublicationService
{
    public function __construct(private readonly ArticleEditor $editor) {}

    public function publishScheduled(int $articleId, CarbonInterface $at): bool
    {
        return $this->publish($articleId, CarbonImmutable::instance($at), true);
    }

    public function publishNow(int $articleId, CarbonInterface $at, ?array $youtubeTitles = null): bool
    {
        return $this->publish($articleId, CarbonImmutable::instance($at), false, $youtubeTitles);
    }

    private function publish(int $articleId, CarbonImmutable $at, bool $whenDue, ?array $youtubeTitles = null): bool
    {
        return DB::transaction(function () use ($articleId, $at, $whenDue, $youtubeTitles): bool {
            $query = EducationalArticle::query()
                ->whereKey($articleId)
                ->whereNull('published_at');

            if ($whenDue) {
                $query->whereNotNull('scheduled_at')->where('scheduled_at', '<=', $at);
            }

            $article = $query->lockForUpdate()->first();
            if ($article === null) {
                return false;
            }

            $data = $this->publicationData($article);
            if ($youtubeTitles !== null) {
                $data['youtube_titles'] = $youtubeTitles;
            }
            $this->editor->validator($data, true, $article)->validate();

            $originalSchedule = $article->getRawOriginal('scheduled_at');
            $originalUpdatedAt = $article->getRawOriginal('updated_at');
            $publishedAt = $at->copy()->setTimezone(config('app.timezone'));

            $update = EducationalArticle::query()
                ->whereKey($articleId)
                ->whereNull('published_at')
                ->where('updated_at', $originalUpdatedAt);

            if ($whenDue) {
                $update->where('scheduled_at', $originalSchedule)->where('scheduled_at', '<=', $publishedAt);
            }

            return $update->update([
                'published_at' => $publishedAt,
                'updated_at' => $publishedAt,
            ]) === 1;
        });
    }

    private function publicationData(EducationalArticle $article): array
    {
        return [
            ...$article->only([
                'title', 'summary', 'body', 'takeaways', 'practical_example',
                'youtube_urls', 'youtube_titles',
            ]),
            'preference_categories' => array_keys($article->article_preferences ?? []),
            'article_preferences' => $article->article_preferences ?? [],
            'references' => $article->referenceEntries(),
        ];
    }
}
