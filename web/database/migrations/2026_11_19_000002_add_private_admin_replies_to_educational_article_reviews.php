<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        $reviewsTable = $driver === 'pgsql'
            ? 'carepulse.educational_article_reviews'
            : 'educational_article_reviews';
        $usersTable = $driver === 'pgsql' ? 'carepulse.users' : 'users';

        Schema::table($reviewsTable, function (Blueprint $table) use ($usersTable): void {
            $table->text('admin_response')->nullable();
            $table->foreignId('admin_replied_by')->nullable();
            $table->timestamp('admin_replied_at')->nullable();
            $table->foreign('admin_replied_by', 'educational_article_reviews_admin_replied_by_foreign')
                ->references('id')
                ->on($usersTable)
                ->nullOnDelete();
            $table->index('admin_replied_at', 'educational_article_reviews_admin_replied_at_index');
        });

        if ($driver === 'sqlite') {
            // SQLite rebuilds the table for added foreign keys and drops its
            // triggers, so restore the rating guard installed by the repair migration.
            $this->restoreSqliteRatingTriggers();
        }
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();
        $reviewsTable = $driver === 'pgsql'
            ? 'carepulse.educational_article_reviews'
            : 'educational_article_reviews';

        if (! Schema::hasTable($reviewsTable)) {
            return;
        }

        if (DB::table($reviewsTable)->where(function ($query): void {
            $query->whereNotNull('admin_response')
                ->orWhereNotNull('admin_replied_by')
                ->orWhereNotNull('admin_replied_at');
        })->exists()) {
            throw new RuntimeException('Cannot roll back private Admin responses after any have been sent. Existing reply data was left untouched.');
        }

        Schema::table($reviewsTable, function (Blueprint $table): void {
            $table->dropForeign('educational_article_reviews_admin_replied_by_foreign');
            $table->dropIndex('educational_article_reviews_admin_replied_at_index');
            $table->dropColumn(['admin_response', 'admin_replied_by', 'admin_replied_at']);
        });

        if ($driver === 'sqlite') {
            $this->restoreSqliteRatingTriggers();
        }
    }

    private function restoreSqliteRatingTriggers(): void
    {
        DB::statement("CREATE TRIGGER IF NOT EXISTS educational_article_reviews_rating_insert BEFORE INSERT ON educational_article_reviews WHEN NEW.rating < 1 OR NEW.rating > 5 BEGIN SELECT RAISE(ABORT, 'rating must be between 1 and 5'); END");
        DB::statement("CREATE TRIGGER IF NOT EXISTS educational_article_reviews_rating_update BEFORE UPDATE OF rating ON educational_article_reviews WHEN NEW.rating < 1 OR NEW.rating > 5 BEGIN SELECT RAISE(ABORT, 'rating must be between 1 and 5'); END");
    }
};
