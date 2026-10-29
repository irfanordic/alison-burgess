<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\BelongsToFirm;
use App\Models\Scopes\FirmScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['firm_id', 'invited_by', 'email', 'role', 'token_hash', 'expires_at'])]
class Invitation extends Model
{
    use BelongsToFirm;

    public const LIFETIME_DAYS = 7;

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'expires_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    /** A new random link token. Store only hashToken($token); give the raw token to the invitee. */
    public static function newToken(): string
    {
        return Str::random(48);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Find a still-usable invitation by its link token.
     *
     * The invitee isn't a member of the firm yet, so there is no current firm:
     * we deliberately bypass the tenant scope here — the secret token is what
     * proves they're allowed to see this one invitation.
     */
    public static function findUsableByToken(string $token): ?self
    {
        return static::withoutGlobalScope(FirmScope::class)
            ->where('token_hash', static::hashToken($token))
            ->pending()
            ->first();
    }

    /** @param  Builder<self>  $query */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
