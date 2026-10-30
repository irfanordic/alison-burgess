<?php

namespace App\Support;

use App\Enums\DayCount;
use App\Enums\DeadlineOwner;
use App\Enums\PracticeArea;
use App\Enums\TriggerDate;

/**
 * The Massachusetts starter rules every new firm gets (PRD §7). They start
 * UNVERIFIED: each must be checked against the current statute or court rule,
 * ideally by a practicing MA lawyer, before anyone relies on it.
 *
 * Not here yet: recurring rules (annual care plan, Rogers review) and warnings
 * (medical exam older than 30 days) — those come with P1-7.
 */
class DefaultDeadlineRules
{
    /**
     * @return list<array{practice_area: PracticeArea, stage: ?string, name: string, trigger: TriggerDate, offset_days: int, day_count: DayCount, owner: DeadlineOwner, source_citation: string}>
     */
    public static function all(): array
    {
        return [
            [
                'practice_area' => PracticeArea::MentalHealth, 'stage' => 'Assigned',
                'name' => 'Commitment hearing must begin',
                'trigger' => TriggerDate::PetitionFiled, 'offset_days' => 5, 'day_count' => DayCount::Business,
                'owner' => DeadlineOwner::Us, 'source_citation' => 'G.L. c.123 §7(c); Mass. R. Civ. P. 6(a)',
            ],
            [
                'practice_area' => PracticeArea::MentalHealth, 'stage' => null,
                'name' => 'Recommitment hearing',
                'trigger' => TriggerDate::RecommitmentPetitionFiled, 'offset_days' => 14, 'day_count' => DayCount::Calendar,
                'owner' => DeadlineOwner::Us, 'source_citation' => 'G.L. c.123 §§7–8 (verify: calendar or business days)',
            ],
            [
                'practice_area' => PracticeArea::Guardianship, 'stage' => 'Post-decree',
                'name' => 'Guardian’s care plan due (MPC 821)',
                'trigger' => TriggerDate::DecreeDate, 'offset_days' => 60, 'day_count' => DayCount::Calendar,
                'owner' => DeadlineOwner::OtherParty, 'source_citation' => 'Mass.gov — Guardian’s care plan (MPC 821)',
            ],
            [
                'practice_area' => PracticeArea::Probate, 'stage' => null,
                'name' => 'Send notice to heirs (informal probate)',
                'trigger' => TriggerDate::PlannedFiling, 'offset_days' => -7, 'day_count' => DayCount::Calendar,
                'owner' => DeadlineOwner::Us, 'source_citation' => 'G.L. c.190B (MUPC) — at least 7 days before filing',
            ],
            [
                'practice_area' => PracticeArea::Probate, 'stage' => 'Appointment',
                'name' => 'Publish notice of appointment',
                'trigger' => TriggerDate::PrAppointed, 'offset_days' => 30, 'day_count' => DayCount::Calendar,
                'owner' => DeadlineOwner::Us, 'source_citation' => 'G.L. c.190B (MUPC)',
            ],
            [
                'practice_area' => PracticeArea::Probate, 'stage' => null,
                'name' => 'Affidavit of objections due',
                'trigger' => TriggerDate::ReturnDate, 'offset_days' => 30, 'day_count' => DayCount::Calendar,
                'owner' => DeadlineOwner::Us, 'source_citation' => 'G.L. c.190B (MUPC)',
            ],
        ];
    }
}
