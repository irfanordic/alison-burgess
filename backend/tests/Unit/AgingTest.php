<?php

namespace Tests\Unit;

use App\Support\Aging;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class AgingTest extends TestCase
{
    public function test_days_overdue_counts_calendar_days_after_the_due_date(): void
    {
        $this->assertSame(0, Aging::daysOverdue('2026-11-04', '2026-11-04')); // due today: not late yet
        $this->assertSame(0, Aging::daysOverdue('2026-12-01', '2026-11-04')); // not due yet
        $this->assertSame(1, Aging::daysOverdue('2026-11-03', '2026-11-04'));
        $this->assertSame(65, Aging::daysOverdue('2026-08-31', '2026-11-04'));
        $this->assertSame(5, Aging::daysOverdue('2026-12-28', '2027-01-02')); // across a year end
        $this->assertSame(0, Aging::daysOverdue(null, '2026-11-04'));
    }

    #[TestWith([0, 'current'])]
    #[TestWith([1, '1_30'])]
    #[TestWith([30, '1_30'])]
    #[TestWith([31, '31_60'])]
    #[TestWith([60, '31_60'])]
    #[TestWith([61, '61_90'])]
    #[TestWith([90, '61_90'])]
    #[TestWith([91, '90_plus'])]
    public function test_buckets_have_no_gaps_at_their_edges(int $days, string $bucket): void
    {
        $this->assertSame($bucket, Aging::bucket($days));
    }
}
