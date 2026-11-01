<?php

namespace App\Http\Controllers;

use App\Http\Resources\ExpenseResource;
use App\Models\Expense;
use App\Models\Matter;
use App\Support\Audit;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Money spent on a matter. Financial information, so billing people only. */
class ExpenseController extends Controller
{
    private const AUDITED = ['matter_id', 'incurred_on', 'description', 'amount_cents', 'pass_through', 'billable'];

    public function store(Request $request, Matter $matter): JsonResponse
    {
        Gate::authorize('view-billing');
        $data = $this->validated($request, $matter);

        $expense = DB::transaction(function () use ($request, $matter, $data) {
            $expense = new Expense($data);
            $expense->matter_id = $matter->id;
            $expense->created_by = $request->user()->id;
            $expense->billable = ($data['billable'] ?? true) && $matter->payer_type->allowsBillableTime();
            $expense->save();

            Audit::record('expense.created', $expense, after: Arr::only($expense->getAttributes(), self::AUDITED));

            return $expense;
        });

        return ExpenseResource::make($expense)->response()->setStatusCode(201);
    }

    public function update(Request $request, Expense $expense): ExpenseResource|JsonResponse
    {
        Gate::authorize('view-billing');
        if ($response = $this->lockedResponse($expense)) {
            return $response;
        }
        $data = $this->validated($request, $expense->matter, partial: true);

        DB::transaction(function () use ($expense, $data) {
            $expense->fill($data);
            if (! $expense->matter->payer_type->allowsBillableTime()) {
                $expense->billable = false;
            }
            if (! $expense->isDirty()) {
                return;
            }

            $original = $expense->getRawOriginal();
            $expense->save();
            $changed = array_keys(Arr::except($expense->getChanges(), ['updated_at']));
            Audit::record('expense.updated', $expense, before: Arr::only($original, $changed), after: Arr::only($expense->getAttributes(), $changed));
        });

        return ExpenseResource::make($expense);
    }

    /** Soft delete: hidden, kept, audited. */
    public function destroy(Expense $expense): JsonResponse
    {
        Gate::authorize('view-billing');
        if ($response = $this->lockedResponse($expense)) {
            return $response;
        }

        DB::transaction(function () use ($expense) {
            $expense->delete();
            Audit::record('expense.deleted', $expense, before: Arr::only($expense->getAttributes(), self::AUDITED));
        });

        return response()->json(null, 204);
    }

    private function lockedResponse(Expense $expense): ?JsonResponse
    {
        if (! $expense->isInvoiced()) {
            return null;
        }

        return response()->json(['message' => "This expense is on invoice {$expense->invoice->label()}. Remove it from the draft, or void the invoice, to change it."], 409);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Matter $matter, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        $data = $request->validate([
            'incurred_on' => [$required, 'date_format:Y-m-d', 'before_or_equal:'.BusinessDate::today()],
            'description' => [$required, 'string', 'max:500'],
            'amount_cents' => [$required, 'integer', 'min:1', 'max:100000000'],
            'pass_through' => ['sometimes', 'boolean'],
            'billable' => ['sometimes', 'boolean'],
        ], [
            'incurred_on.before_or_equal' => 'An expense can’t be in the future.',
            'amount_cents.min' => 'Enter the amount.',
        ]);

        if (($data['billable'] ?? false) && ! $matter->payer_type->allowsBillableTime()) {
            abort(response()->json(['message' => 'Expenses on a pro bono matter can’t be billed.', 'errors' => ['billable' => ['Expenses on a pro bono matter can’t be billed.']]], 422));
        }

        return $data;
    }
}
