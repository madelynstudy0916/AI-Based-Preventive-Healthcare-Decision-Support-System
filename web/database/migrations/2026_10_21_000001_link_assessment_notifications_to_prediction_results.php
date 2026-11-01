<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('in_app_notifications', function (Blueprint $table) {
            $table->foreignId('prediction_result_id')
                ->nullable()
                ->after('health_record_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->unique('prediction_result_id');
        });
    }

    public function down(): void
    {
        Schema::table('in_app_notifications', function (Blueprint $table) {
            $table->dropUnique(['prediction_result_id']);
            $table->dropConstrainedForeignId('prediction_result_id');
        });
    }
};
