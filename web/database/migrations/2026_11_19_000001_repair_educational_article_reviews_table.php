<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const REVIEW_COLUMNS = [
        'educational_article_id',
        'user_id',
        'rating',
        'feedback_text',
        'reviewed_at',
    ];

    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        $tableName = $driver === 'pgsql' ? 'carepulse.educational_article_reviews' : 'educational_article_reviews';
        $articlesTable = $driver === 'pgsql' ? 'carepulse.educational_articles' : 'educational_articles';
        $usersTable = $driver === 'pgsql' ? 'carepulse.users' : 'users';

        if (! Schema::hasTable($tableName)) {
            throw new RuntimeException("Expected existing table {$tableName}; refusing to create or replace it during repair.");
        }

        $missingColumns = array_values(array_filter(
            self::REVIEW_COLUMNS,
            fn (string $column): bool => ! Schema::hasColumn($tableName, $column),
        ));

        if ($missingColumns !== [] && DB::table($tableName)->count() > 0) {
            throw new RuntimeException('Cannot add required review fields while the incomplete table contains rows. Existing review data was left untouched.');
        }

        if ($missingColumns !== []) {
            Schema::table($tableName, function (Blueprint $table) use ($missingColumns): void {
                if (in_array('educational_article_id', $missingColumns, true)) {
                    $table->foreignId('educational_article_id');
                }
                if (in_array('user_id', $missingColumns, true)) {
                    $table->foreignId('user_id');
                }
                if (in_array('rating', $missingColumns, true)) {
                    $table->integer('rating');
                }
                if (in_array('feedback_text', $missingColumns, true)) {
                    $table->text('feedback_text')->nullable();
                }
                if (in_array('reviewed_at', $missingColumns, true)) {
                    $table->timestamp('reviewed_at')->nullable();
                }
            });
        }

        $this->ensureForeignKey($tableName, 'educational_article_id', $articlesTable);
        $this->ensureForeignKey($tableName, 'user_id', $usersTable);
        $this->ensureUniqueIndex($tableName);
        $this->ensureIndex($tableName, ['educational_article_id', 'rating'], 'educational_article_reviews_educational_article_id_rating_index');
        $this->ensureIndex($tableName, ['user_id'], 'educational_article_reviews_user_id_index');
        $this->ensureIndex($tableName, ['reviewed_at'], 'educational_article_reviews_reviewed_at_index');

        if ($driver === 'pgsql') {
            $constraintCount = (int) DB::selectOne(
                "select count(*) as aggregate from pg_constraint where conrelid = 'carepulse.educational_article_reviews'::regclass and conname = 'educational_article_reviews_rating_check'",
            )->aggregate;

            if ($constraintCount === 0) {
                DB::statement('ALTER TABLE carepulse.educational_article_reviews ADD CONSTRAINT educational_article_reviews_rating_check CHECK (rating BETWEEN 1 AND 5)');
            }
        } elseif ($driver === 'sqlite') {
            DB::statement("CREATE TRIGGER IF NOT EXISTS educational_article_reviews_rating_insert BEFORE INSERT ON educational_article_reviews WHEN NEW.rating < 1 OR NEW.rating > 5 BEGIN SELECT RAISE(ABORT, 'rating must be between 1 and 5'); END");
            DB::statement("CREATE TRIGGER IF NOT EXISTS educational_article_reviews_rating_update BEFORE UPDATE OF rating ON educational_article_reviews WHEN NEW.rating < 1 OR NEW.rating > 5 BEGIN SELECT RAISE(ABORT, 'rating must be between 1 and 5'); END");
        }
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();
        $tableName = $driver === 'pgsql' ? 'carepulse.educational_article_reviews' : 'educational_article_reviews';

        if (! Schema::hasTable($tableName)) {
            return;
        }

        throw new RuntimeException('This repair migration is intentionally irreversible: it cannot distinguish columns it added from pre-existing review columns. No schema or data was changed.');
    }

    private function ensureForeignKey(string $tableName, string $column, string $referencedTable): void
    {
        $driver = DB::connection()->getDriverName();
        $targetSegments = explode('.', $referencedTable);
        $targetName = end($targetSegments);
        $foreignKeysOnColumn = array_values(array_filter(
            Schema::getForeignKeys($tableName),
            fn (array $foreignKey): bool => in_array($column, $foreignKey['columns'], true),
        ));
        $isExpectedForeignKey = fn (array $foreignKey): bool =>
            $foreignKey['columns'] === [$column]
            && $foreignKey['foreign_columns'] === ['id']
            && $foreignKey['foreign_table'] === $targetName
            && ($driver !== 'pgsql' || $foreignKey['foreign_schema'] === 'carepulse')
            && $foreignKey['on_update'] === 'no action'
            && $foreignKey['on_delete'] === 'cascade';

        if ($foreignKeysOnColumn !== []) {
            $incompatible = array_values(array_filter($foreignKeysOnColumn, fn (array $foreignKey): bool => ! $isExpectedForeignKey($foreignKey)));

            if ($incompatible !== [] || count($foreignKeysOnColumn) !== 1) {
                $details = collect($incompatible !== [] ? $incompatible : $foreignKeysOnColumn)
                    ->map(fn (array $foreignKey): string => sprintf(
                        '%s references %s.%s(%s) ON UPDATE %s ON DELETE %s',
                        $foreignKey['name'] ?? '(unnamed constraint)',
                        $foreignKey['foreign_schema'] ?? '(current schema)',
                        $foreignKey['foreign_table'],
                        implode(', ', $foreignKey['foreign_columns']),
                        $foreignKey['on_update'],
                        $foreignKey['on_delete'],
                    ))
                    ->implode('; ');

                throw new RuntimeException("Incompatible foreign key constraint(s) on {$tableName}.{$column}: {$details}. Expected a single cascading reference to {$referencedTable}(id); refusing to add a duplicate.");
            }

            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($column, $referencedTable): void {
            $table->foreign($column)
                ->references('id')
                ->on($referencedTable)
                ->cascadeOnDelete();
        });
    }

    private function ensureUniqueIndex(string $tableName): void
    {
        $exists = collect(Schema::getIndexes($tableName))->contains(fn (array $index): bool =>
            $index['unique']
            && $index['columns'] === ['educational_article_id', 'user_id']
        );

        if (! $exists) {
            Schema::table($tableName, fn (Blueprint $table) => $table->unique(
                ['educational_article_id', 'user_id'],
                'educational_article_reviews_educational_article_id_user_id_unique',
            ));
        }
    }

    private function ensureIndex(string $tableName, array $columns, string $name): void
    {
        $exists = collect(Schema::getIndexes($tableName))->contains(fn (array $index): bool =>
            ! $index['unique'] && $index['columns'] === $columns
        );

        if (! $exists) {
            Schema::table($tableName, fn (Blueprint $table) => $table->index($columns, $name));
        }
    }
};
