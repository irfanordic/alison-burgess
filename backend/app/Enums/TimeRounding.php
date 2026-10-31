<?php

namespace App\Enums;

/** How a firm turns raw minutes into tenths of an hour (6-minute steps). */
enum TimeRounding: string
{
    case Up = 'up';
    case Nearest = 'nearest';
    case Down = 'down';

    public function label(): string
    {
        return match ($this) {
            self::Up => 'Round up to the next 6 minutes',
            self::Nearest => 'Round to the nearest 6 minutes',
            self::Down => 'Round down to the previous 6 minutes',
        };
    }
}
