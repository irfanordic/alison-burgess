<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every time a matter moves to another stage: from where, to where, who, when.
     * Stage *names* are copied in (a snapshot), so history stays readable even if a
     * stage is later renamed or removed.
     */
    public function up(): void
    {
        Schema::create('stage_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('matter_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_stage_id')->nullable()->constrained('stages')->nullOnDelete();
            $table->foreignId('to_stage_id')->nullable()->constrained('stages')->nullOnDelete();
            $table->string('from_name', 50)->nullable();
            $table->string('to_name', 50);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['matter_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_changes');
    }
};
