<?php

namespace App\Enums;

/** How a client paid. */
enum PaymentMethod: string
{
    case Check = 'check';
    case Card = 'card';
    case BankTransfer = 'bank_transfer';
    case Cash = 'cash';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Check => 'Check',
            self::Card => 'Card',
            self::BankTransfer => 'Bank transfer',
            self::Cash => 'Cash',
            self::Other => 'Other',
        };
    }
}
