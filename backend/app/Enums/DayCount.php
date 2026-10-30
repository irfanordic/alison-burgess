<?php

namespace App\Enums;

enum DayCount: string
{
    /** Every day counts; if the last day isn't a business day, it moves to the next one. */
    case Calendar = 'calendar';

    /** Only weekdays that aren't court holidays count. */
    case Business = 'business';
}
