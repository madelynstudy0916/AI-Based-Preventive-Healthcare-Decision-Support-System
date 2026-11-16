<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('health_reports', function (Blueprint $table) {
            $table->string('report_type')->nullable();
            $table->dropUnique('health_reports_user_id_start_date_end_date_unique');
            $table->unique(
                ['user_id', 'start_date', 'end_date', 'report_type'],
                'health_reports_user_period_type_unique',
            );
        });

        // PostgreSQL and SQLite both allow partial indexes. This preserves a
        // single legacy NULL-type report per user and period.
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX health_reports_user_period_legacy_unique
            ON health_reports (user_id, start_date, end_date)
            WHERE report_type IS NULL
        SQL);
    }

    public function down(): void
    {
        if (DB::table('health_reports')->whereNotNull('report_type')->exists()) {
            throw new RuntimeException(
                'Cannot roll back report types while typed reports exist; preserve their type information first.'
            );
        }

        $hasDuplicatePeriods = DB::table('health_reports')
            ->select('user_id', 'start_date', 'end_date')
            ->groupBy('user_id', 'start_date', 'end_date')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicatePeriods) {
            throw new RuntimeException(
                'Cannot restore the original period constraint while duplicate report periods exist.'
            );
        }

        DB::statement('DROP INDEX IF EXISTS health_reports_user_period_legacy_unique');

        Schema::table('health_reports', function (Blueprint $table) {
            $table->dropUnique('health_reports_user_period_type_unique');
            $table->dropColumn('report_type');
            $table->unique(
                ['user_id', 'start_date', 'end_date'],
                'health_reports_user_id_start_date_end_date_unique',
            );
        });
    }
};
