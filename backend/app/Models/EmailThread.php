<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A Gmail conversation we keep because someone on a matter is part of it. */
class EmailThread extends Model
{
    use BelongsToFirm;

    /** Written by the sync from Gmail's data, never from request input. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['last_message_at' => 'immutable_datetime'];
    }

    /** Oldest first, like reading a conversation. @return HasMany<EmailMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class)->orderBy('sent_at')->orderBy('id');
    }

    /** For the one-line preview in lists. @return HasOne<EmailMessage, $this> */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(EmailMessage::class)->ofMany('sent_at', 'max');
    }

    /** @return HasMany<EmailFiling, $this> */
    public function filings(): HasMany
    {
        return $this->hasMany(EmailFiling::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }
}
