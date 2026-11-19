<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EducationalArticleReview extends Model
{
    protected $fillable = [
        'educational_article_id',
        'user_id',
        'rating',
        'feedback_text',
        'reviewed_at',
        'admin_response',
        'admin_replied_by',
        'admin_replied_at',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'reviewed_at' => 'datetime',
            'admin_replied_by' => 'integer',
            'admin_replied_at' => 'datetime',
        ];
    }

    public function educationalArticle(): BelongsTo
    {
        return $this->belongsTo(EducationalArticle::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function adminReplier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_replied_by');
    }
}
