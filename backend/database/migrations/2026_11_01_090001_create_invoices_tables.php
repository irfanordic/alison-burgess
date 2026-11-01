<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Invoices, their lines, and expenses.
     *
     * An invoice starts as a draft (no number, freely changed or deleted). Issuing
     * it gives it the firm's next number and freezes it: the lines, the client's
     * address and the firm's details are copied onto it, exactly as sent. After
     * that it's never edited or deleted, only voided.
     */
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('matter_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('draft'); // draft | sent | partially_paid | paid | void
            $table->string('number', 20)->nullable();         // "INV-2026-0001", given when issued
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedInteger('sequence')->nullable();
            $table->date('issued_on')->nullable();
            $table->date('due_on')->nullable();
            $table->text('bill_to')->nullable();               // snapshot of the client's name and address
            $table->jsonb('firm_details')->nullable();         // snapshot of the letterhead
            $table->text('notes')->nullable();
            $table->unsignedInteger('fees_cents')->default(0);          // flat fee + time
            $table->unsignedInteger('expenses_cents')->default(0);
            $table->unsignedInteger('pass_through_cents')->default(0);
            $table->unsignedInteger('total_cents')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('issued_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();

            // Numbers are unique per firm. (Drafts have none; Postgres allows many NULLs.)
            $table->unique(['firm_id', 'number']);
            $table->unique(['firm_id', 'year', 'sequence']);
            $table->index(['firm_id', 'status']);
            $table->index('matter_id');
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete(); // only drafts are ever deleted
            $table->string('kind', 20); // flat_fee | time | expense | pass_through
            $table->unsignedSmallInteger('position');
            $table->date('date')->nullable();
            $table->string('description', 1000);
            $table->string('timekeeper')->nullable(); // who did the work (time lines)
            $table->unsignedInteger('minutes')->nullable();
            $table->unsignedInteger('rate_cents')->nullable();
            $table->unsignedInteger('amount_cents');
            $table->foreignId('time_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('expense_id')->nullable(); // FK added below, once expenses exists
            $table->timestampTz('created_at')->nullable();

            $table->index(['invoice_id', 'position']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('matter_id')->constrained()->restrictOnDelete();
            $table->date('incurred_on');
            $table->string('description', 500);
            $table->unsignedInteger('amount_cents');
            // Paid to someone else on the client's behalf (court filing fee, newspaper notice):
            // shown in its own section of the invoice, at cost.
            $table->boolean('pass_through')->default(false);
            $table->boolean('billable')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // The invoice it's currently billed on. Set = locked.
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->softDeletesTz();
            $table->timestamps();

            $table->index(['matter_id', 'invoice_id']);
        });

        DB::statement('alter table expenses add constraint expenses_amount_positive check (amount_cents > 0)');

        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->foreign('expense_id')->references('id')->on('expenses')->nullOnDelete();
        });

        Schema::table('time_entries', function (Blueprint $table) {
            $table->foreignId('invoice_id')->nullable()->after('rate_cents')->constrained()->nullOnDelete();
            $table->index(['matter_id', 'invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::table('time_entries', fn (Blueprint $table) => $table->dropConstrainedForeignId('invoice_id'));
        Schema::table('invoice_lines', fn (Blueprint $table) => $table->dropForeign(['expense_id']));
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
    }
};
