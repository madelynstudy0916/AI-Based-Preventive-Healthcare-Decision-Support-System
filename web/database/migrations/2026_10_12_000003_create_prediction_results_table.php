<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prediction_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('health_record_id')->constrained()->cascadeOnDelete();
            $table->timestamp('assessment_date')->index();
            $table->string('model_name');
            $table->string('model_version');
            $table->unsignedTinyInteger('predicted_outcome');
            $table->decimal('probability_of_outcome_1', 7, 6);
            $table->timestamps();

            $table->index(['user_id', 'assessment_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prediction_results');
    }
};
