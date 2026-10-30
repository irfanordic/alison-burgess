<?php

namespace App\Enums;

/**
 * The key dates on a matter that deadline rules count from. Rules (data) pick
 * one of these; adding a new kind of trigger date is a code change on purpose,
 * because the matter page has to know how to ask for it.
 */
enum TriggerDate: string
{
    case PetitionFiled = 'petition_filed';
    case RecommitmentPetitionFiled = 'recommitment_petition_filed';
    case DecreeDate = 'decree_date';
    case PlannedFiling = 'planned_filing';
    case PrAppointed = 'pr_appointed';
    case ReturnDate = 'return_date';

    public function label(): string
    {
        return match ($this) {
            self::PetitionFiled => 'Petition filed',
            self::RecommitmentPetitionFiled => 'Recommitment petition filed',
            self::DecreeDate => 'Permanent appointment (decree)',
            self::PlannedFiling => 'Planned filing date',
            self::PrAppointed => 'Personal representative appointed',
            self::ReturnDate => 'Return date',
        };
    }
}
