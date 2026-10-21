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
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('health_update_reminder_interval_days')
                ->default(30)
                ->after('health_update_reminders_enabled');
        });

        Schema::table('health_records', function (Blueprint $table) {
            $table->timestamp('health_information_submitted_at')
                ->nullable()
                ->after('created_at');
            $table->decimal('pregnancies', 12, 4)->nullable()->change();
            $table->decimal('glucose', 12, 4)->nullable()->change();
            $table->decimal('blood_pressure', 12, 4)->nullable()->change();
            $table->decimal('skin_thickness', 12, 4)->nullable()->change();
            $table->decimal('insulin', 12, 4)->nullable()->change();
            $table->decimal('bmi', 12, 4)->nullable()->change();
            $table->decimal('diabetes_pedigree_function', 12, 4)->nullable()->change();
            $table->decimal('age', 12, 4)->nullable()->change();
        });

        DB::table('health_records')
            ->whereNull('health_information_submitted_at')
            ->update([
                'health_information_submitted_at' => new Expression('COALESCE(created_at, assessment_date)'),
            ]);

        Schema::create('health_update_reminder_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('health_record_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('interval_days');
            $table->unsignedInteger('cycle_number');
            $table->timestamp('in_app_created_at')->nullable();
            $table->unsignedInteger('email_attempts')->default(0);
            $table->timestamp('email_last_attempt_at')->nullable();
            $table->timestamp('email_failed_at')->nullable();
            $table->string('email_last_error', 500)->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['user_id', 'health_record_id', 'interval_days', 'cycle_number'],
                'health_update_reminder_delivery_cycle_unique',
            );
            $table->index(['user_id', 'email_sent_at']);
        });
    }

    public function down(): void
    {
        $hasPartialRecords = DB::table('health_records')
            ->where(function ($query): void {
                foreach ([
                    'pregnancies',
                    'glucose',
                    'blood_pressure',
                    'skin_thickness',
                    'insulin',
                    'bmi',
                    'diabetes_pedigree_function',
                    'age',
                ] as $column) {
                    $query->orWhereNull($column);
                }
            })
            ->exists();

        if ($hasPartialRecords) {
            throw new RuntimeException(
                'Cannot reverse the health-record nullability change while records have missing values.'
            );
        }

        Schema::dropIfExists('health_update_reminder_deliveries');

        Schema::table('health_records', function (Blueprint $table) {
            $table->decimal('pregnancies', 12, 4)->nullable(false)->change();
            $table->decimal('glucose', 12, 4)->nullable(false)->change();
            $table->decimal('blood_pressure', 12, 4)->nullable(false)->change();
            $table->decimal('skin_thickness', 12, 4)->nullable(false)->change();
            $table->decimal('insulin', 12, 4)->nullable(false)->change();
            $table->decimal('bmi', 12, 4)->nullable(false)->change();
            $table->decimal('diabetes_pedigree_function', 12, 4)->nullable(false)->change();
            $table->decimal('age', 12, 4)->nullable(false)->change();
            $table->dropColumn('health_information_submitted_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('health_update_reminder_interval_days');
        });
    }
};
