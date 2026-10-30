<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M1 left a placeholder text column `stage`. Replace it with a real link to
     * the stages table, and put every existing matter in its area's first stage.
     *
     * (Safe here because `stage` was always empty. With real data in it, we'd
     * add the new column, copy the data over, and drop the old column in a
     * later deploy — the "expand / contract" pattern.)
     */
    public function up(): void
    {
        Schema::table('matters', function (Blueprint $table) {
            $table->dropColumn('stage');
            $table->foreignId('stage_id')->nullable()->after('status')->constrained('stages')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            UPDATE matters m SET stage_id = (
                SELECT s.id FROM stages s
                WHERE s.firm_id = m.firm_id AND s.practice_area = m.practice_area
                ORDER BY s.position LIMIT 1
            )
        SQL);
    }

    public function down(): void
    {
        Schema::table('matters', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stage_id');
            $table->string('stage', 50)->nullable()->after('status');
        });
    }
};
