<?php

namespace App\Actions;

use App\Models\Invitation;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Turns a pending invitation into a membership, for an existing user or a new one.
 */
class AcceptInvitation
{
    /**
     * Returns null if the invitation was used, revoked or expired in the meantime.
     *
     * @param  array{name?: string, password?: string}  $newAccount  Only used when no account exists for the email.
     */
    public function handle(Invitation $invitation, ?User $existingUser, array $newAccount = []): ?User
    {
        return DB::transaction(function () use ($invitation, $existingUser, $newAccount) {
            // Lock the row so two simultaneous clicks can't both accept it.
            $invitation = Invitation::query()
                ->withoutGlobalScopes()
                ->whereKey($invitation->id)
                ->pending()
                ->lockForUpdate()
                ->first();

            if ($invitation === null) {
                return null;
            }

            $user = $existingUser ?? User::create([
                'name' => $newAccount['name'],
                'email' => $invitation->email,
                'password' => Hash::make($newAccount['password']),
            ]);

            $invitation->firm->memberships()->firstOrCreate(
                ['user_id' => $user->id],
                ['role' => $invitation->role],
            );

            $user->forceFill(['current_firm_id' => $invitation->firm_id])->save();
            $invitation->forceFill(['accepted_at' => now()])->save();

            Audit::record('invitation.accepted', $invitation, after: [
                'email' => $invitation->email,
                'role' => $invitation->role->value,
            ], actor: $user, firmId: $invitation->firm_id);

            return $user;
        });
    }
}
