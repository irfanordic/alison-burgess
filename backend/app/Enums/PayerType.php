<?php

namespace App\Enums;

/** Who pays for a matter — decides how time is billed (see PRD F7). */
enum PayerType: string
{
    case PrivateFlatFee = 'private_flat_fee';
    case PrivateHourly = 'private_hourly';
    case PrivateFlatFeeHourly = 'private_flat_fee_hourly';
    case CourtAppointed = 'court_appointed';
    case ProBono = 'pro_bono';

    public function label(): string
    {
        return match ($this) {
            self::PrivateFlatFee => 'Private — flat fee',
            self::PrivateHourly => 'Private — hourly',
            self::PrivateFlatFeeHourly => 'Private — flat fee + hourly',
            self::CourtAppointed => 'Court-appointed (CPCS)',
            self::ProBono => 'Pro bono',
        };
    }

    /**
     * Whether new time on this matter starts out billable. Time on a flat-fee
     * matter is still worth logging (was the fee worth it?) but isn't charged by the hour.
     */
    public function defaultsToBillable(): bool
    {
        return ! in_array($this, [self::PrivateFlatFee, self::ProBono], true);
    }

    /** Matters billed (at least partly) as one agreed price. */
    public function hasFlatFee(): bool
    {
        return in_array($this, [self::PrivateFlatFee, self::PrivateFlatFeeHourly], true);
    }

    /** Pro bono work is logged and reported, but can never be billed. */
    public function allowsBillableTime(): bool
    {
        return $this !== self::ProBono;
    }
}
