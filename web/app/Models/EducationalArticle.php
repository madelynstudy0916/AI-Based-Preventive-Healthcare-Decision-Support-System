<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EducationalArticle extends Model
{
    public const CATEGORIES = [
        'diet' => 'Diet education',
        'activity' => 'Activity education',
    ];

    /** The same category-to-preference relationship used by the article editor. */
    public static function preferenceOptionsForCategory(?string $category): array
    {
        return match ($category) {
            'diet' => User::FOOD_PATTERNS,
            'activity' => User::MOVEMENT_INTERESTS,
            default => [],
        };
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
        'cover_image_path',
        'cover_image_public_id',
        'cover_image_alt',
        'supporting_images',
        'youtube_urls',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'reviewed_at' => 'date',
            'takeaways' => 'array',
            'supporting_images' => 'array',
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

    public function coverImageUrl(): ?string
    {
        return $this->cover_image_path === null
            ? null
            : $this->mediaUrl($this->cover_image_path);
    }

    /**
     * @param  array{path?: string, url?: string}|string  $image
     */
    public function supportingImageUrl(array|string $image): ?string
    {
        $path = is_array($image)
            ? ($image['url'] ?? $image['path'] ?? null)
            : $image;

        return is_string($path) && $path !== '' ? $this->mediaUrl($path) : null;
    }

    private function mediaUrl(string $path): string
    {
        return Str::startsWith($path, ['http://', 'https://'])
            ? $path
            : Storage::disk('public')->url($path);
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
            && preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId) === 1
            ? $videoId
            : null;
    }
}
