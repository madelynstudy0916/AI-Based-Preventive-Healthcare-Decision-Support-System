<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationDelivery extends Model
{
    public const MAX_EMAIL_ATTEMPTS = 3;

    public const EMAIL_LIFETIME_HOURS = 24;

    public const RESERVATION_MINUTES = 15;

    protected $fillable = [
        'user_id', 'type', 'deduplication_key', 'source_type', 'source_id',
        'in_app_notification_id', 'in_app_state', 'in_app_created_at',
        'email_state', 'email_attempts', 'email_last_attempt_at', 'next_attempt_at',
        'email_sent_at', 'email_failed_at', 'failure_code', 'email_slot_date',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'source_id' => 'integer',
            'in_app_notification_id' => 'integer',
            'email_attempts' => 'integer',
            'in_app_created_at' => 'datetime',
            'email_last_attempt_at' => 'datetime',
            'next_attempt_at' => 'datetime',
            'email_sent_at' => 'datetime',
            'email_failed_at' => 'datetime',
            'email_slot_date' => 'date:Y-m-d',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inAppNotification(): BelongsTo
    {
        return $this->belongsTo(InAppNotification::class);
    }

    public function inAppKey(): string
    {
        return 'routine:'.$this->type.':'.hash('sha256', $this->deduplication_key);
    }

    public function canAttemptEmail(CarbonInterface $at): bool
    {
        return in_array($this->email_state, ['pending', 'retryable'], true)
            && $this->email_attempts < self::MAX_EMAIL_ATTEMPTS
            && ($this->next_attempt_at === null || $this->next_attempt_at->lte($at));
    }
}
