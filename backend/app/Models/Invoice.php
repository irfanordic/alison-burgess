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
            'issued_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === InvoiceStatus::Draft;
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
