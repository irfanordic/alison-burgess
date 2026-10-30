<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Deadline rules stored as data, per firm: "5 business days after the petition
     * was filed, MA holidays, G.L. c.123 §7(c)". The engine reads them; nobody has
     * to change code to add or fix a rule.
     *
     * A rule with a stage_id is added to a matter when it enters that stage; one
     * without is added when its trigger date is first entered.
     */
    public function up(): void
    {
        Schema::create('deadline_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->cascadeOnDelete();
            $table->string('practice_area', 30);
            // If the stage is deleted the rule falls back to "added when the date is entered" — still safe.
            $table->foreignId('stage_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('trigger', 40);            // which key date it counts from, e.g. petition_filed
            $table->smallInteger('offset_days');      // negative = before the trigger date
            $table->string('day_count', 10);          // calendar | business
            $table->string('jurisdiction', 20);       // which holiday calendar, e.g. MA
            $table->string('owner', 20);              // us | other_party
            $table->string('source_citation', 255);
            $table->timestampTz('verified_at')->nullable(); // checked against the statute by a lawyer
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['firm_id', 'practice_area']);
        });

        // Backfill existing firms with the starter rules. Copied here on purpose (a
        // migration must not depend on app code that may change later).
        $rules = [
            ['mental_health', 'Assigned', 'Commitment hearing must begin', 'petition_filed', 5, 'business', 'us', 'G.L. c.123 §7(c); Mass. R. Civ. P. 6(a)'],
            ['mental_health', null, 'Recommitment hearing', 'recommitment_petition_filed', 14, 'calendar', 'us', 'G.L. c.123 §§7–8 (verify: calendar or business days)'],
            ['guardianship', 'Post-decree', 'Guardian’s care plan due (MPC 821)', 'decree_date', 60, 'calendar', 'other_party', 'Mass.gov — Guardian’s care plan (MPC 821)'],
            ['probate', null, 'Send notice to heirs (informal probate)', 'planned_filing', -7, 'calendar', 'us', 'G.L. c.190B (MUPC) — at least 7 days before filing'],
            ['probate', 'Appointment', 'Publish notice of appointment', 'pr_appointed', 30, 'calendar', 'us', 'G.L. c.190B (MUPC)'],
            ['probate', null, 'Affidavit of objections due', 'return_date', 30, 'calendar', 'us', 'G.L. c.190B (MUPC)'],
        ];
        $now = now();
        foreach (DB::table('firms')->pluck('id') as $firmId) {
            foreach ($rules as [$area, $stage, $name, $trigger, $offset, $dayCount, $owner, $source]) {
                DB::table('deadline_rules')->insert([
                    'firm_id' => $firmId,
                    'practice_area' => $area,
                    'stage_id' => $stage ? DB::table('stages')->where(['firm_id' => $firmId, 'practice_area' => $area, 'name' => $stage])->value('id') : null,
                    'name' => $name, 'trigger' => $trigger, 'offset_days' => $offset, 'day_count' => $dayCount,
                    'jurisdiction' => 'MA', 'owner' => $owner, 'source_citation' => $source,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('deadline_rules');
    }
};
