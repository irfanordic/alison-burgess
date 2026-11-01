<?php

namespace App\Http\Resources;

use App\Actions\IssueInvoice;
use App\Enums\InvoiceLineKind;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Support\BillableTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Invoice
 */
class InvoiceResource extends JsonResource
{
    /**
     * The list shows the summary; the invoice page also gets the lines (when loaded).
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $firm = $this->firm_details ?? $this->whenLoaded('firm', fn () => [
            'name' => $this->firm->name,
            'address' => $this->firm->invoice_address,
            'email' => $this->firm->invoice_email,
            'phone' => $this->firm->invoice_phone,
            'footer' => $this->firm->invoice_footer,
        ]);

        return [
            'id' => $this->id,
            'label' => $this->label(),
            'number' => $this->number,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'matter' => $this->whenLoaded('matter', fn () => [
                'id' => $this->matter->id,
                'reference' => $this->matter->reference,
                'title' => $this->matter->title,
            ]),
            'issued_on' => $this->issued_on?->format('Y-m-d'),
            'due_on' => $this->due_on?->format('Y-m-d'),
            'fees_cents' => $this->fees_cents,
            'expenses_cents' => $this->expenses_cents,
            'pass_through_cents' => $this->pass_through_cents,
            'total_cents' => $this->total_cents,
            'notes' => $this->notes,
            // A draft shows who it *would* be addressed to today; an issued one shows its frozen copy.
            'bill_to' => $this->when($this->relationLoaded('lines'), fn () => $this->bill_to ?? IssueInvoice::billTo($this->resource)),
            'firm' => $this->when($this->relationLoaded('lines'), $firm),
            'void_reason' => $this->void_reason,
            'voided_at' => $this->voided_at?->toIso8601String(),
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn (InvoiceLine $line) => [
                'id' => $line->id,
                'kind' => $line->kind->value,
                'section' => $line->kind->section(),
                'date' => $line->date?->format('Y-m-d'),
                'description' => $line->description,
                'timekeeper' => $line->timekeeper,
                'hours' => $line->kind === InvoiceLineKind::Time ? BillableTime::hours($line->minutes) : null,
                'rate_cents' => $line->rate_cents,
                'amount_cents' => $line->amount_cents,
            ])),
        ];
    }
}
