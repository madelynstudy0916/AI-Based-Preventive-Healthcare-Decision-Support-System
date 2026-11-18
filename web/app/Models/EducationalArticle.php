<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class EducationalArticle extends Model
{
    public const CATEGORIES = [
        'diet' => 'Diet education',
        'activity' => 'Activity education',
    ];

    /** Legacy category-to-preference relationship retained for existing readers and reports. */
    public static function preferenceOptionsForCategory(?string $category): array
    {
        return match ($category) {
            'diet' => User::FOOD_PATTERNS,
            'activity' => User::MOVEMENT_INTERESTS,
            default => [],
        };
    }

    /** Article relevance uses the profile's stored keys, excluding profile-only states. */
    public static function preferenceGroups(): array
    {
        return [
            'movement_interest' => ['label' => 'Activity you prefer most', 'options' => array_diff_key(User::MOVEMENT_INTERESTS, ['no_preference' => true])],
            'food_pattern' => ['label' => 'Main food pattern', 'options' => array_diff_key(User::FOOD_PATTERNS, ['no_preference' => true])],
            'dietary_restrictions' => ['label' => 'Dietary restrictions', 'options' => array_diff_key(User::DIETARY_RESTRICTIONS, ['none' => true])],
        ];
    }

    /** Null means legacy data; an explicit empty array means the admin cleared the list. */
    public function referenceEntries(): array
    {
        if ($this->references !== null) {
            return $this->references;
        }

        return filled($this->source_url) || filled($this->source_name)
            ? [['url' => $this->source_url, 'label' => $this->source_name]]
            : [];
    }

    public function preferenceLabels(): array
    {
        $labels = [];
        foreach (self::preferenceGroups() as $key => $group) {
            if (array_key_exists($key, $this->article_preferences ?? [])) {
                $labels[$group['label']] = array_values(array_intersect_key($group['options'], array_flip($this->article_preferences[$key])));
            }
        }

        return $labels;
    }

    protected $fillable = [
        'title',
        'summary',
        'body',
        'category',
        'target_preference',
        'takeaways',
        'practical_example',
        'source_name',
        'source_url',
        'reviewed_at',
        'article_preferences',
        'references',
        'youtube_urls',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'reviewed_at' => 'date',
            'takeaways' => 'array',
            'article_preferences' => 'array',
            'references' => 'array',
            'youtube_urls' => 'array',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at');
    }

    public function scopeForPreference(
        Builder $query,
        string $category,
        ?string $preference,
    ): Builder {
        return $query
            ->where('category', $category)
            ->where(function (Builder $query) use ($preference): void {
                $query->whereNull('target_preference');

                if ($preference !== null) {
                    $query->orWhere('target_preference', $preference);
                }
            });
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    public function targetPreferenceLabel(): string
    {
        if ($this->target_preference === null) {
            return 'All preferences';
        }

        return Str::of($this->target_preference)->replace('_', ' ')->title()->toString();
    }

    public function estimatedReadingMinutes(): int
    {
        return max(1, (int) ceil(str_word_count(strip_tags($this->body)) / 200));
    }

    public function youtubeVideoId(string $url): ?string
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $scheme = strtolower($parts['scheme'] ?? '');
        $path = trim($parts['path'] ?? '', '/');
        if ($host === 'youtu.be') {
            $videoId = $path;
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            if ($path === 'watch') {
                parse_str($parts['query'] ?? '', $query);
                $videoId = $query['v'] ?? '';
            } elseif (preg_match('~^(?:embed|shorts)/([A-Za-z0-9_-]{11})$~', $path, $matches)) {
                $videoId = $matches[1];
            } else {
                $videoId = '';
            }
        } else {
            $videoId = '';
        }

        return in_array($scheme, ['http', 'https'], true)
            && is_string($videoId)
            && preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId) === 1
            ? $videoId
            : null;
    }
}
