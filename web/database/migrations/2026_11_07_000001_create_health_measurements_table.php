<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('health_measurements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('measurement_type', 32);
            $table->decimal('value_primary', 12, 4);
            $table->decimal('value_secondary', 12, 4)->nullable();
            $table->string('unit', 16);
            $table->string('measurement_context', 32)->nullable();
            $table->string('meal_context', 32)->nullable();
            $table->timestamp('measured_at');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index('measurement_type');
            $table->index('measured_at');
            $table->index(['user_id', 'measurement_type', 'measured_at'], 'health_measurements_user_type_measured_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('health_measurements');
    }
};
