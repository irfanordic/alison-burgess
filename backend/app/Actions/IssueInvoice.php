<?php

namespace App\Actions;

use App\Enums\InvoiceStatus;
use App\Enums\ParticipantRole;
use App\Models\Invoice;
use App\Models\MatterParticipant;
use App\Models\User;
use App\Support\Audit;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Draft → sent. Gives the invoice the firm's next number and freezes it.
 *
 * The number is given here, not when the draft is made: drafts get deleted,
 * and numbering drafts would leave gaps (0001, 0002, 0004…). Gaps make an
 * accountant ask "where is invoice 3?", so issued invoices are numbered with none.
 */
class IssueInvoice
{
    public function handle(Invoice $invoice, User $user, ?string $dueOn = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $user, $dueOn) {
            // Re-read under a lock: two clicks on "Issue" must not number it twice.
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (! $invoice->isDraft()) {
                throw ValidationException::withMessages(['invoice' => 'This invoice has already been issued.']);
            }
            if (! $invoice->lines()->exists()) {
                throw ValidationException::withMessages(['invoice' => 'An invoice needs at least one line.']);
            }

            // Same trick as matter references: lock the firm's row so two invoices
            // issued at the same moment can't both take the same number.
            $firm = $invoice->firm()->lockForUpdate()->firstOrFail();
            $today = CarbonImmutable::parse(BusinessDate::today());
            $year = (int) $today->format('Y');
            $sequence = (int) Invoice::query()->where('year', $year)->max('sequence') + 1;

            $invoice->forceFill([
                'status' => InvoiceStatus::Sent,
                'year' => $year,
                'sequence' => $sequence,
                'number' => sprintf('INV-%d-%04d', $year, $sequence),
                'issued_on' => $today->toDateString(),
                'due_on' => $dueOn ?? $today->addDays($firm->invoice_due_days)->toDateString(),
                // Copies, frozen: a later change of address doesn't rewrite a sent invoice.
                'bill_to' => self::billTo($invoice),
                'firm_details' => [
                    'name' => $firm->name,
                    'address' => $firm->invoice_address,
                    'email' => $firm->invoice_email,
                    'phone' => $firm->invoice_phone,
                    'footer' => $firm->invoice_footer,
                ],
                'issued_at' => now(),
                'issued_by' => $user->id,
            ])->save();

            Audit::record('invoice.issued', $invoice, after: [
                'number' => $invoice->number,
                'total_cents' => $invoice->total_cents,
                'due_on' => $invoice->due_on->format('Y-m-d'),
            ], actor: $user);

            return $invoice;
        });
    }

    /** The matter's client(s), and the first client's postal address, as printed text. */
    public static function billTo(Invoice $invoice): string
    {
        $clients = MatterParticipant::query()
            ->where('matter_id', $invoice->matter_id)
            ->where('role', ParticipantRole::Client)
            ->with('contact')
            ->orderBy('id')
            ->get()
            ->pluck('contact')
            ->filter()
            ->unique('id');

        $lines = $clients->pluck('display_name')->all();
        $withAddress = $clients->first(fn ($contact) => $contact->address_line1 || $contact->city);

        if ($withAddress) {
            $cityLine = trim(implode(' ', array_filter([
                $withAddress->city ? $withAddress->city.($withAddress->state ? ',' : '') : null,
                $withAddress->state,
                $withAddress->postal_code,
            ])));
            $lines = [...$lines, ...array_filter([$withAddress->address_line1, $withAddress->address_line2, $cityLine])];
        }

        return implode("\n", $lines);
    }
}
