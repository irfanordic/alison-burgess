<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFirm;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['firm_id', 'user_id', 'matter_id', 'deadline_id', 'task_id', 'title', 'due_on', 'offset_days'])]
class Reminder extends Model
{
    use BelongsToFirm;

    /** Written once; only emailed_at and read_at change afterwards. */
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'due_on' => 'date:Y-m-d',
            'emailed_at' => 'immutable_datetime',
            'read_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function kind(): string
    {
        return $this->deadline_id !== null ? 'deadline' : 'task';
    }

    /**
     * "Due in 4 days" / "Due tomorrow" / "Due today" / "2 days overdue", counted from
     * today in the firm's time zone. Not from offset_days: a reminder sent in the
     * 7-day window for something 4 days away must say 4, never overstate the time left.
     */
    public function whenLabel(?string $today = null): string
    {
        $days = (int) CarbonImmutable::parse($today ?? BusinessDate::today())->diffInDays($this->due_on->format('Y-m-d'), false);

        return match (true) {
            $days < -1 => -$days.' days overdue',
            $days === -1 => '1 day overdue',
            $days === 0 => 'Due today',
            $days === 1 => 'Due tomorrow',
            default => "Due in {$days} days",
        };
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Matter, $this> */
    public function matter(): BelongsTo
    {
        return $this->belongsTo(Matter::class);
    }
}
