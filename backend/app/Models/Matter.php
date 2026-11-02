<?php

namespace App\Models;

use App\Actions\ApplyDeadlineRules;
use App\Enums\InvoiceLineKind;
use App\Enums\InvoiceStatus;
use App\Enums\PayerType;
use App\Enums\PracticeArea;
use App\Models\Concerns\BelongsToFirm;
use App\Support\BusinessDate;
use Database\Factories\MatterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'title', 'practice_area', 'payer_type', 'rate_tier_id', 'flat_fee_cents', 'responsible_user_id',
    'conflict_check_id', 'docket_number', 'description', 'opened_on',
])]
class Matter extends Model
{
    /** @use HasFactory<MatterFactory> */
    use BelongsToFirm, HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    /**
     * Mirrors the column default. Without it, a freshly created model says
     * status = null until it's re-read, because Postgres filled in the default.
     */
    protected $attributes = ['status' => self::STATUS_OPEN];

    protected function casts(): array
    {
        return [
            'practice_area' => PracticeArea::class,
            'payer_type' => PayerType::class,
            'flat_fee_cents' => 'integer',
            'opened_on' => 'date:Y-m-d',
            'closed_on' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Matter $matter): void {
            $matter->assignReference();
            $matter->stage_id ??= $matter->firstStageId();
        });

        // History starts with the stage the matter was opened in.
        // Entering that first stage also adds its deadlines.
        static::created(function (Matter $matter): void {
            if ($matter->stage_id !== null) {
                $stage = Stage::withoutGlobalScopes()->findOrFail($matter->stage_id);

                StageChange::create([
                    'firm_id' => $matter->firm_id,
                    'matter_id' => $matter->id,
                    'to_stage_id' => $stage->id,
                    'to_name' => $stage->name,
                    'changed_by' => Auth::id(),
                ]);

                app(ApplyDeadlineRules::class)->enteredStage($matter, $stage, Auth::user());
            }
        });
    }

    /**
     * Gives the matter the firm's next number for the year, e.g. "2026-0007".
     *
     * Two people opening matters at the same moment could both read "6" and both
     * pick "7". Locking the firm's row makes the second request wait until the
     * first has saved; the unique index is the final safety net.
     */
    private function assignReference(): void
    {
        $this->year ??= (int) ($this->opened_on?->format('Y') ?? BusinessDate::now()->format('Y'));

        DB::table('firms')->where('id', $this->firm_id)->lockForUpdate()->first();

        $last = static::withoutGlobalScopes()
            ->where('firm_id', $this->firm_id)
            ->where('year', $this->year)
            ->max('sequence');

        $this->sequence = ((int) $last) + 1;
        $this->reference = sprintf('%d-%04d', $this->year, $this->sequence);
    }

    /** The first stage of this matter's practice area in its firm. */
    public function firstStageId(): ?int
    {
        return Stage::withoutGlobalScopes()
            ->where('firm_id', $this->firm_id)
            ->forArea($this->practice_area)
            ->value('id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    /** @param  Builder<self>  $query */
    public function scopeSearch(Builder $query, string $term): void
    {
        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(function (Builder $query) use ($like) {
            $query->where('title', 'ilike', $like)
                ->orWhere('reference', 'ilike', $like)
                ->orWhere('docket_number', 'ilike', $like)
                ->orWhereHas('participants.contact', fn (Builder $query) => $query->where('display_name', 'ilike', $like));
        });
    }

    /** @return HasMany<MatterParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(MatterParticipant::class);
    }

    /** @return BelongsTo<Stage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    /** @return HasMany<StageChange, $this> */
    public function stageChanges(): HasMany
    {
        return $this->hasMany(StageChange::class);
    }

    /** @return HasMany<Deadline, $this> */
    public function deadlines(): HasMany
    {
        return $this->hasMany(Deadline::class);
    }

    /** @return HasMany<Event, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /** @return HasMany<EmailFiling, $this> */
    public function emailFilings(): HasMany
    {
        return $this->hasMany(EmailFiling::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return HasMany<TimeEntry, $this> */
    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    /** @return BelongsTo<RateTier, $this> */
    public function rateTier(): BelongsTo
    {
        return $this->belongsTo(RateTier::class);
    }

    /**
     * The hourly rate new time on this matter starts with: the matter's tier,
     * else the firm's default tier, else 0 (no rates set up yet).
     */
    public function defaultRateCents(): int
    {
        $tier = $this->rateTier ?? RateTier::firmDefault();

        return $tier?->hourly_rate_cents ?? 0;
    }

    /** @return HasMany<Expense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Why this matter can't have a client invoice, or null if it can.
     * CPCS pays court-appointed work (a separate export, later); pro bono is never billed.
     */
    public function whyNotInvoiceable(): ?string
    {
        return match ($this->payer_type) {
            PayerType::CourtAppointed => 'Court-appointed work is paid by CPCS, not the client, so it isn’t invoiced here.',
            PayerType::ProBono => 'Pro bono matters are never invoiced.',
            default => null,
        };
    }

    /** How much of the flat fee is already on invoices (drafts and issued, not voided). */
    public function flatFeeInvoicedCents(): int
    {
        return (int) InvoiceLine::query()
            ->where('kind', InvoiceLineKind::FlatFee)
            ->whereHas('invoice', fn (Builder $query) => $query->where('matter_id', $this->id)->where('status', '!=', InvoiceStatus::Void))
            ->sum('amount_cents');
    }

    /** The part of the agreed flat fee not invoiced yet (0 if the matter has none). */
    public function flatFeeRemainingCents(): int
    {
        if (! $this->payer_type->hasFlatFee() || $this->flat_fee_cents === null) {
            return 0;
        }

        return max(0, $this->flat_fee_cents - $this->flatFeeInvoicedCents());
    }

    /** @return HasMany<MatterKeyDate, $this> */
    public function keyDates(): HasMany
    {
        return $this->hasMany(MatterKeyDate::class);
    }

    /** @return BelongsTo<User, $this> */
    public function responsibleUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /** @return BelongsTo<ConflictCheck, $this> */
    public function conflictCheck(): BelongsTo
    {
        return $this->belongsTo(ConflictCheck::class);
    }
}
