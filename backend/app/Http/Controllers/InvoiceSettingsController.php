<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** The letterhead and payment terms printed on invoices. Billing people read; owners change. */
class InvoiceSettingsController extends Controller
{
    private const FIELDS = ['invoice_address', 'invoice_email', 'invoice_phone', 'invoice_footer', 'invoice_due_days'];

    public function show(Request $request): JsonResponse
    {
        Gate::authorize('view-billing');

        return response()->json($this->payload($request));
    }

    public function update(Request $request): JsonResponse
    {
        Gate::authorize('manage-firm-settings');

        $data = $request->validate([
            'invoice_address' => ['nullable', 'string', 'max:500'],
            'invoice_email' => ['nullable', 'email', 'max:255'],
            'invoice_phone' => ['nullable', 'string', 'max:40'],
            'invoice_footer' => ['nullable', 'string', 'max:2000'],
            'invoice_due_days' => ['required', 'integer', 'min:0', 'max:365'],
        ], ['invoice_due_days.required' => 'Say how many days clients have to pay.']);

        $firm = $request->user()->currentFirm;

        DB::transaction(function () use ($firm, $data) {
            $original = $firm->getRawOriginal();
            $firm->forceFill($data)->save();
            $changed = array_keys(Arr::only($firm->getChanges(), self::FIELDS));

            if ($changed) {
                Audit::record('firm.invoice_settings_changed', $firm, before: Arr::only($original, $changed), after: Arr::only($firm->getAttributes(), $changed));
            }
        });

        return response()->json($this->payload($request));
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $firm = $request->user()->currentFirm->refresh();

        return ['name' => $firm->name] + Arr::only($firm->toArray(), self::FIELDS);
    }
}
