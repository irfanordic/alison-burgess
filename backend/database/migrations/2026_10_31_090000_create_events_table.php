<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hearings, meetings and other appointments on a matter.
     *
     * Stored as a date plus a local wall-clock time ("Nov 4, 9:00 AM at the court"),
     * not a UTC timestamp: a hearing is at 9:00 in the courthouse's time zone, full
     * stop. Nothing — servers in UTC, a laptop set to London, a daylight-saving
     * change — can shift it. The firm's time zone says what the clock time means.
     *
     * Cancelled rather than deleted: "the hearing on Nov 4 was cancelled" is history.
     */
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('matter_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // hearing | meeting | other
            $table->string('title', 200);
            $table->date('date');
            $table->time('starts_at')->nullable(); // null = all day / time not known yet
            $table->time('ends_at')->nullable();
            $table->string('location', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['firm_id', 'date']); // the calendar: "this firm, these dates"
            $table->index(['matter_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
