<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Court holidays: days that don't count as business days. Global reference
     * data (the same for every firm), so no firm_id.
     *
     * Massachusetts legal holidays, G.L. c.4 §7 cl.18 (+ Juneteenth, 2021). A holiday
     * on a Sunday is observed on the Monday. A holiday on a Saturday is stored as the
     * Saturday, which changes nothing (Saturdays never count) — VERIFY against the
     * Trial Court's published closures whether courts close the Friday before; if they
     * do, add those Fridays. Suffolk-only days (Evacuation Day, Bunker Hill Day) would
     * go in as jurisdiction "MA-SUFFOLK" (PRD §13, open question 4).
     *
     * The dates are written out, not calculated, so a person can check each one
     * against the official list. Add later years in a new migration.
     */
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->string('jurisdiction', 20);
            $table->date('date');
            $table->string('name', 100);
            $table->timestamps();

            $table->unique(['jurisdiction', 'date']);
        });

        $massachusetts = [
            // 2025
            ['2025-01-01', "New Year's Day"],
            ['2025-01-20', 'Martin Luther King Jr. Day'],
            ['2025-02-17', "Washington's Birthday"],
            ['2025-04-21', "Patriots' Day"],
            ['2025-05-26', 'Memorial Day'],
            ['2025-06-19', 'Juneteenth'],
            ['2025-07-04', 'Independence Day'],
            ['2025-09-01', 'Labor Day'],
            ['2025-10-13', 'Columbus Day'],
            ['2025-11-11', 'Veterans Day'],
            ['2025-11-27', 'Thanksgiving Day'],
            ['2025-12-25', 'Christmas Day'],
            // 2026
            ['2026-01-01', "New Year's Day"],
            ['2026-01-19', 'Martin Luther King Jr. Day'],
            ['2026-02-16', "Washington's Birthday"],
            ['2026-04-20', "Patriots' Day"],
            ['2026-05-25', 'Memorial Day'],
            ['2026-06-19', 'Juneteenth'],
            ['2026-07-04', 'Independence Day'],  // Saturday: see the note above
            ['2026-09-07', 'Labor Day'],
            ['2026-10-12', 'Columbus Day'],
            ['2026-11-11', 'Veterans Day'],
            ['2026-11-26', 'Thanksgiving Day'],
            ['2026-12-25', 'Christmas Day'],
            // 2027
            ['2027-01-01', "New Year's Day"],
            ['2027-01-18', 'Martin Luther King Jr. Day'],
            ['2027-02-15', "Washington's Birthday"],
            ['2027-04-19', "Patriots' Day"],
            ['2027-05-31', 'Memorial Day'],
            ['2027-06-19', 'Juneteenth'],  // Saturday: see the note above
            ['2027-07-05', 'Independence Day (observed)'],
            ['2027-09-06', 'Labor Day'],
            ['2027-10-11', 'Columbus Day'],
            ['2027-11-11', 'Veterans Day'],
            ['2027-11-25', 'Thanksgiving Day'],
            ['2027-12-25', 'Christmas Day'],  // Saturday: see the note above
            // 2028
            ['2028-01-01', "New Year's Day"],  // Saturday: see the note above
            ['2028-01-17', 'Martin Luther King Jr. Day'],
            ['2028-02-21', "Washington's Birthday"],
            ['2028-04-17', "Patriots' Day"],
            ['2028-05-29', 'Memorial Day'],
            ['2028-06-19', 'Juneteenth'],
            ['2028-07-04', 'Independence Day'],
            ['2028-09-04', 'Labor Day'],
            ['2028-10-09', 'Columbus Day'],
            ['2028-11-11', 'Veterans Day'],  // Saturday: see the note above
            ['2028-11-23', 'Thanksgiving Day'],
            ['2028-12-25', 'Christmas Day'],
            // 2029
            ['2029-01-01', "New Year's Day"],
            ['2029-01-15', 'Martin Luther King Jr. Day'],
            ['2029-02-19', "Washington's Birthday"],
            ['2029-04-16', "Patriots' Day"],
            ['2029-05-28', 'Memorial Day'],
            ['2029-06-19', 'Juneteenth'],
            ['2029-07-04', 'Independence Day'],
            ['2029-09-03', 'Labor Day'],
            ['2029-10-08', 'Columbus Day'],
            ['2029-11-12', 'Veterans Day (observed)'],
            ['2029-11-22', 'Thanksgiving Day'],
            ['2029-12-25', 'Christmas Day'],
            // 2030
            ['2030-01-01', "New Year's Day"],
            ['2030-01-21', 'Martin Luther King Jr. Day'],
            ['2030-02-18', "Washington's Birthday"],
            ['2030-04-15', "Patriots' Day"],
            ['2030-05-27', 'Memorial Day'],
            ['2030-06-19', 'Juneteenth'],
            ['2030-07-04', 'Independence Day'],
            ['2030-09-02', 'Labor Day'],
            ['2030-10-14', 'Columbus Day'],
            ['2030-11-11', 'Veterans Day'],
            ['2030-11-28', 'Thanksgiving Day'],
            ['2030-12-25', 'Christmas Day'],
        ];

        $now = now();
        DB::table('holidays')->insert(array_map(fn ($row) => [
            'jurisdiction' => 'MA', 'date' => $row[0], 'name' => $row[1], 'created_at' => $now, 'updated_at' => $now,
        ], $massachusetts));
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
    }
};
