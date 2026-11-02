<?php

namespace App\Support\Gmail;

use App\Exceptions\GmailAccessRevoked;
use App\Models\GmailAccount;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * A working access token for a connected mailbox, renewed first if it has
 * expired. Used by the sync, by manual filing and by attachment saving.
 */
class GmailAccessToken
{
    public function __construct(private Gmail $gmail) {}

    /**
     * Null when Google no longer accepts us: the account is then marked
     * "needs reconnecting" (and audited) so nobody keeps retrying.
     */
    public function for(GmailAccount $account): ?string
    {
        if ($account->needsReconnect()) {
            return null;
        }
        if ($account->token_expires_at->isFuture()) {
            return $account->access_token;
        }

        try {
            $tokens = $this->gmail->refresh($account->refresh_token);
        } catch (GmailAccessRevoked) {
            DB::transaction(function () use ($account) {
                $account->forceFill(['needs_reconnect_at' => now()])->save();
                Audit::record('gmail.access_lost', $account, metadata: ['email' => $account->email], actor: $account->user, firmId: $account->firm_id);
            });

            return null;
        }

        $account->forceFill([
            'access_token' => $tokens->accessToken,
            'token_expires_at' => $tokens->expiresAt,
            // Google sometimes hands out a new refresh token; the old one then stops working.
            'refresh_token' => $tokens->refreshToken ?? $account->refresh_token,
        ])->save();

        return $tokens->accessToken;
    }
}
