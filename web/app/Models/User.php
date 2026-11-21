<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use RuntimeException;

#[Fillable([
    'name',
    'email',
    'password',
    'is_active',
    'health_goal',
    'food_pattern',
    'dietary_restrictions',
    'dietary_restriction_other',
    'movement_interest',
    'exercise_ability',
    'health_update_reminders_enabled',
    'health_update_reminder_interval_days',
    'daily_activity_reminders_enabled',
    'daily_activity_reminder_time',
    'monthly_summaries_enabled',
    'education_notifications_enabled',
    'assessment_followups_enabled',
    'theme_preference',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    public const ROLE_USER = 'user';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const HEALTH_UPDATE_REMINDER_INTERVALS = [7, 14, 30];

    public const DEMO_ACCOUNT_EMAIL = 'test@example.com';

    public const THEME_PREFERENCES = ['light', 'dark'];

    public const DEFAULT_THEME_PREFERENCE = 'light';

    public const FOOD_PATTERNS = [
        'no_preference' => 'No preference',
        'plant_forward' => 'Plant-forward',
        'vegetarian' => 'Vegetarian',
        'vegan' => 'Vegan',
        'pescatarian' => 'Pescatarian',
    ];

    public const HEALTH_GOALS = [
        'no_preference' => 'No preference',
        'maintain_general_health' => 'Maintain general health',
        'improve_eating_habits' => 'Improve eating habits',
        'increase_physical_activity' => 'Increase physical activity',
        'weight_management' => 'Weight management',
    ];

    public const DIETARY_RESTRICTIONS = [
        'none' => 'None',
        'lactose_free' => 'Lactose-free',
        'gluten_free' => 'Gluten-free',
        'nut_avoidance' => 'Nut avoidance',
        'seafood_avoidance' => 'Seafood avoidance',
        'other' => 'Other',
    ];

    public const MOVEMENT_INTERESTS = [
        'no_preference' => 'No preference',
        'walking' => 'Walking',
        'cycling' => 'Cycling',
        'swimming' => 'Swimming',
        'dancing' => 'Dancing',
        'gardening' => 'Gardening',
    ];

    public const EXERCISE_ABILITIES = [
        'no_preference' => 'No preference',
        'light_activity_only' => 'Light activity only',
        'moderate_activity' => 'Moderate activity',
        'comfortable_with_more_active_exercise' => 'Comfortable with more active exercise',
    ];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'health_goal' => 'string',
            'food_pattern' => 'string',
            'dietary_restrictions' => 'array',
            'dietary_restriction_other' => 'string',
            'movement_interest' => 'string',
            'exercise_ability' => 'string',
            'health_update_reminders_enabled' => 'boolean',
            'health_update_reminder_interval_days' => 'integer',
            'daily_activity_reminders_enabled' => 'boolean',
            'daily_activity_reminders_enabled_at' => 'datetime',
            'daily_activity_reminder_time' => 'string',
            'monthly_summaries_enabled' => 'boolean',
            'monthly_summaries_enabled_at' => 'datetime',
            'education_notifications_enabled' => 'boolean',
            'education_notifications_enabled_at' => 'datetime',
            'assessment_followups_enabled' => 'boolean',
            'assessment_followups_enabled_at' => 'datetime',
            'theme_preference' => 'string',
            'is_active' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, [self::ROLE_ADMIN, self::ROLE_SUPER_ADMIN], true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    protected function dailyActivityReminderTime(): Attribute
    {
        // PostgreSQL TIME is a local wall-clock value, not a timezone-aware date.
        return Attribute::make(
            get: static fn (?string $value): ?string => $value === null ? null : substr($value, 0, 5),
            set: static fn (?string $value): ?string => $value !== null && strlen($value) === 5
                ? $value.':00'
                : $value,
        );
    }

    public function sendEmailVerificationNotification(): void
    {
        if (! app()->environment('testing') && in_array(config('mail.default'), ['log', 'array'], true)) {
            throw new RuntimeException('The configured mailer does not deliver email. Configure SMTP or another delivery transport.');
        }

        $this->notify(new VerifyEmail);
    }

    public function healthRecords(): HasMany
    {
        return $this->hasMany(HealthRecord::class);
    }

    public function healthMeasurements(): HasMany
    {
        return $this->hasMany(HealthMeasurement::class);
    }

    public function predictionResults(): HasMany
    {
        return $this->hasMany(PredictionResult::class);
    }

    public function healthReports(): HasMany
    {
        return $this->hasMany(HealthReport::class);
    }

    public function recommendations(): HasMany
    {
        return $this->hasMany(Recommendation::class);
    }

    public function inAppNotifications(): HasMany
    {
        return $this->hasMany(InAppNotification::class);
    }

    public function educationalArticleReviews(): HasMany
    {
        return $this->hasMany(EducationalArticleReview::class);
    }
}
