<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The deadline would land in a year whose court holidays aren't loaded. We
 * refuse to guess: counting a holiday as a business day gives a wrong date.
 */
class MissingHolidayData extends RuntimeException
{
    public static function forYear(string $jurisdiction, int $year): self
    {
        return new self("Court holidays for {$jurisdiction} {$year} aren’t loaded yet, so this date can’t be calculated safely.");
    }
}
