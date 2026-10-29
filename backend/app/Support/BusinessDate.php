<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * "Today" for legal dates (opened on, closed on, deadlines), in the firm's
 * time zone — not the server's UTC.
 *
 * Timestamps stay in UTC. But a date like "opened on" has no time, so it must
 * be the calendar day where the lawyer is: at 9 PM in Boston it's already
 * tomorrow in UTC, and a matter opened then would get the wrong date.
 *
 * Massachusetts-first for now; this becomes a per-firm setting when the app
 * supports other states.
 */
class BusinessDate
{
    public static function timezone(): string
    {
        return config('app.business_timezone');
    }

    public static function now(): Carbon
    {
        return Carbon::now(self::timezone());
    }

    /** Today's date in the firm's time zone, e.g. "2026-10-29". */
    public static function today(): string
    {
        return self::now()->toDateString();
    }
}
