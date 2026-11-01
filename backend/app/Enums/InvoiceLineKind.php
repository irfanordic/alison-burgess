<?php

namespace App\Enums;

/** The sections of an invoice, in the order they're printed. */
enum InvoiceLineKind: string
{
    case FlatFee = 'flat_fee';
    case Time = 'time';
    case Expense = 'expense';
    case PassThrough = 'pass_through';

    /** Fees are the lawyer's own charges; the other two are costs. */
    public function section(): string
    {
        return match ($this) {
            self::FlatFee, self::Time => 'fees',
            self::Expense => 'expenses',
            self::PassThrough => 'pass_through',
        };
    }
}
