<?php

namespace Tests\Unit;

use App\Enums\DayCount;
use App\Exceptions\MissingHolidayData;
use App\Support\DeadlineCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The deadline engine must be right every time (PRD §10: "covering holidays,
 * weekends, month/year boundaries"). Each case was counted by hand on a calendar.
 */
class DeadlineCalculatorTest extends TestCase
{
    private function calculator(array $years = [2026, 2027]): DeadlineCalculator
    {
        return new DeadlineCalculator('MA', [
            '2026-11-11' => 'Veterans Day',
            '2026-11-26' => 'Thanksgiving Day',
            '2026-12-25' => 'Christmas Day',
            '2027-01-01' => 'New Year’s Day',
            '2027-07-05' => 'Independence Day (observed)',
        ], $years);
    }

    /** @return array<string, array{string, int, DayCount, string, list<string>}> */
    public static function cases(): array
    {
        return [
            // trigger, offset, count, expected, skipped days
            'commitment hearing skips two weekends and Veterans Day' => ['2026-11-06', 5, DayCount::Business, '2026-11-16', ['2026-11-07', '2026-11-08', '2026-11-11', '2026-11-14', '2026-11-15']],
            'the filing day itself never counts' => ['2026-10-26', 5, DayCount::Business, '2026-11-02', ['2026-10-31', '2026-11-01']],
            'filed on a Saturday: counting starts Monday' => ['2026-10-31', 5, DayCount::Business, '2026-11-06', ['2026-11-01']],
            'across the new year (holiday + weekend)' => ['2026-12-30', 5, DayCount::Business, '2027-01-07', ['2027-01-01', '2027-01-02', '2027-01-03']],
            'Sunday holiday observed on Monday' => ['2027-07-01', 2, DayCount::Business, '2027-07-06', ['2027-07-03', '2027-07-04', '2027-07-05']],
            'business days backwards' => ['2026-11-16', -3, DayCount::Business, '2026-11-10', ['2026-11-15', '2026-11-14', '2026-11-11']],
            'calendar days landing on a weekday' => ['2026-09-01', 59, DayCount::Calendar, '2026-10-30', []],
            'calendar days landing on Saturday move to Monday' => ['2026-09-01', 60, DayCount::Calendar, '2026-11-02', ['2026-10-31', '2026-11-01']],
            'calendar days landing on Christmas (Friday) move to Monday' => ['2026-11-25', 30, DayCount::Calendar, '2026-12-28', ['2026-12-25', '2026-12-26', '2026-12-27']],
            '"7 days before" landing on a holiday moves earlier' => ['2026-11-18', -7, DayCount::Calendar, '2026-11-10', ['2026-11-11']],
            'month boundary in February' => ['2027-02-24', 5, DayCount::Business, '2027-03-03', ['2027-02-27', '2027-02-28']],
            'zero days on a Sunday means the next business day' => ['2026-11-01', 0, DayCount::Calendar, '2026-11-02', ['2026-11-01']],
        ];
    }

    #[DataProvider('cases')]
    public function test_it_counts_like_a_court(string $trigger, int $offset, DayCount $count, string $expected, array $skipped): void
    {
        $result = $this->calculator()->compute($trigger, $offset, $count);

        $this->assertSame($expected, $result['date']);
        $this->assertSame($skipped, array_column($result['skipped'], 'date'));
    }

    public function test_it_explains_each_skipped_day(): void
    {
        $result = $this->calculator()->compute('2026-11-06', 5, DayCount::Business);

        $this->assertSame([
            ['date' => '2026-11-07', 'reason' => 'Saturday'],
            ['date' => '2026-11-08', 'reason' => 'Sunday'],
            ['date' => '2026-11-11', 'reason' => 'Veterans Day'],
            ['date' => '2026-11-14', 'reason' => 'Saturday'],
            ['date' => '2026-11-15', 'reason' => 'Sunday'],
        ], $result['skipped']);
    }

    public function test_it_refuses_to_guess_when_a_years_holidays_are_missing(): void
    {
        $this->expectException(MissingHolidayData::class);
        $this->expectExceptionMessage('MA 2027');

        // Only 2026 loaded; the count runs into January 2027.
        $this->calculator([2026])->compute('2026-12-30', 5, DayCount::Business);
    }
}
