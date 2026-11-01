<?php

namespace App\Http\Resources;

use App\Models\TimeEntry;
use App\Support\BillableTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TimeEntry
 */
class TimeEntryResource extends JsonResource
{
    /**
     * Rates and amounts are financial information: only people who can see
     * billing get them (a paralegal sees the hours, not what they're worth).
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $seesBilling = $user->can('view-billing');

        return [
            'id' => $this->id,
            'matter_id' => $this->matter_id,
            'matter' => $this->whenLoaded('matter', fn () => [
                'id' => $this->matter->id,
                'reference' => $this->matter->reference,
                'title' => $this->matter->title,
                'payer_type' => $this->matter->payer_type->value,
            ]),
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            'worked_on' => $this->worked_on->format('Y-m-d'),
            'minutes' => $this->minutes,
            'hours' => BillableTime::hours($this->minutes),
            'description' => $this->description,
            'billable' => $this->billable,
            'rate_cents' => $this->when($seesBilling, $this->rate_cents),
            'amount_cents' => $this->when($seesBilling, fn () => $this->amountCents()),
            // Billed time is locked until it's taken off the draft or the invoice is voided.
            'invoice' => $this->when($seesBilling && $this->isInvoiced(), fn () => [
                'id' => $this->invoice_id,
                'label' => $this->invoice?->label(),
                'status' => $this->invoice?->status->value,
            ]),
            'billed' => $this->isInvoiced(),
            'can_edit' => $this->isEditableBy($user) && ! $this->isInvoiced(),
        ];
    }
}
