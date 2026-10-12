<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('health_records', function (Blueprint $table) {
            $table->timestamp('measured_at')->nullable()->index();
        });

        DB::table('health_records')
            ->whereNull('measured_at')
            ->update(['measured_at' => new Expression('COALESCE(created_at, assessment_date)')]);
    }

    public function down(): void
    {
        Schema::table('health_records', function (Blueprint $table) {
            $table->dropColumn('measured_at');
        });
    }
};
