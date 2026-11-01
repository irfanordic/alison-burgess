<?php

namespace Tests\Unit;

use App\Enums\TimeRounding;
use App\Support\BillableTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BillableTimeTest extends TestCase
{
    /** @return array<string, array{int, TimeRounding, int}> */
    public static function roundings(): array
    {
        return [
            'up: 1 second is one step' => [1, TimeRounding::Up, 6],
            'up: exactly 6 minutes stays' => [360, TimeRounding::Up, 6],
            'up: 6 min 1 s goes to 12' => [361, TimeRounding::Up, 12],
            'up: 47 minutes → 48' => [47 * 60, TimeRounding::Up, 48],
            'nearest: 2 min 59 s → one step (never zero)' => [179, TimeRounding::Nearest, 6],
            'nearest: 8 min 59 s → 6' => [539, TimeRounding::Nearest, 6],
            'nearest: 9 minutes (halfway) → 12' => [540, TimeRounding::Nearest, 12],
            'down: 11 min 59 s → 6' => [719, TimeRounding::Down, 6],
            'down: under 6 minutes is still one step' => [200, TimeRounding::Down, 6],
            'down: 24 hours stays 24 hours' => [86400, TimeRounding::Down, 1440],
        ];
    }

    #[DataProvider('roundings')]
    public function test_seconds_round_to_tenths_of_an_hour(int $seconds, TimeRounding $rounding, int $expectedMinutes): void
    {
        $this->assertSame($expectedMinutes, BillableTime::roundSeconds($seconds, $rounding));
    }

    public function test_typed_in_minutes_follow_the_same_rule(): void
    {
        $this->assertSame(48, BillableTime::roundMinutes(43, TimeRounding::Up));
        $this->assertSame(42, BillableTime::roundMinutes(43, TimeRounding::Nearest));
    }

    public function test_amounts_are_whole_cents_rounded_half_up(): void
    {
        $this->assertSame(32500, BillableTime::amountCents(78, 25000));  // 1.3 h × $250
        $this->assertSame(1256, BillableTime::amountCents(6, 12555));    // 0.1 h × $125.55 = 1255.5¢
        $this->assertSame(1255, BillableTime::amountCents(6, 12554));    // 1255.4¢
        $this->assertSame(0, BillableTime::amountCents(120, 0));
    }

    public function test_minutes_are_shown_as_hours_with_one_decimal(): void
    {
        $this->assertSame('0.1', BillableTime::hours(6));
        $this->assertSame('1.0', BillableTime::hours(60));
        $this->assertSame('1.3', BillableTime::hours(78));
        $this->assertSame('24.0', BillableTime::hours(1440));
        $this->assertSame('0.0', BillableTime::hours(0));
    }
}
