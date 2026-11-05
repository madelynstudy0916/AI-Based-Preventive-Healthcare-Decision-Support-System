<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recommendation_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category', 64);
            $table->json('conditions')->nullable();
            $table->text('recommendation_text');
            $table->unsignedInteger('priority')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('education_article_id')
                ->nullable()
                ->constrained('educational_articles')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['category', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recommendation_rules');
    }
};
