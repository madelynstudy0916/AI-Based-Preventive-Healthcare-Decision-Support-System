<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('educational_articles', function (Blueprint $table) {
            $table->json('article_preferences')->nullable();
            $table->json('references')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('educational_articles', function (Blueprint $table) {
            $table->dropColumn(['article_preferences', 'references']);
        });
    }
};
