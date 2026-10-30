<?php

namespace App\Actions;

use App\Enums\DayCount;
use App\Enums\TriggerDate;
use App\Exceptions\MissingHolidayData;
use App\Models\Deadline;
use App\Models\DeadlineRule;
use App\Models\Matter;
use App\Models\MatterKeyDate;
use App\Models\Stage;
use App\Models\User;
use App\Support\Audit;
use App\Support\DeadlineCalculator;

/**
 * Turns deadline rules into deadlines on a matter, and keeps them up to date
 * when a trigger date changes.
 *
 * This also runs without a logged-in user (seeders, and later queued jobs), so
 * every query names the firm explicitly instead of relying on the tenant scope.
 * Call it inside the transaction of the change that caused it.
 */
class ApplyDeadlineRules
{
    /** @var array<string, DeadlineCalculator> loaded once per jurisdiction */
    private array $calculators = [];

    /** The matter entered $stage: add deadlines for the rules attached to it. */
    public function enteredStage(Matter $matter, Stage $stage, ?User $actor): void
    {
        $rules = DeadlineRule::withoutGlobalScopes()
            ->where('firm_id', $matter->firm_id)
            ->where('stage_id', $stage->id)
            ->orderBy('id')
            ->get();

        foreach ($rules as $rule) {
            $this->addFromRule($matter, $rule, $actor);
        }
    }

    /**
     * A key date was set or changed: recalculate the deadlines that count from it,
     * then add deadlines for rules that only needed this date.
     */
    public function keyDateChanged(Matter $matter, TriggerDate $trigger, ?User $actor): void
    {
        $existing = Deadline::withoutGlobalScopes()
            ->where('matter_id', $matter->id)
            ->where('trigger', $trigger)
            ->get();

        foreach ($existing as $deadline) {
            $this->recalculate($deadline, $actor);
        }

        $rules = DeadlineRule::withoutGlobalScopes()
            ->where('firm_id', $matter->firm_id)
            ->where('practice_area', $matter->practice_area)
            ->whereNull('stage_id')
            ->where('trigger', $trigger)
            ->orderBy('id')
            ->get();

        foreach ($rules as $rule) {
            $this->addFromRule($matter, $rule, $actor);
        }
    }

    private function addFromRule(Matter $matter, DeadlineRule $rule, ?User $actor): void
    {
        [$computedOn, $computation] = $this->calculate($matter->id, $rule->trigger, $rule->offset_days, $rule->day_count, $rule->jurisdiction);

        // createOrFirst: if the deadline already exists (or another request adds it at
        // the same moment), the unique index wins and we get the existing row back.
        $deadline = Deadline::withoutGlobalScopes()->createOrFirst(
            ['matter_id' => $matter->id, 'deadline_rule_id' => $rule->id],
            [
                'firm_id' => $matter->firm_id,
                'title' => $rule->name,
                'owner' => $rule->owner,
                'source_citation' => $rule->source_citation,
                'trigger' => $rule->trigger,
                'offset_days' => $rule->offset_days,
                'day_count' => $rule->day_count,
                'jurisdiction' => $rule->jurisdiction,
                'computed_on' => $computedOn,
                'due_on' => $computedOn,
                'computation' => $computation,
            ],
        );

        if ($deadline->wasRecentlyCreated) {
            Audit::record('deadline.created', $deadline,
                after: ['title' => $deadline->title, 'due_on' => $computedOn, 'matter_id' => $matter->id],
                actor: $actor, firmId: $matter->firm_id);
        }
    }

    /**
     * Unconfirmed deadlines simply follow the rule. Confirmed ones keep the date the
     * lawyer confirmed, but are flagged for review if the rule's answer changed.
     */
    private function recalculate(Deadline $deadline, ?User $actor): void
    {
        [$computedOn, $computation] = $this->calculate($deadline->matter_id, $deadline->trigger, $deadline->offset_days, $deadline->day_count, $deadline->jurisdiction);

        $before = ['computed_on' => $deadline->computed_on?->format('Y-m-d'), 'due_on' => $deadline->due_on?->format('Y-m-d')];
        $dateChanged = $computedOn !== $before['computed_on'];

        $deadline->computed_on = $computedOn;
        $deadline->computation = $computation;

        if ($deadline->confirmed_at === null) {
            $deadline->due_on = $computedOn;
        } elseif ($dateChanged) {
            $deadline->needs_review = true;
        }

        if (! $deadline->isDirty()) {
            return;
        }

        $deadline->save();

        if ($dateChanged) {
            Audit::record('deadline.recalculated', $deadline,
                before: $before,
                after: ['computed_on' => $computedOn, 'due_on' => $deadline->due_on?->format('Y-m-d'), 'needs_review' => $deadline->needs_review],
                actor: $actor, firmId: $deadline->firm_id);
        }
    }

    /**
     * @return array{0: ?string, 1: array<string, mixed>} the date (null if it can't be known yet) and how it was worked out
     */
    private function calculate(int $matterId, TriggerDate $trigger, int $offsetDays, DayCount $dayCount, string $jurisdiction): array
    {
        $triggerDate = MatterKeyDate::withoutGlobalScopes()
            ->where('matter_id', $matterId)
            ->where('key', $trigger)
            ->first()?->date?->format('Y-m-d');

        if ($triggerDate === null) {
            return [null, ['trigger_date' => null]];
        }

        $this->calculators[$jurisdiction] ??= DeadlineCalculator::forJurisdiction($jurisdiction);

        try {
            $result = $this->calculators[$jurisdiction]->compute($triggerDate, $offsetDays, $dayCount);
        } catch (MissingHolidayData $e) {
            return [null, ['trigger_date' => $triggerDate, 'error' => $e->getMessage()]];
        }

        return [$result['date'], ['trigger_date' => $triggerDate, 'skipped' => $result['skipped']]];
    }
}
