<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('article_reading_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('educational_article_id')->constrained()->cascadeOnDelete();
            $table->date('week_started_on');
            $table->timestamp('completed_at');
            $table->timestamps();
            $table->unique(['user_id', 'educational_article_id', 'week_started_on'], 'article_reading_week_unique');
            $table->index(['user_id', 'completed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('article_reading_activities');
    }
};
