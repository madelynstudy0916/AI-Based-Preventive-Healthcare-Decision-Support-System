<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection();

        if (! in_array($connection->getDriverName(), ['pgsql', 'sqlite'], true)) {
            throw new \RuntimeException(
                'This migration supports PostgreSQL and SQLite only.'
            );
        }

        $conflicts = $connection->table('users')
            ->selectRaw('COUNT(*) AS account_count')
            ->groupByRaw('LOWER(TRIM(email))')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();

        if ($conflicts > 0) {
            throw new \RuntimeException(
                'Conflicting email addresses exist. No accounts have been modified. Resolve the conflicts before retrying.'
            );
        }

        $table = $connection->getQueryGrammar()->wrapTable('users');

        $connection->statement(
            'CREATE UNIQUE INDEX "users_email_normalized_unique" '
            .'ON '.$table.' (LOWER(TRIM(email)))'
        );
    }

    public function down(): void
    {
        DB::connection()->statement(
            'DROP INDEX "users_email_normalized_unique"'
        );
    }
};