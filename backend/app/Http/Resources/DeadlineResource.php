<?php

namespace App\Http\Resources;

use App\Models\Deadline;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Everything a lawyer needs to trust (or question) a deadline: the rule in
 * words, its source, the inputs, and every day that was skipped and why.
 *
 * @mixin Deadline
 */
class DeadlineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $dueOn = $this->due_on?->format('Y-m-d');
        $computedOn = $this->computed_on?->format('Y-m-d');

        return [
            'id' => $this->id,
            'title' => $this->title,
            'status' => $this->status(),
            'owner' => $this->owner->value,
            'owner_label' => $this->owner->label(),
            'due_on' => $dueOn,
            'computed_on' => $computedOn,
            // Negative = overdue. Counted from today in the firm's time zone, not the server's.
            'days_until' => $dueOn === null ? null : (int) CarbonImmutable::parse(BusinessDate::today())->diffInDays($dueOn, false),
            // The lawyer chose a different date than the rule (a note is required then). Not the same as
            // "needs review", where the dates differ because the trigger date changed after confirming.
            'adjusted' => $this->adjustment_note !== null,
            'adjustment_note' => $this->adjustment_note,
            'rule_summary' => $this->ruleSummary(),
            'source_citation' => $this->source_citation,
            // Typed in by a person (e.g. a date the court ordered), not worked out from a rule.
            'manual' => $this->isManual(),
            'rule_verified' => $this->when(! $this->isManual() && $this->relationLoaded('rule'), fn () => $this->rule?->verified_at !== null),
            'trigger' => $this->trigger?->value,
            'trigger_label' => $this->trigger?->label(),
            'trigger_date' => $this->computation['trigger_date'] ?? null,
            'skipped' => $this->computation['skipped'] ?? [],
            'error' => $this->computation['error'] ?? null,
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'confirmed_by' => $this->whenLoaded('confirmer', fn () => $this->confirmer?->name),
        ];
    }
}
