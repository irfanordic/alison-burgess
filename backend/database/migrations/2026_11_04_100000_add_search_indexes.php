<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Trigram indexes, so "ilike '%rivera%'" stays fast with thousands of rows.
     *
     * A normal (b-tree) index only helps when you know how a value *starts*.
     * Searching for text in the *middle* ("%rivera%") would read every row.
     * pg_trgm cuts each value into 3-letter pieces ("riv", "ive", "ver", …) and a
     * GIN index finds the rows that contain all the pieces of the search.
     * contacts.display_name already has one (lesson 05).
     */
    private const INDEXES = [
        'matters_title_trgm' => ['matters', 'title'],
        'matters_reference_trgm' => ['matters', 'reference'],
        'matters_docket_number_trgm' => ['matters', 'docket_number'],
        'documents_name_trgm' => ['documents', 'name'],
        'tasks_title_trgm' => ['tasks', 'title'],
    ];

    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        foreach (self::INDEXES as $name => [$table, $column]) {
            DB::statement("CREATE INDEX IF NOT EXISTS {$name} ON {$table} USING gin ({$column} gin_trgm_ops)");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDEXES) as $name) {
            DB::statement("DROP INDEX IF EXISTS {$name}");
        }
    }
};
