<?php

namespace App\Actions;

use App\Enums\InvoiceLineKind;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Matter;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a matter's unbilled work into a draft invoice.
 *
 * Every time entry and expense put on the draft is marked with its invoice_id,
 * which locks it: it can't be edited, deleted or put on a second invoice until
 * it's removed from the draft or the invoice is voided.
 */
class CreateInvoiceDraft
{
    /**
     * @param  list<int>|null  $timeEntryIds  null = all unbilled billable time
     * @param  list<int>|null  $expenseIds  null = all unbilled billable expenses
     * @param  int|null  $flatFeeCents  null = whatever is left of the flat fee
     */
    public function handle(Matter $matter, User $user, ?array $timeEntryIds = null, ?array $expenseIds = null, ?int $flatFeeCents = null, ?string $notes = null): Invoice
    {
        return DB::transaction(function () use ($matter, $user, $timeEntryIds, $expenseIds, $flatFeeCents, $notes) {
            // One invoice at a time per matter: a second request waits here, then sees
            // the first one's items as already billed and the flat fee as already used.
            Matter::query()->whereKey($matter->id)->lockForUpdate()->first();

            $entries = $this->pick(TimeEntry::query()->with('user:id,name'), $matter, $timeEntryIds, 'time_entry_ids', 'worked_on');
            $expenses = $this->pick(Expense::query(), $matter, $expenseIds, 'expense_ids', 'incurred_on');
            $flatFee = $this->flatFee($matter, $flatFeeCents);

            if ($entries->isEmpty() && $expenses->isEmpty() && $flatFee === 0) {
                throw ValidationException::withMessages(['items' => 'There’s nothing unbilled on this matter to put on an invoice.']);
            }

            $invoice = new Invoice(['notes' => $notes]);
            $invoice->forceFill(['matter_id' => $matter->id, 'created_by' => $user->id])->save();

            $position = 0;
            $add = function (array $line) use ($invoice, &$position): void {
                $invoice->lines()->create($line + ['position' => ++$position]);
            };

            if ($flatFee > 0) {
                $add([
                    'kind' => InvoiceLineKind::FlatFee,
                    'description' => $flatFee === $matter->flat_fee_cents
                        ? "Flat fee: {$matter->title}"
                        : "Flat fee: {$matter->title} (installment, of ".Money::format($matter->flat_fee_cents).' total)',
                    'amount_cents' => $flatFee,
                ]);
            }

            foreach ($entries as $entry) {
                $add([
                    'kind' => InvoiceLineKind::Time,
                    'date' => $entry->worked_on,
                    'description' => $entry->description,
                    'timekeeper' => $entry->user->name,
                    'minutes' => $entry->minutes,
                    'rate_cents' => $entry->rate_cents,
                    'amount_cents' => $entry->amountCents(),
                    'time_entry_id' => $entry->id,
                ]);
            }

            // Ordinary expenses first, then pass-through costs in their own section.
            foreach ($expenses->sortBy(fn (Expense $expense) => $expense->pass_through ? 1 : 0, SORT_REGULAR)->values() as $expense) {
                $add([
                    'kind' => $expense->pass_through ? InvoiceLineKind::PassThrough : InvoiceLineKind::Expense,
                    'date' => $expense->incurred_on,
                    'description' => $expense->description,
                    'amount_cents' => $expense->amount_cents,
                    'expense_id' => $expense->id,
                ]);
            }

            TimeEntry::query()->whereKey($entries->modelKeys())->update(['invoice_id' => $invoice->id]);
            Expense::query()->whereKey($expenses->modelKeys())->update(['invoice_id' => $invoice->id]);
            $invoice->recalculate();

            Audit::record('invoice.drafted', $invoice, after: [
                'matter_id' => $matter->id,
                'time_entries' => $entries->count(),
                'expenses' => $expenses->count(),
                'flat_fee_cents' => $flatFee,
                'total_cents' => $invoice->total_cents,
            ], actor: $user);

            return $invoice;
        });
    }

    /**
     * Billable, unbilled items of this matter: all of them, or exactly the ones asked for.
     * Locked (FOR UPDATE) so nobody edits them while they're being put on the invoice.
     *
     * @template T of TimeEntry|Expense
     *
     * @param  Builder<T>  $query
     * @param  list<int>|null  $ids
     * @return Collection<int, T>
     */
    private function pick($query, Matter $matter, ?array $ids, string $field, string $dateColumn): Collection
    {
        $items = $query
            ->where('matter_id', $matter->id)
            ->where('billable', true)
            ->whereNull('invoice_id')
            ->when($ids !== null, fn ($query) => $query->whereKey($ids))
            ->orderBy($dateColumn)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($ids !== null && $items->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages([$field => 'Some of the chosen items are already billed, not billable, or belong to another matter.']);
        }

        return $items;
    }

    private function flatFee(Matter $matter, ?int $requested): int
    {
        $remaining = $matter->flatFeeRemainingCents();

        if (! $matter->payer_type->hasFlatFee()) {
            if ($requested) {
                throw ValidationException::withMessages(['flat_fee_cents' => 'This matter isn’t billed with a flat fee.']);
            }

            return 0;
        }

        if ($requested !== null && $matter->flat_fee_cents === null) {
            throw ValidationException::withMessages(['flat_fee_cents' => 'Set the matter’s flat fee first (Edit matter).']);
        }

        if ($requested !== null && $requested > $remaining) {
            throw ValidationException::withMessages(['flat_fee_cents' => 'Only '.Money::format($remaining).' of the flat fee is left to bill.']);
        }

        return $requested ?? $remaining;
    }
}
