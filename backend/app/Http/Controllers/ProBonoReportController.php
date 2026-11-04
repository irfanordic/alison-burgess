<?php

namespace App\Http\Controllers;

use App\Enums\PayerType;
use App\Models\TimeEntry;
use App\Support\BillableTime;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProBonoReportController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {

        Gate::authorize('view-billing');
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $year = substr(BusinessDate::today(), 0, 4);
        $from = $request->input('from', "{$year}-01-01");
        $to = $request->input('to', "{$year}-12-31");

        $entries = TimeEntry::query()
            ->with('matter:id,reference,title')
            ->whereHas('matter', fn ($query) => $query->where('payer_type', PayerType::ProBono))
            ->whereBetween('worked_on', [$from, $to])
            ->get();

        $rows = $entries->groupBy('matter_id')->map(fn ($group) => [
            'matter' => [
                'id' => $group->first()->matter->id,
                'reference' => $group->first()->matter->reference,
                'title' => $group->first()->matter->title,
            ],
            'minutes' => $group->sum('minutes'),
            'hours' => BillableTime::hours($group->sum('minutes')),
        ])->values();

        $totalMinutes = $entries->sum('minutes');

        return response()->json(['data' => $rows,
            'total' => ['minutes' => $totalMinutes,
                'hours' => BillableTime::hours($totalMinutes)],
            'from' => $from,
            'to' => $to,
        ]);
    }
}
