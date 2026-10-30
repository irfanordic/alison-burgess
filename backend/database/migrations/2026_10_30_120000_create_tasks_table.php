<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * To-dos on a matter ("Call Dr. Patel for the medical certificate"). Unlike
     * deadlines, nobody computes them: a person writes them and ticks them off.
     */
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('matter_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->date('due_on')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['matter_id', 'completed_at']);
            $table->index(['firm_id', 'due_on']); // the dashboard: "what's due soon?"
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
