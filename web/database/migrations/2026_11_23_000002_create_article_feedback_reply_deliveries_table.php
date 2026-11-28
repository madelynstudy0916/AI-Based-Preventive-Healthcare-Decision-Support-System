<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_feedback_reply_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('review_id')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email_state', 16)->default('pending');
            $table->unsignedSmallInteger('email_attempts')->default(0);
            $table->timestamp('email_last_attempt_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->timestamp('email_failed_at')->nullable();
            $table->string('failure_code', 32)->nullable();
            $table->timestamps();

            $table->index(['email_state', 'next_attempt_at'], 'article_reply_state_next_attempt_idx');
            $table->index(['email_state', 'email_last_attempt_at'], 'article_reply_state_last_attempt_idx');
        });
    }

    public function down(): void
    {
        if (DB::table('article_feedback_reply_deliveries')->exists()) {
            throw new RuntimeException('Cannot drop article feedback email history while delivery records exist.');
        }

        Schema::dropIfExists('article_feedback_reply_deliveries');
    }
};
