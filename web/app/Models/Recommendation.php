<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Recommendation extends Model
{
    protected $fillable = [
        'user_id',
        'prediction_result_id',
        'generated_at',
        'preferences_snapshot',
        'rules_version',
        'input_fingerprint',
    ];

    protected function casts(): array
    {
        return [
            'generated_at' => 'datetime',
            'preferences_snapshot' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function predictionResult(): BelongsTo
    {
        return $this->belongsTo(PredictionResult::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RecommendationItem::class)->orderBy('sort_order');
    }
}
