<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFirm;
use App\Support\BillableTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Work someone did on a matter. Deleting one only sets deleted_at (SoftDeletes):
 * the app stops showing it, but the row stays as a record of what was claimed.
 */
#[Fillable(['worked_on', 'minutes', 'description', 'billable'])]
class TimeEntry extends Model
{
    use BelongsToFirm, SoftDeletes;

    protected function casts(): array
    {
        return [
            'worked_on' => 'date:Y-m-d',
            'minutes' => 'integer',
            'billable' => 'boolean',
            'rate_cents' => 'integer',
        ];
    }

    public function amountCents(): int
    {
        return BillableTime::amountCents($this->minutes, $this->rate_cents);
    }

    /** On an invoice (draft or issued): locked until it's removed from the draft or the invoice is voided. */
    public function isInvoiced(): bool
    {
        return $this->invoice_id !== null;
    }

    /** People log their own time; whoever handles billing may correct anyone's. */
    public function isEditableBy(User $user): bool
    {
        return $this->user_id === $user->id || $user->can('view-billing');
    }

    /** @return BelongsTo<Matter, $this> */
    public function matter(): BelongsTo
    {
        return $this->belongsTo(Matter::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
