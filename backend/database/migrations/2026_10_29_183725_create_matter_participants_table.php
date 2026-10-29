<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who is involved in a matter, and as what. This is the "join table" from
     * the PRD data model: Contact ──< MatterParticipant >── Matter.
     */
    public function up(): void
    {
        Schema::create('matter_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('matter_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->restrictOnDelete();
            $table->string('role', 30);
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            // One person can hold several roles, but each role only once per matter.
            $table->unique(['matter_id', 'contact_id', 'role']);
            $table->index(['firm_id', 'contact_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matter_participants');
    }
};
