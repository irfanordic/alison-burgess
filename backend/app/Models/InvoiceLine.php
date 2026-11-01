<?php

namespace App\Models;

use App\Enums\InvoiceLineKind;
use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of an invoice. Everything on it (date, description, minutes, rate,
 * amount) is a copy, so the invoice reads the same forever, whatever happens
 * to the time entry or expense it came from.
 */
class InvoiceLine extends Model
{
    use BelongsToFirm;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'firm_id'];

    protected function casts(): array
    {
        return [
            'kind' => InvoiceLineKind::class,
            'date' => 'date:Y-m-d',
            'minutes' => 'integer',
            'rate_cents' => 'integer',
            'amount_cents' => 'integer',
        ];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
