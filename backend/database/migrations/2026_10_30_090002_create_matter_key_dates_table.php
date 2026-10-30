<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The dates deadlines count from — "petition filed", "decree", "return date" —
     * one row per matter and kind. Date-only, so a time zone can't shift them.
     */
    public function up(): void
    {
        Schema::create('matter_key_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('matter_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40);
            $table->date('date');
            $table->timestamps();

            $table->unique(['matter_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matter_key_dates');
    }
};
