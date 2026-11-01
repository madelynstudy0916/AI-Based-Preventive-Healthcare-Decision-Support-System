<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecommendationItem extends Model
{
    protected $fillable = [
        'recommendation_id',
        'recommendation_rule_id',
        'category',
        'title',
        'recommendation_text',
        'explanation',
        'education_article_id',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function recommendation(): BelongsTo
    {
        return $this->belongsTo(Recommendation::class);
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(RecommendationRule::class, 'recommendation_rule_id');
    }

    public function educationArticle(): BelongsTo
    {
        return $this->belongsTo(EducationalArticle::class);
    }
}
