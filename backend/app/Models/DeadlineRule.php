<?php

namespace App\Models;

use App\Enums\DayCount;
use App\Enums\DeadlineOwner;
use App\Enums\PracticeArea;
use App\Enums\TriggerDate;
use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'practice_area', 'stage_id', 'name', 'trigger', 'offset_days',
    'day_count', 'jurisdiction', 'owner', 'source_citation',
])]
class DeadlineRule extends Model
{
    use BelongsToFirm;

    protected function casts(): array
    {
        return [
            'practice_area' => PracticeArea::class,
            'trigger' => TriggerDate::class,
            'day_count' => DayCount::class,
            'owner' => DeadlineOwner::class,
            'verified_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Stage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }
}
