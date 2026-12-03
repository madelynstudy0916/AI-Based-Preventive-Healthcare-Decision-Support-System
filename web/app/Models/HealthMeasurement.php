<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HealthMeasurement extends Model
{
    public const TYPES = [
        'blood_glucose',
        'blood_pressure',
        'weight',
        'heart_rate',
    ];

    public const LABELS = [
        'blood_glucose' => 'Blood glucose',
        'blood_pressure' => 'Blood pressure',
        'weight' => 'Weight',
        'heart_rate' => 'Heart rate',
        'oxygen_saturation' => 'Oxygen saturation', // Historical display only; not a recordable type.
    ];

    public const UNITS = [
        'blood_glucose' => 'mmol/L',
        'blood_pressure' => 'mmHg',
        'weight' => 'kg',
        'heart_rate' => 'bpm',
        'oxygen_saturation' => '%',
    ];

    public const GLUCOSE_CONTEXTS = [
        'fasting' => 'Fasting',
        'before_meal' => 'Before meal',
        'after_meal' => '1–2 hours after meal',
        'bedtime' => 'Bedtime',
        'random' => 'Random / Other',
        'other' => 'Other',
    ];

    public const MEAL_CONTEXTS = [
        'breakfast' => 'Breakfast',
        'lunch' => 'Lunch',
        'dinner' => 'Dinner',
        'other' => 'Other',
    ];

    public const ACTIVITY_CONTEXTS = [
        'resting' => 'Resting',
        'after_activity' => 'After activity',
        'other' => 'Other',
    ];

    protected $fillable = [
        'measurement_type',
        'value_primary',
        'value_secondary',
        'unit',
        'measurement_context',
        'meal_context',
        'measured_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'value_primary' => 'decimal:2',
            'value_secondary' => 'decimal:2',
            'measured_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->measurement_type] ?? 'Health measurement';
    }

    public function displayValue(): string
    {
        return $this->measurement_type === 'blood_pressure'
            ? "{$this->value_primary} / {$this->value_secondary}"
            : (string) $this->value_primary;
    }
}
