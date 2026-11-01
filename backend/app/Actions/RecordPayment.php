<?php

namespace App\Actions;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records money received against an invoice, and moves its status along
 * (sent → partially paid → paid). Never accepts more than is still owed.
 */
class RecordPayment
{
    /** @param  array{received_on: string, amount_cents: int, method: string, reference?: string|null, note?: string|null}  $data */
    public function handle(Invoice $invoice, User $user, array $data): Payment
    {
        return DB::transaction(function () use ($invoice, $user, $data) {
            // Lock the invoice: two payments recorded at the same moment (two browser tabs, or
            // a double click) must not both see "$500 owed" and together pay $1,000.
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (! $invoice->isOpenForPayment()) {
                throw ValidationException::withMessages(['invoice' => $invoice->isDraft()
                    ? 'Issue the invoice before recording payments against it.'
                    : 'A void invoice can’t receive payments.']);
            }
            if ($data['received_on'] < $invoice->issued_on->format('Y-m-d')) {
                throw ValidationException::withMessages(['received_on' => 'A payment can’t be dated before the invoice was issued.']);
            }
            if ($data['amount_cents'] > $invoice->balanceCents()) {
                throw ValidationException::withMessages(['amount_cents' => $invoice->balanceCents() === 0
                    ? 'This invoice is already paid in full.'
                    : 'That’s more than the '.Money::format($invoice->balanceCents()).' still owed.']);
            }

            $before = $invoice->status->value;
            $payment = new Payment($data);
            $payment->forceFill(['invoice_id' => $invoice->id, 'recorded_by' => $user->id])->save();
            $invoice->refreshPaymentStatus();

            Audit::record('payment.recorded', $payment, after: [
                'invoice' => $invoice->number,
                'amount_cents' => $payment->amount_cents,
                'received_on' => $payment->received_on->format('Y-m-d'),
                'method' => $payment->method->value,
                'status' => $invoice->status->value,
            ], metadata: ['status_before' => $before], actor: $user);

            return $payment;
        });
    }
}
