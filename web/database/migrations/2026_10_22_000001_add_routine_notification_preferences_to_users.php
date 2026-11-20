<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('daily_activity_reminders_enabled')
                ->default(false);

            $table->time('daily_activity_reminder_time')
                ->nullable();

            $table->timestamp('daily_activity_reminders_enabled_at')
                ->nullable();

            $table->boolean('monthly_summaries_enabled')
                ->default(false);

            $table->timestamp('monthly_summaries_enabled_at')
                ->nullable();

            $table->boolean('education_notifications_enabled')
                ->default(false);

            $table->timestamp('education_notifications_enabled_at')
                ->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'daily_activity_reminders_enabled',
                'daily_activity_reminder_time',
                'daily_activity_reminders_enabled_at',
                'monthly_summaries_enabled',
                'monthly_summaries_enabled_at',
                'education_notifications_enabled',
                'education_notifications_enabled_at',
            ]);
        });
    }
};
