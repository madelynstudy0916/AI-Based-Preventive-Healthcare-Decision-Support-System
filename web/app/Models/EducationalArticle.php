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

    protected $fillable = [
        'title',
        'summary',
        'body',
        'category',
        'target_preference',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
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
}
