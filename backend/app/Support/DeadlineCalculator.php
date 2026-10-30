<?php

namespace App\Support;

use App\Enums\DayCount;
use App\Exceptions\MissingHolidayData;
use App\Models\Holiday;
use Carbon\CarbonImmutable;

/**
 * Counts days the way courts do (Mass. R. Civ. P. 6(a)):
 *
 * - The trigger day itself never counts ("5 days after Monday" starts on Tuesday).
 * - Business days skip Saturdays, Sundays and court holidays.
 * - Calendar days count every day, but if the last one isn't a business day the
 *   deadline moves on to the next business day. For "N days before" deadlines it
 *   moves earlier instead — the safe direction, since arriving late breaks the rule.
 *
 * Pure: it only knows the holidays it's given, so it's easy to test exhaustively.
 */
class DeadlineCalculator
{
    /**
     * @param  array<string, string>  $holidays  "2026-11-11" => "Veterans Day"
     * @param  list<int>  $coveredYears  years whose holidays are loaded
     */
    public function __construct(
        private readonly string $jurisdiction,
        private readonly array $holidays,
        private readonly array $coveredYears,
    ) {}

    /** A calculator loaded with one jurisdiction's holidays from the database. */
    public static function forJurisdiction(string $jurisdiction): self
    {
        $holidays = Holiday::query()->where('jurisdiction', $jurisdiction)->orderBy('date')->pluck('name', 'date');
        $years = $holidays->keys()->map(fn (string $date) => (int) substr($date, 0, 4))->unique()->values()->all();

        return new self($jurisdiction, $holidays->all(), $years);
    }

    /**
     * @return array{date: string, skipped: list<array{date: string, reason: string}>}
     *
     * @throws MissingHolidayData
     */
    public function compute(string $triggerDate, int $offsetDays, DayCount $dayCount): array
    {
        $direction = $offsetDays < 0 ? -1 : 1;
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $triggerDate);
        $skipped = [];

        if ($dayCount === DayCount::Business) {
            $counted = 0;
            while ($counted < abs($offsetDays)) {
                $date = $date->addDays($direction);
                if (($reason = $this->closedBecause($date)) !== null) {
                    $skipped[] = ['date' => $date->toDateString(), 'reason' => $reason];
                } else {
                    $counted++;
                }
            }
        } else {
            $date = $date->addDays($offsetDays);
        }

        // Landed on a weekend or holiday (calendar days, or a zero offset): keep going.
        while (($reason = $this->closedBecause($date)) !== null) {
            $skipped[] = ['date' => $date->toDateString(), 'reason' => $reason];
            $date = $date->addDays($direction);
        }

        return ['date' => $date->toDateString(), 'skipped' => $skipped];
    }

    /** Why courts are closed that day, or null on a business day. */
    private function closedBecause(CarbonImmutable $date): ?string
    {
        if (! in_array($date->year, $this->coveredYears, true)) {
            throw MissingHolidayData::forYear($this->jurisdiction, $date->year);
        }

        return match (true) {
            $date->isSaturday() => 'Saturday',
            $date->isSunday() => 'Sunday',
            default => $this->holidays[$date->toDateString()] ?? null,
        };
    }
}
