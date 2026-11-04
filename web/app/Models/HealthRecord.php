<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HealthRecord extends Model
{
    protected $fillable = [
        'assessment_type',
        'assessment_date',
        'measured_at',
        'health_information_submitted_at',
        'pregnancies',
        'glucose',
        'blood_pressure',
        'skin_thickness',
        'insulin',
        'bmi',
        'diabetes_pedigree_function',
        'age',
    ];

    protected function casts(): array
    {
        return [
            'assessment_date' => 'datetime',
            'measured_at' => 'datetime',
            'health_information_submitted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isCdc(): bool
    {
        return $this->assessment_type === 'cdc';
    }

    public function predictionResults(): HasMany
    {
        return $this->hasMany(PredictionResult::class);
    }
}
