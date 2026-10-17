<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('educational_articles', function (Blueprint $table) {
            $table->string('cover_image_public_id')->nullable()->after('cover_image_path');
        });
    }

    public function down(): void
    {
        Schema::table('educational_articles', function (Blueprint $table) {
            $table->dropColumn('cover_image_public_id');
        });
    }
};
