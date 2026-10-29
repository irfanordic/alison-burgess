<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A record of one conflict search (Mass. R. Prof. C. 1.7, 1.9, 1.10) and
     * the lawyer's decision. The results are a snapshot of what the firm knew
     * at that moment — evidence of diligence — so they're stored, never recomputed.
     */
    public function up(): void
    {
        Schema::create('conflict_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('subject')->nullable(); // e.g. "New estate plan — Elena Rivera"
            $table->jsonb('parties');               // what was searched: [{name, email}]
            $table->jsonb('results');               // snapshot: [{party, hits: [...]}]
            $table->unsignedInteger('hit_count');

            $table->string('decision', 20)->nullable(); // clear | conflict | waived
            $table->text('decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestamps();

            $table->index(['firm_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conflict_checks');
    }
};
