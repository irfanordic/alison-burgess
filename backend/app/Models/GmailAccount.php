<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A member's connected Google account. The tokens open their mailbox, so they
 * are encrypted in the database (the `encrypted` cast) and never sent to the browser.
 */
#[Hidden(['access_token', 'refresh_token'])]
class GmailAccount extends Model
{
    use BelongsToFirm;

    /** Set only by the OAuth callback and the sync, never from request input. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'immutable_datetime',
            'last_synced_at' => 'immutable_datetime',
            'needs_reconnect_at' => 'immutable_datetime',
        ];
    }

    public function needsReconnect(): bool
    {
        return $this->needs_reconnect_at !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<EmailThread, $this> */
    public function threads(): HasMany
    {
        return $this->hasMany(EmailThread::class);
    }
}
