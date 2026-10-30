<?php

namespace App\Actions;

use App\Models\Matter;
use App\Models\Stage;
use App\Models\StageChange;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Moves a matter to another stage, records it in the stage history and the
 * audit log, and adds the deadlines attached to the new stage. Used by the
 * board (drag and drop), the matter page, and when a matter's practice area
 * changes.
 */
class MoveMatterToStage
{
    public function __construct(private readonly ApplyDeadlineRules $deadlines) {}

    /** Returns false when the matter is already in that stage (nothing to record). */
    public function handle(Matter $matter, Stage $stage, ?User $actor): bool
    {
        if ($matter->stage_id === $stage->id) {
            return false;
        }

        DB::transaction(function () use ($matter, $stage, $actor) {
            // Look the current stage up by its ID, bypassing the tenant scope. With no
            // logged-in user (seeders, queued jobs) the fail-closed scope would hide it
            // and history would lose the "from" stage. Safe: the ID comes from the
            // matter itself, not from user input.
            $from = $matter->stage_id ? Stage::withoutGlobalScopes()->find($matter->stage_id) : null;

            $matter->stage()->associate($stage)->save();

            StageChange::create([
                'firm_id' => $matter->firm_id,
                'matter_id' => $matter->id,
                'from_stage_id' => $from?->id,
                'to_stage_id' => $stage->id,
                'from_name' => $from?->name,
                'to_name' => $stage->name,
                'changed_by' => $actor?->id,
            ]);

            Audit::record('matter.stage_changed', $matter,
                before: ['stage' => $from?->name],
                after: ['stage' => $stage->name],
                actor: $actor,
                firmId: $matter->firm_id,
            );

            $this->deadlines->enteredStage($matter, $stage, $actor);
        });

        return true;
    }
}
