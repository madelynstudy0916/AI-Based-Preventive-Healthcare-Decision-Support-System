<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HealthReport extends Model
{
    protected $fillable = [
        'start_date',
        'end_date',
        'report_type',
        'generated_at',
        'report_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'generated_at' => 'datetime',
            'report_snapshot' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
