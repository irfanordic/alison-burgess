<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F9: the owner can take all of the firm's data out at any time.
     * One row per "Export everything" click. The ZIP itself lives in storage
     * and is deleted after a few days; this row stays as the record that it happened.
     */
    public function up(): void
    {
        Schema::create('data_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('queued'); // queued → running → ready | failed; ready → expired
            $table->string('disk', 40)->nullable();
            $table->string('path', 255)->nullable()->unique();
            $table->unsignedBigInteger('size')->nullable(); // bytes
            $table->unsignedInteger('file_count')->nullable(); // documents included
            $table->string('error', 255)->nullable(); // a short, safe reason; details go to the log
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestamps();

            $table->index(['firm_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_exports');
    }
};
