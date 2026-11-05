<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Let a timer pause (a phone call about another case) and be corrected
     * ("I actually started 20 minutes ago").
     *
     * started_at keeps meaning "when the work began" (it dates the time entry).
     * The elapsed time becomes: accumulated_seconds + (now − running_since),
     * where running_since is null while paused.
     */
    public function up(): void
    {
        Schema::table('timers', function (Blueprint $table) {
            $table->timestampTz('running_since')->nullable()->after('started_at');
            $table->unsignedInteger('accumulated_seconds')->default(0)->after('running_since');
        });

        // Timers already running keep running: their stretch began when they started.
        DB::table('timers')->update(['running_since' => DB::raw('started_at')]);
    }

    public function down(): void
    {
        Schema::table('timers', function (Blueprint $table) {
            $table->dropColumn(['running_since', 'accumulated_seconds']);
        });
    }
};
