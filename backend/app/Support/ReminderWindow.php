<?php

namespace App\Support;

/**
 * Which reminder is due for something $daysUntil days away, given the firm's
 * offsets (e.g. [7, 1, 0]).
 *
 * Not "is today exactly 7 days before?" — that misses reminders whenever the job
 * doesn't run on that exact day (server down, deadline created 3 days out).
 * Instead each offset opens a window: 7 covers 7…2 days away, 1 covers 1 day,
 * 0 covers the day itself. Inside a window the reminder is sent once (the
 * reminders table remembers), so a missed day is caught up on the next run.
 */
class ReminderWindow
{
    /**
     * @param  list<int>  $offsets
     * @return int|null the offset whose window we're in, or null (too far away, or already past)
     */
    public static function for(int $daysUntil, array $offsets): ?int
    {
        if ($daysUntil < 0) {
            return null; // overdue: the dashboard shows it in red; we don't email every day
        }

        $open = array_filter($offsets, fn (int $offset) => $offset >= $daysUntil);

        return $open === [] ? null : min($open);
    }
}
