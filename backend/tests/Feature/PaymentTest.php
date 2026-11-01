<?php

namespace Tests\Feature;

use App\Enums\ParticipantRole;
use App\Enums\PayerType;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\Matter;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lawyer = $this->member(Role::Lawyer);
        $this->actingAs($this->lawyer);
        $this->travelTo('2026-11-04 15:00:00');
    }

    /** An issued invoice for $1,000 (4 hours at $250) on a matter with client $clientName. */
    private function invoice(string $clientName = 'Grace Okafor', bool $issue = true, ?User $user = null): Invoice
    {
        $user ??= $this->lawyer;
        $matter = Matter::factory()->for($user->currentFirm)->create(['payer_type' => PayerType::PrivateHourly]);
        [$first, $last] = explode(' ', $clientName);
        $client = new Contact(['type' => 'person', 'first_name' => $first, 'last_name' => $last]);
        $client->firm_id = $matter->firm_id;
        $client->save();
        $participant = $matter->participants()->make(['contact_id' => $client->id, 'role' => ParticipantRole::Client]);
        $participant->firm_id = $matter->firm_id;
        $participant->save();

        $entry = new TimeEntry(['worked_on' => '2026-11-02', 'minutes' => 240, 'description' => 'Work', 'billable' => true]);
        $entry->forceFill(['matter_id' => $matter->id, 'user_id' => $user->id, 'firm_id' => $matter->firm_id, 'rate_cents' => 25000])->save();

        $id = $this->actingAs($user)->postJson("/api/matters/{$matter->id}/invoices")->json('data.id');
        if ($issue) {
            $this->postJson("/api/invoices/{$id}/issue");
        }
        $this->actingAs($this->lawyer);

        return Invoice::withoutGlobalScopes()->findOrFail($id);
    }

    private function pay(Invoice $invoice, int $cents, array $extra = [])
    {
        return $this->postJson("/api/invoices/{$invoice->id}/payments", $extra + [
            'received_on' => '2026-11-04',
            'amount_cents' => $cents,
            'method' => 'check',
        ]);
    }

    public function test_payments_move_the_invoice_from_sent_to_partially_paid_to_paid(): void
    {
        $invoice = $this->invoice();

        $this->pay($invoice, 40000, ['reference' => 'Check #1042'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'partially_paid')
            ->assertJsonPath('data.paid_cents', 40000)
            ->assertJsonPath('data.balance_cents', 60000)
            ->assertJsonPath('data.payments.0.reference', 'Check #1042')
            ->assertJsonPath('data.payments.0.method_label', 'Check')
            ->assertJsonPath('data.payments.0.recorded_by', $this->lawyer->name);

        $this->pay($invoice, 60000, ['method' => 'bank_transfer'])
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.balance_cents', 0);

        $log = AuditLog::where('action', 'payment.recorded')->latest('id')->first();
        $this->assertSame('paid', $log->after['status']);
        $this->assertSame(['status_before' => 'partially_paid'], $log->metadata);
    }

    public function test_a_payment_can_never_exceed_what_is_still_owed(): void
    {
        $invoice = $this->invoice();
        $this->pay($invoice, 90000);

        $this->pay($invoice, 10001)->assertJsonValidationErrors(['amount_cents' => 'That’s more than the $100.00 still owed.']);
        $this->pay($invoice, 10000)->assertCreated();
        $this->pay($invoice, 1)->assertJsonValidationErrors(['amount_cents' => 'This invoice is already paid in full.']);
    }

    public function test_what_a_valid_payment_needs(): void
    {
        $invoice = $this->invoice();

        $this->postJson("/api/invoices/{$invoice->id}/payments", [])->assertJsonValidationErrors(['received_on', 'amount_cents', 'method']);
        $this->pay($invoice, 100, ['received_on' => '2026-11-05', 'method' => 'bitcoin'])
            ->assertJsonValidationErrors(['received_on' => 'A payment can’t be in the future.', 'method']);
        $this->pay($invoice, 100, ['received_on' => '2026-11-03'])
            ->assertJsonValidationErrors(['received_on' => 'A payment can’t be dated before the invoice was issued.']);
    }

    public function test_drafts_and_void_invoices_cant_receive_payments(): void
    {
        $draft = $this->invoice(issue: false);
        $this->pay($draft, 100)->assertJsonValidationErrors(['invoice' => 'Issue the invoice before recording payments against it.']);

        $voided = $this->invoice();
        $this->postJson("/api/invoices/{$voided->id}/void", ['reason' => 'Wrong client']);
        $this->pay($voided, 100)->assertJsonValidationErrors(['invoice' => 'A void invoice can’t receive payments.']);
    }

    public function test_an_invoice_with_payments_cant_be_voided(): void
    {
        $invoice = $this->invoice();
        $this->pay($invoice, 100);

        $this->postJson("/api/invoices/{$invoice->id}/void", ['reason' => 'Oops'])
            ->assertJsonValidationErrors(['invoice' => 'An invoice with payments can’t be voided. Delete its payments first if they were recorded by mistake.']);
    }

    public function test_deleting_a_mistaken_payment_puts_the_balance_back(): void
    {
        $invoice = $this->invoice();
        $this->pay($invoice, 100000);
        $paymentId = $invoice->payments()->value('id');

        $this->deleteJson("/api/payments/{$paymentId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.balance_cents', 100000)
            ->assertJsonCount(0, 'data.payments');

        $this->assertSoftDeleted('payments', ['id' => $paymentId]);
        $this->assertEquals(['status_before' => 'paid', 'status_after' => 'sent'], AuditLog::where('action', 'payment.deleted')->sole()->metadata);
        // Once the payment is gone, voiding is allowed again.
        $this->postJson("/api/invoices/{$invoice->id}/void", ['reason' => 'Wrong client'])->assertOk();
    }

    public function test_payments_are_for_billing_people_only_and_stay_inside_the_firm(): void
    {
        $invoice = $this->invoice();

        $this->actingAs($this->member(Role::Paralegal, $this->lawyer->currentFirm));
        $this->pay($invoice, 100)->assertForbidden();
        $this->getJson('/api/receivables')->assertForbidden();

        $this->actingAs($this->member(Role::Owner));
        $this->pay($invoice, 100)->assertNotFound();
    }

    public function test_receivables_show_who_owes_what_and_for_how_long(): void
    {
        $this->invoice('Grace Okafor');                           // due Dec 4: not yet due
        $this->travelTo('2026-08-01 15:00:00');
        $old = $this->invoice('Linda Chen');                      // due Aug 31
        $this->travelTo('2026-11-04 15:00:00');
        $this->pay($old, 25000);
        $paid = $this->invoice('Maria Rivera');
        $this->pay($paid, 100000);                                // paid in full: not owed
        $this->invoice('Daniel Rivera', issue: false);            // draft: not owed yet
        $this->invoice('Someone Else', user: $this->member(Role::Owner)); // another firm

        $response = $this->getJson('/api/receivables')
            ->assertOk()
            ->assertJsonPath('as_of', '2026-11-04')
            ->assertJsonPath('total_cents', 100000 + 75000)
            ->assertJsonCount(2, 'data')
            // Most overdue first: Aug 31 → Nov 4 is 65 days.
            ->assertJsonPath('data.0.clients.0', 'Linda Chen')
            ->assertJsonPath('data.0.oldest_days_overdue', 65)
            ->assertJsonPath('data.0.balance_cents', 75000)
            ->assertJsonPath('data.0.invoices.0.bucket', '61_90')
            ->assertJsonPath('data.1.clients.0', 'Grace Okafor')
            ->assertJsonPath('data.1.invoices.0.bucket', 'current');

        $buckets = collect($response->json('buckets'))->pluck('balance_cents', 'key')->all();
        $this->assertSame(['current' => 100000, '1_30' => 0, '31_60' => 0, '61_90' => 75000, '90_plus' => 0], $buckets);
    }

    public function test_the_pdf_shows_payments_and_the_balance(): void
    {
        $invoice = $this->invoice();
        $this->pay($invoice, 40000);

        $this->get("/api/invoices/{$invoice->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->getJson("/api/invoices/{$invoice->id}")->assertJsonPath('data.days_overdue', 0);
    }
}
