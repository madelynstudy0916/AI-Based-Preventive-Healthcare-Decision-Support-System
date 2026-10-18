<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'food_pattern', 'movement_interest', 'health_update_reminders_enabled'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    public const DEMO_ACCOUNT_EMAIL = 'test@example.com';

    public const FOOD_PATTERNS = [
        'no_preference' => 'No preference',
        'plant_forward' => 'Plant-forward',
        'vegetarian' => 'Vegetarian',
        'vegan' => 'Vegan',
        'pescatarian' => 'Pescatarian',
    ];

    public const MOVEMENT_INTERESTS = [
        'no_preference' => 'No preference',
        'walking' => 'Walking',
        'cycling' => 'Cycling',
        'swimming' => 'Swimming',
        'dancing' => 'Dancing',
        'gardening' => 'Gardening',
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
            'food_pattern' => 'string',
            'movement_interest' => 'string',
            'health_update_reminders_enabled' => 'boolean',
        ];
    }

    public function healthRecords(): HasMany
    {
        return $this->hasMany(HealthRecord::class);
    }

    public function predictionResults(): HasMany
    {
        return $this->hasMany(PredictionResult::class);
    }

    public function inAppNotifications(): HasMany
    {
        return $this->hasMany(InAppNotification::class);
    }
}
