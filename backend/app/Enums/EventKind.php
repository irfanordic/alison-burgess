<?php

namespace App\Enums;

enum EventKind: string
{
    case Hearing = 'hearing';
    case Meeting = 'meeting';
    case Other = 'other';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
