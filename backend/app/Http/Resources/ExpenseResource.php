<?php

namespace App\Http\Resources;

use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Expense
 */
class ExpenseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'matter_id' => $this->matter_id,
            'incurred_on' => $this->incurred_on->format('Y-m-d'),
            'description' => $this->description,
            'amount_cents' => $this->amount_cents,
            'pass_through' => $this->pass_through,
            'billable' => $this->billable,
            'invoice' => $this->whenLoaded('invoice', fn () => $this->invoice
                ? ['id' => $this->invoice->id, 'label' => $this->invoice->label(), 'status' => $this->invoice->status->value]
                : null),
            'can_edit' => ! $this->isInvoiced(),
        ];
    }
}
