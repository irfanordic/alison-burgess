<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What an invoice needs that we didn't store yet: the firm's letterhead and
     * payment terms, and a matter's agreed flat fee.
     */
    public function up(): void
    {
        Schema::table('firms', function (Blueprint $table) {
            $table->text('invoice_address')->nullable();
            $table->string('invoice_email')->nullable();
            $table->string('invoice_phone', 40)->nullable();
            $table->text('invoice_footer')->nullable(); // e.g. how to pay
            $table->unsignedSmallInteger('invoice_due_days')->default(30);
        });

        Schema::table('matters', function (Blueprint $table) {
            // The agreed price for a flat-fee matter. It can be invoiced in one go or in stages.
            $table->unsignedInteger('flat_fee_cents')->nullable()->after('rate_tier_id');
        });
    }

    public function down(): void
    {
        Schema::table('matters', fn (Blueprint $table) => $table->dropColumn('flat_fee_cents'));
        Schema::table('firms', fn (Blueprint $table) => $table->dropColumn(['invoice_address', 'invoice_email', 'invoice_phone', 'invoice_footer', 'invoice_due_days']));
    }
};
