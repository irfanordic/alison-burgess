<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The ordered steps a matter moves through, per practice area, per firm.
     */
    public function up(): void
    {
        Schema::create('stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->cascadeOnDelete();
            $table->string('practice_area', 30);
            $table->string('name', 50);
            $table->unsignedSmallInteger('position'); // 1, 2, 3… left to right on the board
            $table->timestamps();

            $table->unique(['firm_id', 'practice_area', 'name']);
            $table->index(['firm_id', 'practice_area', 'position']);
        });

        // Backfill: firms that already exist get the default stages too.
        // The list is copied here on purpose: a migration must keep doing exactly
        // what it did on the day it was written, even if App\Support\DefaultStages changes.
        $defaults = [
            'estate_planning' => ['Consultation', 'Engaged', 'Intake', 'Drafting', 'Client review', 'Signing', 'Funding'],
            'probate' => ['Intake', 'Appointment', 'Accounting', 'Litigation'],
            'guardianship' => ['Assigned', 'Investigation', 'Hearing', 'Post-decree'],
            'mental_health' => ['Assigned', 'Client meeting', 'Hearing'],
            'other' => ['To do', 'In progress', 'Waiting'],
        ];
        $now = now();
        foreach (DB::table('firms')->pluck('id') as $firmId) {
            foreach ($defaults as $area => $names) {
                foreach ($names as $index => $name) {
                    DB::table('stages')->insert([
                        'firm_id' => $firmId, 'practice_area' => $area, 'name' => $name,
                        'position' => $index + 1, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stages');
    }
};
