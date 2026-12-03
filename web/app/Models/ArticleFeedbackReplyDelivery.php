<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArticleFeedbackReplyDelivery extends Model
{
    public const MAX_EMAIL_ATTEMPTS = 3;

    public const EMAIL_LIFETIME_HOURS = 24;

    public const RESERVATION_MINUTES = 15;

    protected $fillable = [
        'review_id',
        'user_id',
        'email_state',
        'email_attempts',
        'email_last_attempt_at',
        'next_attempt_at',
        'email_sent_at',
        'email_failed_at',
        'failure_code',
    ];

    protected function casts(): array
    {
        return [
            'review_id' => 'integer',
            'user_id' => 'integer',
            'email_attempts' => 'integer',
            'email_last_attempt_at' => 'datetime',
            'next_attempt_at' => 'datetime',
            'email_sent_at' => 'datetime',
            'email_failed_at' => 'datetime',
        ];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(EducationalArticleReview::class, 'review_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
