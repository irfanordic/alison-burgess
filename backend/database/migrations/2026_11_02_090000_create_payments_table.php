<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Money received against an issued invoice: a check, a card payment, a bank
     * transfer. Recorded by hand (online payments are P1-4).
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->date('received_on');
            $table->unsignedInteger('amount_cents');
            $table->string('method', 20); // check | card | bank_transfer | cash | other
            $table->string('reference', 100)->nullable(); // e.g. check number
            $table->string('note', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletesTz(); // a payment entered by mistake is removed, but the record stays
            $table->timestamps();

            $table->index(['invoice_id', 'received_on']);
        });

        DB::statement('alter table payments add constraint payments_amount_positive check (amount_cents > 0)');

        Schema::table('invoices', function (Blueprint $table) {
            // The sum of the invoice's (not deleted) payments, kept up to date by RecordPayment.
            $table->unsignedInteger('paid_cents')->default(0)->after('total_cents');
        });

        DB::statement('alter table invoices add constraint invoices_not_overpaid check (paid_cents <= total_cents)');
    }

    public function down(): void
    {
        DB::statement('alter table invoices drop constraint invoices_not_overpaid');
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('paid_cents'));
        Schema::dropIfExists('payments');
    }
};
