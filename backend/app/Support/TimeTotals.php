<?php

namespace App\Support;

use App\Models\TimeEntry;
use Illuminate\Support\Collection;

/** Hours (and, for billing, amounts) summed over a list of time entries. */
class TimeTotals
{
    /**
     * @param  Collection<int, TimeEntry>  $entries
     * @return array<string, int|string>
     */
    public static function for(Collection $entries, bool $withAmounts): array
    {
        $billable = $entries->where('billable', true);
        $minutes = (int) $entries->sum('minutes');
        $billableMinutes = (int) $billable->sum('minutes');

        $totals = [
            'minutes' => $minutes,
            'hours' => BillableTime::hours($minutes),
            'billable_minutes' => $billableMinutes,
            'billable_hours' => BillableTime::hours($billableMinutes),
        ];

        if ($withAmounts) {
            // Each entry is rounded to the cent first, then added up: the total always equals the sum of the lines.
            $totals['billable_amount_cents'] = (int) $billable->sum(fn (TimeEntry $entry) => $entry->amountCents());
        }

        return $totals;
    }
}
