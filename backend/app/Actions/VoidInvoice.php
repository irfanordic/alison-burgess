<?php

namespace App\Actions;

use App\Enums\InvoiceStatus;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels an issued invoice. It stays in the records with its number (so the
 * sequence has no gap) and its lines, marked void with a reason. Its time and
 * expenses become unbilled again, so they can go on a corrected invoice.
 */
class VoidInvoice
{
    public function handle(Invoice $invoice, User $user, string $reason): Invoice
    {
        return DB::transaction(function () use ($invoice, $user, $reason) {
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($invoice->status !== InvoiceStatus::Sent) {
                throw ValidationException::withMessages(['invoice' => $invoice->isDraft()
                    ? 'A draft isn’t voided, it’s deleted.'
                    : 'An invoice with payments can’t be voided. Delete its payments first if they were recorded by mistake.']);
            }

            TimeEntry::query()->where('invoice_id', $invoice->id)->update(['invoice_id' => null]);
            Expense::query()->where('invoice_id', $invoice->id)->update(['invoice_id' => null]);

            $invoice->forceFill([
                'status' => InvoiceStatus::Void,
                'voided_at' => now(),
                'voided_by' => $user->id,
                'void_reason' => $reason,
            ])->save();

            Audit::record('invoice.voided', $invoice, before: ['status' => 'sent'], after: ['status' => 'void', 'reason' => $reason], actor: $user);

            return $invoice;
        });
    }
}
