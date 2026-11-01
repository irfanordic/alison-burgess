<?php

namespace App\Http\Controllers;

use App\Actions\CreateInvoiceDraft;
use App\Actions\IssueInvoice;
use App\Actions\VoidInvoice;
use App\Enums\InvoiceStatus;
use App\Http\Resources\ExpenseResource;
use App\Http\Resources\InvoiceResource;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Matter;
use App\Models\TimeEntry;
use App\Support\Audit;
use App\Support\BusinessDate;
use App\Support\TimeTotals;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Invoices: draft → sent → (void). Billing people only (PRD §9).
 * The money on an invoice is always computed here from its lines.
 */
class InvoiceController extends Controller
{
    /** GET /api/invoices?status=draft — newest first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('view-billing');
        $request->validate(['status' => ['nullable', Rule::enum(InvoiceStatus::class)]]);

        $invoices = Invoice::query()
            ->with('matter:id,reference,title')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->orderByRaw("status = 'draft' desc") // drafts first: they need finishing
            ->orderByDesc('issued_on')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return InvoiceResource::collection($invoices);
    }

    /**
     * GET /api/matters/{matter}/billing — everything the matter's Billing card shows:
     * unbilled time and expenses, the flat fee, and the matter's invoices.
     */
    public function forMatter(Matter $matter): JsonResponse
    {
        Gate::authorize('view-billing');

        $unbilledTime = $matter->timeEntries()->where('billable', true)->whereNull('invoice_id')->get();

        return response()->json([
            'can_invoice' => $matter->whyNotInvoiceable() === null,
            'why_not' => $matter->whyNotInvoiceable(),
            'unbilled_time' => TimeTotals::for($unbilledTime, withAmounts: true) + ['count' => $unbilledTime->count()],
            'flat_fee' => $matter->payer_type->hasFlatFee() ? [
                'total_cents' => $matter->flat_fee_cents,
                'invoiced_cents' => $matter->flatFeeInvoicedCents(),
                'remaining_cents' => $matter->flatFeeRemainingCents(),
            ] : null,
            'expenses' => ExpenseResource::collection($matter->expenses()->with('invoice:id,number,status')->orderByDesc('incurred_on')->orderByDesc('id')->get()),
            'invoices' => InvoiceResource::collection($matter->invoices()->orderByDesc('id')->get()),
            'today' => BusinessDate::today(),
        ]);
    }

    /** POST /api/matters/{matter}/invoices — a draft from unbilled work (all of it, unless items are chosen). */
    public function store(Request $request, Matter $matter, CreateInvoiceDraft $create): JsonResponse
    {
        Gate::authorize('view-billing');

        if ($reason = $matter->whyNotInvoiceable()) {
            return response()->json(['message' => $reason], 409);
        }

        $data = $request->validate([
            'time_entry_ids' => ['sometimes', 'array'],
            'time_entry_ids.*' => ['integer'],
            'expense_ids' => ['sometimes', 'array'],
            'expense_ids.*' => ['integer'],
            'flat_fee_cents' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $invoice = $create->handle(
            $matter,
            $request->user(),
            $data['time_entry_ids'] ?? null,
            $data['expense_ids'] ?? null,
            $data['flat_fee_cents'] ?? null,
            $data['notes'] ?? null,
        );

        return InvoiceResource::make(self::loadDetail($invoice))->response()->setStatusCode(201);
    }

    public function show(Invoice $invoice): InvoiceResource
    {
        Gate::authorize('view-billing');

        // "today" in the firm's time zone: the default date for a payment.
        return InvoiceResource::make(self::loadDetail($invoice))->additional(['today' => BusinessDate::today()]);
    }

    /** PUT /api/invoices/{invoice} — a draft's notes. */
    public function update(Request $request, Invoice $invoice): InvoiceResource|JsonResponse
    {
        Gate::authorize('view-billing');
        if (! $invoice->isDraft()) {
            return $this->frozen();
        }

        $data = $request->validate(['notes' => ['nullable', 'string', 'max:2000']]);
        $invoice->update($data);

        return InvoiceResource::make(self::loadDetail($invoice));
    }

    /** DELETE /api/invoices/{invoice} — throw a draft away; its time and expenses are unbilled again. */
    public function destroy(Invoice $invoice): JsonResponse
    {
        Gate::authorize('view-billing');
        if (! $invoice->isDraft()) {
            return $this->frozen();
        }

        DB::transaction(function () use ($invoice) {
            TimeEntry::query()->where('invoice_id', $invoice->id)->update(['invoice_id' => null]);
            Expense::query()->where('invoice_id', $invoice->id)->update(['invoice_id' => null]);
            Audit::record('invoice.draft_deleted', $invoice, before: ['matter_id' => $invoice->matter_id, 'total_cents' => $invoice->total_cents]);
            $invoice->delete(); // its lines go with it (cascade)
        });

        return response()->json(null, 204);
    }

    /** DELETE /api/invoice-lines/{line} — take one line off a draft. */
    public function removeLine(InvoiceLine $line): InvoiceResource|JsonResponse
    {
        Gate::authorize('view-billing');
        $invoice = $line->invoice;
        if (! $invoice->isDraft()) {
            return $this->frozen();
        }

        DB::transaction(function () use ($line, $invoice) {
            if ($line->time_entry_id) {
                TimeEntry::query()->whereKey($line->time_entry_id)->update(['invoice_id' => null]);
            }
            if ($line->expense_id) {
                Expense::query()->whereKey($line->expense_id)->update(['invoice_id' => null]);
            }
            $line->delete();
            $invoice->recalculate();
        });

        return InvoiceResource::make(self::loadDetail($invoice));
    }

    /** POST /api/invoices/{invoice}/issue — number it, freeze it, mark it sent. */
    public function issue(Request $request, Invoice $invoice, IssueInvoice $issue): InvoiceResource
    {
        Gate::authorize('view-billing');
        $data = $request->validate(['due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.BusinessDate::today()]], [
            'due_on.after_or_equal' => 'The due date can’t be in the past.',
        ]);

        return InvoiceResource::make(self::loadDetail($issue->handle($invoice, $request->user(), $data['due_on'] ?? null)));
    }

    /** POST /api/invoices/{invoice}/void — cancel a sent invoice, with a reason. */
    public function void(Request $request, Invoice $invoice, VoidInvoice $void): InvoiceResource
    {
        Gate::authorize('view-billing');
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [
            'reason.required' => 'Say why it’s being voided (e.g. "Wrong client address").',
        ]);

        return InvoiceResource::make(self::loadDetail($void->handle($invoice, $request->user(), $data['reason'])));
    }

    /** GET /api/invoices/{invoice}/pdf — the invoice as a PDF file. Drafts are watermarked. */
    public function pdf(Invoice $invoice): Response
    {
        Gate::authorize('view-billing');
        $invoice = self::loadDetail($invoice);
        $data = InvoiceResource::make($invoice)->resolve(request());

        Audit::record('invoice.downloaded', $invoice, metadata: ['label' => $invoice->label()]);

        return Pdf::loadView('invoices.pdf', ['invoice' => $data])
            ->setPaper('letter')
            // Embed only the letters actually used, not the whole font: ~30 KB instead of ~900 KB.
            ->setOption('isFontSubsettingEnabled', true)
            ->download(($invoice->number ?? "draft-{$invoice->id}").'.pdf');
    }

    /** Everything the invoice page and PDF need. Public: payments reuse it. */
    public static function loadDetail(Invoice $invoice): Invoice
    {
        return $invoice->load(['lines', 'matter:id,reference,title', 'firm', 'payments.recorder:id,name']);
    }

    private function frozen(): JsonResponse
    {
        return response()->json(['message' => 'An issued invoice can’t be changed. Void it and create a new one instead.'], 409);
    }
}
