<?php

namespace App\Enums;

enum ConflictDecision: string
{
    /** No conflict: the firm may take the matter. */
    case Clear = 'clear';

    /** A conflict exists: decline the matter. */
    case Conflict = 'conflict';

    /** A conflict exists but the affected clients gave informed, written consent. */
    case Waived = 'waived';

    public function requiresNote(): bool
    {
        return $this !== self::Clear;
    }
}
