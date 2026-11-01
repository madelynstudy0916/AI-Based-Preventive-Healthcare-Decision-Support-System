<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recommendations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prediction_result_id')->constrained()->cascadeOnDelete();
            $table->timestamp('generated_at')->index();
            $table->json('preferences_snapshot');
            $table->string('rules_version', 64);
            $table->string('input_fingerprint', 64);
            $table->timestamps();

            $table->unique(['user_id', 'prediction_result_id', 'input_fingerprint'], 'recommendations_input_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recommendations');
    }
};
