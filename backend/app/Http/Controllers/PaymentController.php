<?php

namespace App\Http\Controllers;

use App\Actions\RecordPayment;
use App\Enums\PaymentMethod;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Audit;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Payments against invoices. Billing people only. Both answers return the updated invoice. */
class PaymentController extends Controller
{
    /** POST /api/invoices/{invoice}/payments */
    public function store(Request $request, Invoice $invoice, RecordPayment $record): JsonResponse
    {
        Gate::authorize('view-billing');

        $data = $request->validate([
            'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.BusinessDate::today()],
            'amount_cents' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'received_on.before_or_equal' => 'A payment can’t be in the future.',
            'amount_cents.min' => 'Enter the amount received.',
        ]);

        $record->handle($invoice, $request->user(), $data);

        return InvoiceResource::make(InvoiceController::loadDetail($invoice->refresh()))->response()->setStatusCode(201);
    }

    /** DELETE /api/payments/{payment} — a payment recorded by mistake. Kept (soft delete) and audited. */
    public function destroy(Payment $payment): InvoiceResource
    {
        Gate::authorize('view-billing');

        $invoice = DB::transaction(function () use ($payment) {
            $invoice = Invoice::query()->whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();
            $before = $invoice->status->value;
            $payment->delete();
            $invoice->refreshPaymentStatus();

            Audit::record('payment.deleted', $payment,
                before: ['invoice' => $invoice->number, 'amount_cents' => $payment->amount_cents, 'received_on' => $payment->received_on->format('Y-m-d')],
                metadata: ['status_before' => $before, 'status_after' => $invoice->status->value],
            );

            return $invoice;
        });

        return InvoiceResource::make(InvoiceController::loadDetail($invoice));
    }
}
