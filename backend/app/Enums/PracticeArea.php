<?php

namespace App\Enums;

enum PracticeArea: string
{
    case EstatePlanning = 'estate_planning';
    case Probate = 'probate';
    case Guardianship = 'guardianship';
    case MentalHealth = 'mental_health';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::EstatePlanning => 'Estate planning',
            self::Probate => 'Probate',
            self::Guardianship => 'Guardianship',
            self::MentalHealth => 'Mental health',
            self::Other => 'Other',
        };
    }
}
