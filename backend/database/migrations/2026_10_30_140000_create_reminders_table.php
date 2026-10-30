<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One reminder = one person told about one deadline or task, at one offset
     * ("7 days before"), for one due date. The unique index makes sending
     * idempotent: running the reminder job twice can't remind anyone twice.
     * If the due date changes, that's a new reminder (the old one was about a
     * date that no longer applies).
     */
    public function up(): void
    {
        Schema::table('firms', function (Blueprint $table) {
            // Days before the due date to remind; 0 = on the day. Owners can change it.
            $table->jsonb('reminder_offsets')->default('[7, 1, 0]');
        });

        Schema::create('reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // who is reminded
            $table->foreignId('matter_id')->constrained()->cascadeOnDelete();
            // Exactly one of these is set. Real foreign keys (not a polymorphic pair),
            // so the database guarantees the row exists.
            $table->foreignId('deadline_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title', 200);       // snapshot: what it was called when we reminded
            $table->date('due_on');
            $table->smallInteger('offset_days'); // which reminder this is: 7, 1, 0…
            $table->timestampTz('emailed_at')->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            // NULLS NOT DISTINCT: otherwise Postgres would treat the empty task_id (or
            // deadline_id) as "different every time" and allow duplicates.
            $table->unique(['user_id', 'deadline_id', 'task_id', 'offset_days', 'due_on'])->nullsNotDistinct();
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminders');
        Schema::table('firms', fn (Blueprint $table) => $table->dropColumn('reminder_offsets'));
    }
};
