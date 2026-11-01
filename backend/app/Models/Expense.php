<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Money spent on a matter: copies, mileage, or a pass-through cost paid to
 * someone else for the client (court filing fee, newspaper notice).
 */
#[Fillable(['incurred_on', 'description', 'amount_cents', 'pass_through', 'billable'])]
class Expense extends Model
{
    use BelongsToFirm, SoftDeletes;

    protected function casts(): array
    {
        return [
            'incurred_on' => 'date:Y-m-d',
            'amount_cents' => 'integer',
            'pass_through' => 'boolean',
            'billable' => 'boolean',
        ];
    }

    public function isInvoiced(): bool
    {
        return $this->invoice_id !== null;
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
}
