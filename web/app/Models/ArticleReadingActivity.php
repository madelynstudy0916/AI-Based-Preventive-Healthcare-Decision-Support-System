<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArticleReadingActivity extends Model
{
    protected $fillable = ['user_id', 'educational_article_id', 'week_started_on', 'completed_at'];

    protected function casts(): array
    {
        // Keep the calendar-week identity as a date-only string on every driver.
        return ['completed_at' => 'datetime'];
    }
}
