<?php

namespace App\Enums;

/**
 * The part a contact plays in one matter. The same person can be the client
 * in one matter and the opposing party in another — or hold two roles in the
 * same matter (e.g. client and respondent in a guardianship defense).
 */
enum ParticipantRole: string
{
    case Client = 'client';
    case Respondent = 'respondent';
    case Petitioner = 'petitioner';
    case PersonalRepresentative = 'personal_representative';
    case Decedent = 'decedent';
    case Guardian = 'guardian';
    case FamilyMember = 'family_member';
    case OpposingParty = 'opposing_party';
    case OpposingCounsel = 'opposing_counsel';
    case Clinician = 'clinician';
    case Court = 'court';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::PersonalRepresentative => 'Personal representative',
            self::FamilyMember => 'Family member',
            self::OpposingParty => 'Opposing party',
            self::OpposingCounsel => 'Opposing counsel',
            default => ucfirst($this->value),
        };
    }
}
