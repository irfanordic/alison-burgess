<?php

namespace Tests\Unit;

use App\Support\ReminderWindow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReminderWindowTest extends TestCase
{
    /** @return array<string, array{int, ?int}> */
    public static function cases(): array
    {
        return [
            'too far away' => [8, null],
            'exactly a week' => [7, 7],
            'missed the 7-day run: still the 7-day reminder' => [5, 7],
            'two days: still in the 7-day window' => [2, 7],
            'tomorrow' => [1, 1],
            'today' => [0, 0],
            'overdue: no email' => [-1, null],
        ];
    }

    #[DataProvider('cases')]
    public function test_it_picks_the_window_we_are_in(int $daysUntil, ?int $expected): void
    {
        $this->assertSame($expected, ReminderWindow::for($daysUntil, [7, 1, 0]));
    }

    public function test_it_works_with_any_offsets_in_any_order(): void
    {
        $this->assertSame(3, ReminderWindow::for(2, [0, 14, 3]));
        $this->assertSame(7, ReminderWindow::for(2, [14, 7]));
    }
}
