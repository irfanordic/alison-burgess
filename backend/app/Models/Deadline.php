<?php

namespace App\Models;

use App\Enums\DayCount;
use App\Enums\DeadlineOwner;
use App\Enums\TriggerDate;
use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'firm_id', 'matter_id', 'deadline_rule_id', 'title', 'owner', 'source_citation',
    'trigger', 'offset_days', 'day_count', 'jurisdiction', 'computed_on', 'due_on', 'computation',
])]
class Deadline extends Model
{
    use BelongsToFirm;

    public const STATUS_NEEDS_DATE = 'needs_date';

    public const STATUS_UNCONFIRMED = 'unconfirmed';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_NEEDS_REVIEW = 'needs_review';

    protected $attributes = ['needs_review' => false];

    protected function casts(): array
    {
        return [
            'owner' => DeadlineOwner::class,
            'trigger' => TriggerDate::class,
            'day_count' => DayCount::class,
            'computed_on' => 'date:Y-m-d',
            'due_on' => 'date:Y-m-d',
            'computation' => 'array',
            'confirmed_at' => 'immutable_datetime',
            'needs_review' => 'boolean',
        ];
    }

    /** Entered by hand (a court-ordered date), not computed from a deadline rule. */
    public function isManual(): bool
    {
        return $this->deadline_rule_id === null && $this->trigger === null;
    }

    public function status(): string
    {
        return match (true) {
            $this->due_on === null => self::STATUS_NEEDS_DATE,
            $this->needs_review => self::STATUS_NEEDS_REVIEW,
            $this->confirmed_at !== null => self::STATUS_CONFIRMED,
            default => self::STATUS_UNCONFIRMED,
        };
    }

    /** "5 business days after petition filed" — the rule in words. */
    public function ruleSummary(): ?string
    {
        if ($this->trigger === null || $this->offset_days === null || $this->day_count === null) {
            return null;
        }

        $days = abs($this->offset_days);
        $unit = $this->day_count === DayCount::Business ? 'business day' : 'calendar day';

        return sprintf('%d %s%s %s %s', $days, $unit, $days === 1 ? '' : 's',
            $this->offset_days < 0 ? 'before' : 'after', mb_strtolower($this->trigger->label()));
    }

    /** @return BelongsTo<Matter, $this> */
    public function matter(): BelongsTo
    {
        return $this->belongsTo(Matter::class);
    }

    /** @return BelongsTo<DeadlineRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(DeadlineRule::class, 'deadline_rule_id');
    }

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
