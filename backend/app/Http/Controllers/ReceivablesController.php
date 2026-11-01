<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Enums\ParticipantRole;
use App\Models\Invoice;
use App\Support\Aging;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * GET /api/receivables — "who owes what, and for how long" (accounts receivable).
 * Every issued, unpaid invoice, grouped by matter, with aging buckets.
 */
class ReceivablesController extends Controller
{
    public function __invoke(): JsonResponse
    {
        Gate::authorize('view-billing');
        $today = BusinessDate::today();

        $invoices = Invoice::query()
            ->whereIn('status', [InvoiceStatus::Sent, InvoiceStatus::PartiallyPaid])
            ->with(['matter:id,reference,title', 'matter.participants' => fn ($query) => $query->where('role', ParticipantRole::Client)->with('contact:id,display_name')])
            ->get()
            ->map(function (Invoice $invoice) use ($today) {
                $days = Aging::daysOverdue($invoice->due_on?->format('Y-m-d'), $today);

                return [
                    'id' => $invoice->id,
                    'number' => $invoice->number,
                    'status' => $invoice->status->value,
                    'issued_on' => $invoice->issued_on->format('Y-m-d'),
                    'due_on' => $invoice->due_on->format('Y-m-d'),
                    'total_cents' => $invoice->total_cents,
                    'balance_cents' => $invoice->balanceCents(),
                    'days_overdue' => $days,
                    'bucket' => Aging::bucket($days),
                    'matter' => $invoice->matter,
                ];
            });

        $rows = $invoices
            ->groupBy(fn (array $invoice) => $invoice['matter']->id)
            ->map(fn (Collection $group) => [
                'matter' => ['id' => $group[0]['matter']->id, 'reference' => $group[0]['matter']->reference, 'title' => $group[0]['matter']->title],
                'clients' => $group[0]['matter']->participants->pluck('contact.display_name')->filter()->unique()->values(),
                'balance_cents' => $group->sum('balance_cents'),
                'oldest_days_overdue' => $group->max('days_overdue'),
                'invoices' => $group->sortBy('due_on')->map(fn (array $invoice) => collect($invoice)->except('matter'))->values(),
            ])
            // Most overdue first, then the biggest balance: the follow-up list.
            ->sortBy([['oldest_days_overdue', 'desc'], ['balance_cents', 'desc']])
            ->values();

        $buckets = collect(Aging::BUCKETS)->map(fn (string $label, string $key) => [
            'key' => $key,
            'label' => $label,
            'balance_cents' => $invoices->where('bucket', $key)->sum('balance_cents'),
        ])->values();

        return response()->json([
            'as_of' => $today,
            'total_cents' => $invoices->sum('balance_cents'),
            'buckets' => $buckets,
            'data' => $rows,
        ]);
    }
}
