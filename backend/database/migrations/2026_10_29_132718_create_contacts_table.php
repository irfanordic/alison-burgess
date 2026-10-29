<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Anyone the firm deals with: clients, family members, doctors, hospitals,
     * courts, opposing counsel. A contact's *role* belongs to each matter
     * (matter_participants), not to the contact itself.
     */
    public function up(): void
    {
        // Trigram matching: fast "contains" search and fuzzy name matching for conflict checks.
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->string('type', 20); // person | organization

            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('organization_name')->nullable();
            // Derived from the fields above on every save; what lists show, sort and search.
            $table->string('display_name');
            // Former names / also-known-as (e.g. a maiden name) — searched by conflict checks.
            $table->jsonb('aliases')->default('[]');

            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city', 100)->nullable();
            $table->char('state', 2)->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->date('date_of_birth')->nullable(); // date only — no time zone can shift it
            $table->text('notes')->nullable();

            // Legal records are kept, never deleted: archiving hides a contact from lists.
            $table->timestampTz('archived_at')->nullable();
            $table->timestamps();

            $table->index(['firm_id', 'display_name']);
            $table->index(['firm_id', 'email']);
        });

        DB::statement('CREATE INDEX contacts_display_name_trgm ON contacts USING gin (display_name gin_trgm_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
