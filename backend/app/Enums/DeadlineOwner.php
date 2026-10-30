<?php

namespace App\Enums;

/**
 * Whose job the deadline is. "Other party" deadlines (e.g. the guardian's care
 * plan) are tracked so we notice if they're missed, without being our task.
 */
enum DeadlineOwner: string
{
    case Us = 'us';
    case OtherParty = 'other_party';

    public function label(): string
    {
        return match ($this) {
            self::Us => 'Us',
            self::OtherParty => 'Other party',
        };
    }
}
