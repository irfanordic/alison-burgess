<?php

namespace App\Listeners;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

/**
 * Writes security-relevant authentication events to the audit log.
 * Laravel discovers these handle* methods automatically from their type hints.
 */
class RecordAuthenticationEvents
{
    public function handleLogin(Login $event): void
    {
        if ($event->user instanceof User) {
            Audit::record('auth.login', $event->user, actor: $event->user);
        }
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user instanceof User) {
            Audit::record('auth.logout', $event->user, actor: $event->user);
        }
    }

    public function handleFailed(Failed $event): void
    {
        $user = $event->user instanceof User ? $event->user : null;

        // Never store the attempted password — only which account was targeted.
        Audit::record(
            'auth.login_failed',
            $user,
            metadata: ['email' => $event->credentials['email'] ?? null],
            actor: null,
            firmId: $user?->current_firm_id,
        );
    }

    /** Someone chose a new password through the emailed link. */
    public function handlePasswordReset(PasswordReset $event): void
    {
        if ($event->user instanceof User) {
            Audit::record('auth.password_reset', $event->user, actor: $event->user);
        }
    }

    public function handleTwoFactorConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        Audit::record('auth.two_factor_enabled', $event->user, actor: $event->user);
    }

    public function handleTwoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        Audit::record('auth.two_factor_disabled', $event->user, actor: $event->user);
    }

    public function handleRecoveryCodesGenerated(RecoveryCodesGenerated $event): void
    {
        Audit::record('auth.recovery_codes_generated', $event->user, actor: $event->user);
    }
}
