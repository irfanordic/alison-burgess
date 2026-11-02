<?php

namespace App\Models;

use App\Enums\EmailFilingStatus;
use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A thread on a matter: suggested by the sync, then filed or dismissed by the mailbox owner. */
class EmailFiling extends Model
{
    use BelongsToFirm;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => EmailFilingStatus::class,
            'decided_at' => 'immutable_datetime',
        ];
    }

    /**
     * What $user may see: filed threads (the case file is shared with the firm),
     * plus suggestions from their own mailbox. Someone else's unconfirmed
     * suggestions stay private: the match might be a personal email.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('status', EmailFilingStatus::Filed)
            ->orWhere(fn (Builder $query) => $query
                ->where('status', EmailFilingStatus::Suggested)
                ->whereHas('thread', fn (Builder $thread) => $thread->where('owner_user_id', $user->id))));
    }

    /** @return BelongsTo<Matter, $this> */
    public function matter(): BelongsTo
    {
        return $this->belongsTo(Matter::class);
    }

    /** @return BelongsTo<EmailThread, $this> */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(EmailThread::class, 'email_thread_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
