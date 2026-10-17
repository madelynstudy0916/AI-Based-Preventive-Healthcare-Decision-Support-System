<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('educational_articles', function (Blueprint $table) {
            $table->json('takeaways')->nullable();
            $table->text('practical_example')->nullable();
            $table->string('source_name', 180)->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->date('reviewed_at')->nullable();
            $table->string('cover_image_path')->nullable();
            $table->string('cover_image_alt', 250)->nullable();
            $table->json('supporting_images')->nullable();
            $table->json('youtube_urls')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('educational_articles', function (Blueprint $table) {
            $table->dropColumn([
                'takeaways',
                'practical_example',
                'source_name',
                'source_url',
                'reviewed_at',
                'cover_image_path',
                'cover_image_alt',
                'supporting_images',
                'youtube_urls',
            ]);
        });
    }
};
