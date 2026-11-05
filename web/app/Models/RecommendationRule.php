<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecommendationRule extends Model
{
    protected $fillable = [
        'name',
        'category',
        'conditions',
        'recommendation_text',
        'priority',
        'is_active',
        'education_article_id',
    ];

    protected function casts(): array
    {
        return [
            'conditions' => 'array',
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function educationArticle(): BelongsTo
    {
        return $this->belongsTo(EducationalArticle::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RecommendationItem::class);
    }
}
