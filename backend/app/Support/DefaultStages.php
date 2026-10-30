<?php

namespace App\Support;

use App\Enums\PracticeArea;

/**
 * The stages every new firm starts with (PRD §6, F3). Owners can rename,
 * reorder, add and remove them afterwards. "Closed" isn't a stage: closing
 * is a separate step that needs a reason.
 */
class DefaultStages
{
    /**
     * @return array<string, list<string>> practice area value => ordered stage names
     */
    public static function all(): array
    {
        return [
            PracticeArea::EstatePlanning->value => ['Consultation', 'Engaged', 'Intake', 'Drafting', 'Client review', 'Signing', 'Funding'],
            // The design partner's own folders: Probate → Appointment / Accounting / Litigation.
            PracticeArea::Probate->value => ['Intake', 'Appointment', 'Accounting', 'Litigation'],
            PracticeArea::Guardianship->value => ['Assigned', 'Investigation', 'Hearing', 'Post-decree'],
            PracticeArea::MentalHealth->value => ['Assigned', 'Client meeting', 'Hearing'],
            PracticeArea::Other->value => ['To do', 'In progress', 'Waiting'],
        ];
    }
}
