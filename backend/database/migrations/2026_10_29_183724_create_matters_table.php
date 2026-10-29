<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A matter is one legal case or job for a client.
     */
    public function up(): void
    {
        Schema::create('matters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();

            // Human-friendly number, e.g. "2026-0007": per firm, restarting each year.
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('sequence');
            $table->string('reference', 20);

            $table->string('title');
            $table->string('practice_area', 30);
            $table->string('payer_type', 30);
            $table->string('status', 10)->default('open'); // open | closed
            $table->string('stage', 50)->nullable();        // pipelines arrive in M2

            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('conflict_check_id')->nullable()->constrained()->nullOnDelete();
            $table->string('docket_number', 50)->nullable();
            $table->text('description')->nullable();

            $table->date('opened_on');
            $table->date('closed_on')->nullable();
            $table->string('closing_reason')->nullable();
            $table->timestamps();

            // The safety net if two matters are ever opened at the same instant.
            $table->unique(['firm_id', 'year', 'sequence']);
            $table->unique(['firm_id', 'reference']);
            $table->index(['firm_id', 'status', 'practice_area']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matters');
    }
};
