<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('health_goal', 64)->nullable();
            $table->json('dietary_restrictions')->nullable();
            $table->string('exercise_ability', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'health_goal',
                'dietary_restrictions',
                'exercise_ability',
            ]);
        });
    }
};
