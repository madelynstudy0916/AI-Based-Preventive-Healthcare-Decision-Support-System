<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('health_records', function (Blueprint $table) {
            $table->string('assessment_type', 24)->nullable();
        });
        Schema::table('prediction_results', function (Blueprint $table) {
            $table->string('dataset_name')->nullable();
            $table->string('dataset_identifier', 80)->nullable();
            $table->string('artifact_id', 64)->nullable();
            $table->double('model_score')->nullable();
            $table->double('classification_threshold')->nullable();
            $table->text('input_snapshot')->nullable();
            $table->text('feature_snapshot')->nullable();
            $table->text('explanation')->nullable();
            $table->uuid('assessment_token')->nullable()->unique();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('prediction_results')->whereNotNull('assessment_token')->exists()) {
            throw new RuntimeException('CDC assessments exist. Use a forward migration to preserve their encrypted snapshots and provenance.');
        }
        Schema::table('prediction_results', function (Blueprint $table) {
            $table->dropUnique(['assessment_token']);
            $table->dropColumn(['dataset_name', 'dataset_identifier', 'artifact_id', 'model_score', 'classification_threshold', 'input_snapshot', 'feature_snapshot', 'explanation', 'assessment_token']);
        });
        Schema::table('health_records', function (Blueprint $table) {
            $table->dropColumn('assessment_type');
        });
    }
};
