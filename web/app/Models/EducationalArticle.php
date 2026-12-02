<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class EducationalArticle extends Model
{
    use SoftDeletes;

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

    /** @return array{main_categories: list<string>, mappings: list<array{category: string, values: list<string>}>} */
    public function listingPreferenceMetadata(): array
    {
        $preferences = is_array($this->article_preferences) ? $this->article_preferences : [];
        $groups = self::preferenceGroups();
        $mainCategories = [];
        $mappings = [];

        foreach ($groups as $key => $group) {
            if (! array_key_exists($key, $preferences) || ! is_array($preferences[$key])) {
                continue;
            }

            $mainCategories[] = $group['label'];
            $selected = array_filter($preferences[$key], fn ($value): bool => is_string($value));
            $values = array_intersect_key($group['options'], array_flip($selected));
            $mappings[] = ['category' => $group['label'], 'values' => array_values($values)];
        }

        $legacyGroup = match ($this->category) {
            'activity' => 'movement_interest',
            'diet' => 'food_pattern',
            default => null,
        };

        // A configured new preference group takes precedence over its legacy fallback.
        if (isset(self::CATEGORIES[$this->category]) && ($legacyGroup === null || ! array_key_exists($legacyGroup, $preferences))) {
            $mainCategories[] = self::CATEGORIES[$this->category];
            $options = self::preferenceOptionsForCategory($this->category);
            $target = $this->target_preference;
            if ($target === null) {
                $values = ['All preferences'];
            } elseif (is_string($target) && isset($options[$target])) {
                $values = [$options[$target]];
            } else {
                $values = [];
            }
            $mappings[] = ['category' => $legacyGroup === null ? self::CATEGORIES[$this->category] : $groups[$legacyGroup]['label'], 'values' => $values];
        }

        return [
            'main_categories' => array_values(array_unique($mainCategories)),
            'mappings' => $mappings,
        ];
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
        'youtube_titles',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'scheduled_at' => 'datetime',
            'reviewed_at' => 'date',
            'takeaways' => 'array',
            'article_preferences' => 'array',
            'references' => 'array',
            'youtube_urls' => 'array',
            'youtube_titles' => 'array',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at');
    }

    public function scopeScheduled(Builder $query): Builder
    {
        return $query->whereNull('published_at')->whereNotNull('scheduled_at');
    }

    public function scopeRelatedTo(Builder $query, self $article): Builder
    {
        $predicates = [];
        $bindings = [];
        foreach ($article->classificationEntries() as $entry) {
            $match = self::classificationMatch($entry['group'], $entry['value'])->getQuery();
            // Let the connection grammar compile portable JSON containment SQL;
            // all saved classification values remain bound parameters.
            $predicates[] = substr($match->getGrammar()->compileWheres($match), 6);
            $bindings = array_merge($bindings, $match->getBindings());
        }

        if ($predicates === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->published()
            ->whereKeyNot($article->getKey())
            ->whereRaw('('.implode(' OR ', $predicates).')', $bindings)
            ->orderByRaw(implode(' + ', array_map(fn ($predicate) => '(CASE WHEN '.$predicate.' THEN 1 ELSE 0 END)', $predicates)).' DESC', $bindings)
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    /** @return list<array{group: string, value: ?string, label: string}> */
    public function classificationEntries(): array
    {
        $entries = [];
        $preferences = $this->article_preferences ?? [];
        foreach (self::preferenceGroups() as $key => $group) {
            if (! array_key_exists($key, $preferences) || ! is_array($preferences[$key])) {
                continue;
            }
            if ($preferences[$key] === []) {
                $entries[] = ['group' => $key, 'value' => null, 'label' => $group['label']];
            }
            foreach (array_unique($preferences[$key]) as $value) {
                if (is_string($value) && isset($group['options'][$value])) {
                    $entries[] = ['group' => $key, 'value' => $value, 'label' => $group['label'].': '.$group['options'][$value]];
                }
            }
        }

        $legacyGroup = match ($this->category) {
            'diet' => 'food_pattern', 'activity' => 'movement_interest', default => null,
        };
        if ($legacyGroup !== null && ! array_key_exists($legacyGroup, $preferences)) {
            $options = self::preferenceGroups()[$legacyGroup]['options'];
            if ($this->target_preference === null || isset($options[$this->target_preference])) {
                $entries[] = ['group' => $legacyGroup, 'value' => $this->target_preference,
                    'label' => $this->target_preference === null ? self::CATEGORIES[$this->category] : self::preferenceGroups()[$legacyGroup]['label'].': '.$options[$this->target_preference]];
            }
        }

        return $entries;
    }

    private static function classificationMatch(string $group, ?string $value): Builder
    {
        $legacyCategory = match ($group) {
            'food_pattern' => 'diet', 'movement_interest' => 'activity', default => null,
        };

        return self::query()->where(function (Builder $match) use ($group, $value, $legacyCategory): void {
            $match->where(function (Builder $modern) use ($group, $value): void {
                $modern->whereJsonContainsKey('article_preferences->'.$group);
                if ($value !== null) {
                    $modern->whereJsonContains('article_preferences->'.$group, $value);
                }
            });
            if ($legacyCategory !== null) {
                $match->orWhere(function (Builder $legacy) use ($legacyCategory, $group, $value): void {
                    $legacy->where('category', $legacyCategory)
                        ->where(fn (Builder $missing) => $missing->whereNull('article_preferences')->orWhereJsonDoesntContainKey('article_preferences->'.$group));
                    if ($value !== null) {
                        $legacy->where('target_preference', $value);
                    }
                });
            }
        });
    }

    /** @return list<string> Labels for the saved classifications that caused this match. */
    public function sharedClassificationLabels(self $other): array
    {
        $labels = [];
        foreach ($this->classificationEntries() as $entry) {
            foreach ($other->classificationEntries() as $candidate) {
                if ($entry['group'] === $candidate['group'] && ($entry['value'] === null || $entry['value'] === $candidate['value'])) {
                    $labels[] = $candidate['label'];
                }
            }
        }

        return array_values(array_unique($labels));
    }

    /** @return list<string> Plain-text paragraphs, never interpreted as HTML or Markdown. */
    public function textParagraphs(?string $text): array
    {
        return preg_split('/\R[\t ]*\R(?:[\t ]*\R)*/u', $text ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** @return array<string, string> Non-empty reading sections in their existing display order. */
    public function readingSections(): array
    {
        return array_filter([
            'body' => filled($this->body) ? 'Article content' : null,
            'takeaways' => collect($this->takeaways ?? [])->contains(fn ($value) => filled($value)) ? 'Key takeaways' : null,
            'example' => filled($this->practical_example) ? 'A practical everyday example' : null,
            'videos' => collect($this->youtube_urls ?? [])->contains(fn ($url) => is_string($url) && $this->youtubeVideoId($url) !== null) ? 'Related videos' : null,
            'references' => collect($this->referenceEntries())->contains(function ($entry): bool {
                $url = $entry['url'] ?? '';

                return filled($entry['label'] ?? null) || (is_string($url) && filter_var($url, FILTER_VALIDATE_URL)
                    && in_array(strtolower(parse_url($url, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true));
            }) ? 'References' : null,
        ], fn ($title) => $title !== null);
    }

    public function scopeForPreference(
        Builder $query,
        string $category,
        ?string $preference,
    ): Builder {
        $preferenceGroup = match ($category) {
            'activity' => 'movement_interest',
            'diet' => 'food_pattern',
            default => null,
        };

        return $query->where(function (Builder $query) use ($category, $preference, $preferenceGroup): void {
            $query->where(function (Builder $legacyQuery) use ($category, $preference, $preferenceGroup): void {
                $legacyQuery->where('category', $category);

                if ($preferenceGroup !== null) {
                    // A configured new tag is authoritative for its group. Only
                    // articles without that group fall back to legacy fields.
                    $legacyQuery->where(function (Builder $metadataQuery) use ($preferenceGroup): void {
                        $metadataQuery
                            ->whereNull('article_preferences')
                            ->orWhereJsonDoesntContainKey('article_preferences->'.$preferenceGroup);
                    });
                }

                $legacyQuery->where(function (Builder $targetQuery) use ($preference): void {
                    $targetQuery->whereNull('target_preference');

                    if ($preference !== null) {
                        $targetQuery->orWhere('target_preference', $preference);
                    }
                });
            });

            if ($preferenceGroup !== null && $preference !== null) {
                // JSON arrays may contain several preferences; JSON containment
                // matches any article that explicitly includes the saved value.
                $query->orWhereJsonContains('article_preferences->'.$preferenceGroup, $preference);
            }
        });
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    public function isScheduled(): bool
    {
        return $this->published_at === null && $this->scheduled_at !== null;
    }

    public function setTitleAttribute(?string $value): void
    {
        $this->attributes['title'] = trim($value ?? '');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(EducationalArticleReview::class);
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
