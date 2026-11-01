<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Work someone did on a matter: "1.3 h on 2026-11-02 — drafted the petition".
     *
     * Durations are whole minutes, always a multiple of 6 (a tenth of an hour).
     * The rate is *copied* onto the entry when it's created, so raising a tier's
     * rate next year doesn't quietly change what last year's work was worth.
     */
    public function up(): void
    {
        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('matter_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete(); // who did the work
            $table->date('worked_on');
            $table->unsignedInteger('minutes');
            $table->string('description', 1000);
            $table->boolean('billable')->default(true);
            $table->unsignedInteger('rate_cents');
            $table->softDeletesTz(); // deleted_at: hidden from the app, kept in the database
            $table->timestamps();

            $table->index(['matter_id', 'worked_on']);
            $table->index(['firm_id', 'user_id', 'worked_on']); // the Time page: "my week"
        });

        // The database refuses impossible rows even if a bug in PHP lets one through.
        DB::statement('alter table time_entries add constraint time_entries_minutes_valid check (minutes > 0 and minutes <= 1440 and minutes % 6 = 0)');

        // A running timer. Only its start is stored; the elapsed time is "now − started_at",
        // so it keeps counting through a page refresh, a closed laptop or a switch to the phone.
        Schema::create('timers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('matter_id')->constrained()->cascadeOnDelete();
            $table->string('description', 1000)->nullable();
            $table->timestampTz('started_at');
            $table->timestamps();

            // One running timer per person (per firm). Two "start" clicks at the same
            // moment can't both win: the second insert breaks this rule and fails.
            $table->unique(['firm_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timers');
        Schema::dropIfExists('time_entries');
    }
};
