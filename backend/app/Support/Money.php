<?php

namespace App\Support;

/** Whole cents → text, for invoice lines and PDFs. (Integer maths only, like BillableTime.) */
class Money
{
    /** 250050 → "$2,500.50" */
    public static function format(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.'$'.number_format(intdiv($cents, 100)).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
