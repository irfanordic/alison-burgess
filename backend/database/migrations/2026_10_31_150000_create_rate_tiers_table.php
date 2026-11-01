<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hourly rates the firm charges, e.g. "Standard — $250" and "Reduced — $150"
     * (sliding scale). Each matter can point at one; new time entries copy its rate.
     *
     * We store the *tier*, never the client's income: income is sensitive and the
     * tier is all billing needs (PRD §8).
     */
    public function up(): void
    {
        Schema::create('rate_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            $table->unsignedInteger('hourly_rate_cents');
            $table->boolean('is_default')->default(false);
            $table->timestampTz('archived_at')->nullable();
            $table->timestamps();
        });

        // "Partial" unique indexes: the rule only applies to the rows matching WHERE.
        // Names must differ among active tiers (an archived "Reduced" can coexist with a new one),
        // and a firm has at most one default tier.
        DB::statement('create unique index rate_tiers_active_name_unique on rate_tiers (firm_id, name) where archived_at is null');
        DB::statement('create unique index rate_tiers_one_default on rate_tiers (firm_id) where is_default');

        Schema::table('matters', function (Blueprint $table) {
            $table->foreignId('rate_tier_id')->nullable()->after('payer_type')->constrained()->restrictOnDelete();
        });

        Schema::table('firms', function (Blueprint $table) {
            // How a timer's minutes become billable tenths of an hour: up | nearest | down.
            $table->string('time_rounding', 10)->default('up');
        });
    }

    public function down(): void
    {
        Schema::table('firms', fn (Blueprint $table) => $table->dropColumn('time_rounding'));
        Schema::table('matters', fn (Blueprint $table) => $table->dropConstrainedForeignId('rate_tier_id'));
        Schema::dropIfExists('rate_tiers');
    }
};
