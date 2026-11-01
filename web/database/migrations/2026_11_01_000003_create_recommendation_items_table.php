<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recommendation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recommendation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recommendation_rule_id')
                ->nullable()
                ->constrained('recommendation_rules')
                ->nullOnDelete();
            $table->string('category', 64);
            $table->string('title');
            $table->text('recommendation_text');
            $table->text('explanation');
            $table->foreignId('education_article_id')
                ->nullable()
                ->constrained('educational_articles')
                ->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['recommendation_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recommendation_items');
    }
};
