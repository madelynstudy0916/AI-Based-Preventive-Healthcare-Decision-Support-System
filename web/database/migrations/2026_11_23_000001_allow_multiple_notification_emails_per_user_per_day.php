<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SHARED_SLOT_INDEX = 'notification_delivery_email_day_unique';

    private const DELIVERY_DATE_INDEX = 'notification_delivery_user_email_date_index';

    public function up(): void
    {
        Schema::table('notification_deliveries', function (Blueprint $table): void {
            $table->dropUnique(self::SHARED_SLOT_INDEX);
            $table->index(['user_id', 'email_slot_date'], self::DELIVERY_DATE_INDEX);
        });
    }

    public function down(): void
    {
        $hasDuplicateSlots = DB::table('notification_deliveries')
            ->whereNotNull('email_slot_date')
            ->select('user_id', 'email_slot_date')
            ->groupBy('user_id', 'email_slot_date')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicateSlots) {
            throw new RuntimeException('Cannot restore the shared daily email slot while distinct notification events share a date.');
        }

        Schema::table('notification_deliveries', function (Blueprint $table): void {
            $table->dropIndex(self::DELIVERY_DATE_INDEX);
            $table->unique(['user_id', 'email_slot_date'], self::SHARED_SLOT_INDEX);
        });
    }
};
