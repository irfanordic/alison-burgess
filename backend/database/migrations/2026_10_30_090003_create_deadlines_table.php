<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A deadline on one matter. Rule-made deadlines copy the rule's parameters
     * (a snapshot), so editing or deleting a rule later never silently moves a
     * deadline a lawyer is relying on — and it can always explain itself.
     *
     * computed_on = what the rule says. due_on = the date we track: the same,
     * unless the lawyer adjusted it when confirming (with a note).
     */
    public function up(): void
    {
        Schema::create('deadlines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('matter_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deadline_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 150);
            $table->string('owner', 20); // us | other_party
            $table->string('source_citation', 255)->nullable();
            // Snapshot of the rule's parameters.
            $table->string('trigger', 40)->nullable();
            $table->smallInteger('offset_days')->nullable();
            $table->string('day_count', 10)->nullable();
            $table->string('jurisdiction', 20)->nullable();
            // Result. Null dates = waiting for the trigger date (or holidays missing: see computation.error).
            $table->date('computed_on')->nullable();
            $table->date('due_on')->nullable();
            $table->jsonb('computation')->nullable(); // trigger date used, days skipped and why, or an error
            $table->timestampTz('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('adjustment_note', 255)->nullable();
            $table->boolean('needs_review')->default(false); // confirmed, then the rule's answer changed
            $table->timestamps();

            // One deadline per rule per matter: re-entering a stage doesn't duplicate it.
            // (Postgres treats NULLs as distinct, so hand-made deadlines aren't limited.)
            $table->unique(['matter_id', 'deadline_rule_id']);
            $table->index(['firm_id', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deadlines');
    }
};
