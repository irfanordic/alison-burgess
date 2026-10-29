<?php

namespace App\Enums;

/** Who pays for a matter — decides how time is billed (see PRD F7). */
enum PayerType: string
{
    case PrivateFlatFee = 'private_flat_fee';
    case PrivateHourly = 'private_hourly';
    case CourtAppointed = 'court_appointed';

    public function label(): string
    {
        return match ($this) {
            self::PrivateFlatFee => 'Private — flat fee',
            self::PrivateHourly => 'Private — hourly',
            self::CourtAppointed => 'Court-appointed (CPCS)',
        };
    }
}
