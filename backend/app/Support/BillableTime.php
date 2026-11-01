<?php

namespace App\Support;

use App\Enums\TimeRounding;

/**
 * The arithmetic of billing by the hour, in whole numbers only.
 *
 * Lawyers bill in tenths of an hour: 0.1 h = 6 minutes. Every duration we store
 * is a multiple of 6 minutes, and every amount is whole cents. No floats: 0.1 + 0.2
 * is 0.30000000000000004 in floating point, and a bill can't be off by a fraction.
 */
class BillableTime
{
    public const STEP_MINUTES = 6;

    public const MAX_MINUTES = 24 * 60;

    /**
     * Seconds of work → billable minutes, in 6-minute steps, never less than one step.
     * (Starting work on something and stopping a moment later still counts as 0.1 h.)
     */
    public static function roundSeconds(int $seconds, TimeRounding $rounding): int
    {
        $step = self::STEP_MINUTES * 60;

        $steps = match ($rounding) {
            TimeRounding::Up => intdiv($seconds + $step - 1, $step),
            TimeRounding::Nearest => intdiv($seconds + intdiv($step, 2), $step),
            TimeRounding::Down => intdiv($seconds, $step),
        };

        return max(1, $steps) * self::STEP_MINUTES;
    }

    public static function roundMinutes(int $minutes, TimeRounding $rounding): int
    {
        return self::roundSeconds($minutes * 60, $rounding);
    }

    /**
     * What the time is worth at an hourly rate, in cents, rounded half up.
     * 6 minutes at $125.55/h = 1255.5 cents → 1256.
     */
    public static function amountCents(int $minutes, int $hourlyRateCents): int
    {
        return intdiv($minutes * $hourlyRateCents + 30, 60);
    }

    /** 78 minutes → "1.3" (always one decimal place, the way lawyers write it). */
    public static function hours(int $minutes): string
    {
        $tenths = intdiv($minutes, self::STEP_MINUTES);

        return intdiv($tenths, 10).'.'.($tenths % 10);
    }
}
