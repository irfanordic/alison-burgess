<?php

namespace App\Enums;

/**
 * A user's role inside one firm. The permission matrix lives here so it is
 * defined once and shared by the gates (backend) and /api/me (frontend).
 */
enum Role: string
{
    case Owner = 'owner';
    case Lawyer = 'lawyer';
    case Paralegal = 'paralegal';

    /** Every ability the app checks. Each one is registered as a Gate. */
    public const ABILITIES = [
        'view-billing',
        'confirm-deadlines',
        'decide-conflicts',
        'manage-members',
        'manage-pipelines',
        'manage-firm-settings',
        'view-audit-log',
        'export-firm-data',
    ];

    /** @return list<string> */
    public function abilities(): array
    {
        return match ($this) {
            self::Owner => self::ABILITIES,
            self::Lawyer => ['view-billing', 'confirm-deadlines', 'decide-conflicts'],
            self::Paralegal => [],
        };
    }

    public function allows(string $ability): bool
    {
        return in_array($ability, $this->abilities(), true);
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
