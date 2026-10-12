<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('health_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('assessment_date')->index();
            $table->decimal('pregnancies', 12, 4);
            $table->decimal('glucose', 12, 4);
            $table->decimal('blood_pressure', 12, 4);
            $table->decimal('skin_thickness', 12, 4);
            $table->decimal('insulin', 12, 4);
            $table->decimal('bmi', 12, 4);
            $table->decimal('diabetes_pedigree_function', 12, 4);
            $table->decimal('age', 12, 4);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('health_records');
    }
};
