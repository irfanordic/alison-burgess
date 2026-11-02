<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One email in a thread, as text. Never changed after it's stored. */
class EmailMessage extends Model
{
    use BelongsToFirm;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'to' => 'array',
            'cc' => 'array',
            'attachments' => 'array',
            'sent_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<EmailThread, $this> */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(EmailThread::class, 'email_thread_id');
    }
}
