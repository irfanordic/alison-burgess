<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * "How long has this been owed?" Accountants sort unpaid invoices into
 * buckets by days past their due date: an aging report.
 */
class Aging
{
    /** Bucket keys, in order, with their labels. */
    public const BUCKETS = [
        'current' => 'Not yet due',
        '1_30' => '1–30 days overdue',
        '31_60' => '31–60 days overdue',
        '61_90' => '61–90 days overdue',
        '90_plus' => 'Over 90 days overdue',
    ];

    /** Days past the due date (0 if not due yet). Both are firm-local calendar dates. */
    public static function daysOverdue(?string $dueOn, string $today): int
    {
        if ($dueOn === null) {
            return 0;
        }

        return max(0, (int) CarbonImmutable::parse($dueOn)->diffInDays(CarbonImmutable::parse($today), false));
    }

    public static function bucket(int $daysOverdue): string
    {
        return match (true) {
            $daysOverdue <= 0 => 'current',
            $daysOverdue <= 30 => '1_30',
            $daysOverdue <= 60 => '31_60',
            $daysOverdue <= 90 => '61_90',
            default => '90_plus',
        };
    }
}
