<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Everything except notes is set by the invoice actions, never from request input. */
#[Fillable(['notes'])]
class Invoice extends Model
{
    use BelongsToFirm;

    /** Mirrors the column default. */
    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'issued_on' => 'date:Y-m-d',
            'due_on' => 'date:Y-m-d',
            'firm_details' => 'array',
            'fees_cents' => 'integer',
            'expenses_cents' => 'integer',
            'pass_through_cents' => 'integer',
            'total_cents' => 'integer',
            'paid_cents' => 'integer',
            'issued_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === InvoiceStatus::Draft;
    }

    /** What's still owed. */
    public function balanceCents(): int
    {
        return $this->total_cents - $this->paid_cents;
    }

    /** Issued and not void: payments can be recorded against it. */
    public function isOpenForPayment(): bool
    {
        return in_array($this->status, [InvoiceStatus::Sent, InvoiceStatus::PartiallyPaid, InvoiceStatus::Paid], true);
    }

    /**
     * Re-add the payments and set the status from the result. The status is never
     * set by hand: it always follows the money (nothing paid → sent, some → partially
     * paid, all → paid).
     */
    public function refreshPaymentStatus(): void
    {
        $this->paid_cents = (int) $this->payments()->sum('amount_cents');
        $this->status = match (true) {
            $this->paid_cents === 0 => InvoiceStatus::Sent,
            $this->paid_cents < $this->total_cents => InvoiceStatus::PartiallyPaid,
            default => InvoiceStatus::Paid,
        };
        $this->save();
    }

    /** "INV-2026-0001", or "Draft" before it's issued. */
    public function label(): string
    {
        return $this->number ?? 'Draft';
    }

    /**
     * Totals are always worked out here from the lines, never typed in or sent
     * by the browser. Each section is the sum of its (whole-cent) lines.
     */
    public function recalculate(): void
    {
        $lines = $this->lines()->get(['kind', 'amount_cents']);
        $sum = fn (string $section) => (int) $lines->filter(fn (InvoiceLine $line) => $line->kind->section() === $section)->sum('amount_cents');

        $this->forceFill([
            'fees_cents' => $sum('fees'),
            'expenses_cents' => $sum('expenses'),
            'pass_through_cents' => $sum('pass_through'),
        ]);
        $this->total_cents = $this->fees_cents + $this->expenses_cents + $this->pass_through_cents;
        $this->save();
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('received_on')->orderBy('id');
    }

    /** @return BelongsTo<Matter, $this> */
    public function matter(): BelongsTo
    {
        return $this->belongsTo(Matter::class);
    }

    /** @return HasMany<TimeEntry, $this> */
    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    /** @return HasMany<Expense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
}
