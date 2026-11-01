<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PredictionResult extends Model
{
    protected $fillable = [
        'health_record_id',
        'assessment_date',
        'model_name',
        'model_version',
        'predicted_outcome',
        'probability_of_outcome_1',
    ];

    protected function casts(): array
    {
        return [
            'assessment_date' => 'datetime',
            'predicted_outcome' => 'integer',
            'probability_of_outcome_1' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function healthRecord(): BelongsTo
    {
        return $this->belongsTo(HealthRecord::class);
    }

    public function recommendations(): HasMany
    {
        return $this->hasMany(Recommendation::class);
    }

    public function hasTestOrDemoVersion(): bool
    {
        return preg_match('/(^|[-_.])(test|demo)([-_.]|$)/i', $this->model_version) === 1;
    }
}
