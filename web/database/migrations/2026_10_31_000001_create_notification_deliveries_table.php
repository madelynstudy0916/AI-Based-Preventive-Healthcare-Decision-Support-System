<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 48);
            $table->string('deduplication_key', 190);
            // Optional identifiers only; no medical payload or exception messages.
            $table->string('source_type', 32)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('in_app_notification_id')->nullable()->constrained()->nullOnDelete();
            $table->string('in_app_state', 16)->default('pending');
            $table->timestamp('in_app_created_at')->nullable();
            $table->string('email_state', 16)->default('pending');
            $table->unsignedSmallInteger('email_attempts')->default(0);
            $table->timestamp('email_last_attempt_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->timestamp('email_failed_at')->nullable();
            $table->string('failure_code', 32)->nullable();
            // Malaysia calendar date. NULL releases a slot after a known pre-transport failure.
            $table->date('email_slot_date')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'type', 'deduplication_key'], 'notification_delivery_event_unique');
            $table->unique(['user_id', 'email_slot_date'], 'notification_delivery_email_day_unique');
            $table->index(['email_state', 'next_attempt_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
    }
};
