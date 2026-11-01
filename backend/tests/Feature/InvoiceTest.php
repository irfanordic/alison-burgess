<?php

namespace Tests\Feature;

use App\Enums\ParticipantRole;
use App\Enums\PayerType;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Matter;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceTest extends TestCase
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

    private function matter(PayerType $payer = PayerType::PrivateHourly, array $attributes = [], ?User $user = null): Matter
    {
        $firm = ($user ?? $this->lawyer)->currentFirm;
        $matter = Matter::factory()->for($firm)->create(['payer_type' => $payer, 'title' => 'Estate of Thomas Okafor'] + $attributes);

        $client = new Contact(['type' => 'person', 'first_name' => 'Grace', 'last_name' => 'Okafor', 'address_line1' => '12 Elm St', 'city' => 'Dorchester', 'state' => 'MA', 'postal_code' => '02124']);
        $client->firm_id = $firm->id;
        $client->save();
        $participant = $matter->participants()->make(['contact_id' => $client->id, 'role' => ParticipantRole::Client]);
        $participant->firm_id = $firm->id;
        $participant->save();

        return $matter;
    }

    private function time(Matter $matter, int $minutes, int $rate, array $attributes = []): TimeEntry
    {
        $entry = new TimeEntry($attributes + ['worked_on' => '2026-11-02', 'minutes' => $minutes, 'description' => 'Prepared the inventory', 'billable' => true]);
        $entry->forceFill(['matter_id' => $matter->id, 'user_id' => $this->lawyer->id, 'firm_id' => $matter->firm_id, 'rate_cents' => $rate])->save();

        return $entry;
    }

    private function expense(Matter $matter, int $cents, bool $passThrough = false, array $attributes = []): Expense
    {
        $expense = new Expense($attributes + ['incurred_on' => '2026-11-03', 'description' => $passThrough ? 'Probate filing fee' : 'Certified copies', 'amount_cents' => $cents, 'pass_through' => $passThrough]);
        $expense->forceFill(['matter_id' => $matter->id, 'firm_id' => $matter->firm_id])->save();

        return $expense;
    }

    public function test_a_draft_bills_all_unbilled_work_with_pass_through_costs_in_their_own_section(): void
    {
        $matter = $this->matter();
        $billed = $this->time($matter, 78, 25000);
        $this->time($matter, 30, 25000, ['billable' => false]);
        $this->expense($matter, 1250);
        $fee = $this->expense($matter, 37500, passThrough: true);

        $response = $this->postJson("/api/matters/{$matter->id}/invoices")
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.label', 'Draft')
            ->assertJsonPath('data.number', null)
            ->assertJsonPath('data.fees_cents', 32500)
            ->assertJsonPath('data.expenses_cents', 1250)
            ->assertJsonPath('data.pass_through_cents', 37500)
            ->assertJsonPath('data.total_cents', 71250)
            ->assertJsonPath('data.bill_to', "Grace Okafor\n12 Elm St\nDorchester, MA 02124");

        $this->assertSame(['time', 'expense', 'pass_through'], array_column($response->json('data.lines'), 'kind'));
        $this->assertSame('1.3', $response->json('data.lines.0.hours'));

        $invoice = Invoice::sole();
        $this->assertSame($invoice->id, $billed->fresh()->invoice_id);
        $this->assertSame($invoice->id, $fee->fresh()->invoice_id);
        $this->assertSame(1, TimeEntry::whereNull('invoice_id')->count()); // the non-billable one
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice.drafted', 'subject_id' => $invoice->id]);
    }

    public function test_flat_fee_plus_hourly_puts_both_on_the_same_invoice(): void
    {
        $matter = $this->matter(PayerType::PrivateFlatFeeHourly, ['flat_fee_cents' => 250000]);
        $this->time($matter, 120, 20000, ['description' => 'Accounting for the estate']);

        $response = $this->postJson("/api/matters/{$matter->id}/invoices")
            ->assertCreated()
            ->assertJsonPath('data.fees_cents', 250000 + 40000);

        $this->assertSame(['flat_fee', 'time'], array_column($response->json('data.lines'), 'kind'));
        $this->assertSame('Flat fee: Estate of Thomas Okafor', $response->json('data.lines.0.description'));
    }

    public function test_a_flat_fee_can_be_billed_in_stages_but_never_beyond_the_agreed_price(): void
    {
        $matter = $this->matter(PayerType::PrivateFlatFee, ['flat_fee_cents' => 250000]);

        $this->postJson("/api/matters/{$matter->id}/invoices", ['flat_fee_cents' => 100000])
            ->assertCreated()
            ->assertJsonPath('data.lines.0.description', 'Flat fee: Estate of Thomas Okafor (installment, of $2,500.00 total)');

        $this->getJson("/api/matters/{$matter->id}/billing")->assertJsonPath('flat_fee.remaining_cents', 150000);

        $this->postJson("/api/matters/{$matter->id}/invoices", ['flat_fee_cents' => 150001])
            ->assertJsonValidationErrors(['flat_fee_cents' => 'Only $1,500.00 of the flat fee is left to bill.']);
    }

    public function test_court_appointed_and_pro_bono_matters_are_never_invoiced(): void
    {
        $cpcs = $this->matter(PayerType::CourtAppointed);
        $this->time($cpcs, 60, 8500);
        $this->postJson("/api/matters/{$cpcs->id}/invoices")
            ->assertConflict()
            ->assertJsonPath('message', 'Court-appointed work is paid by CPCS, not the client, so it isn’t invoiced here.');

        $proBono = $this->matter(PayerType::ProBono);
        $this->postJson("/api/matters/{$proBono->id}/invoices")->assertConflict();

        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_there_must_be_something_to_bill_and_chosen_items_must_be_unbilled_and_on_this_matter(): void
    {
        $matter = $this->matter();
        $this->postJson("/api/matters/{$matter->id}/invoices")
            ->assertJsonValidationErrors(['items' => 'There’s nothing unbilled on this matter to put on an invoice.']);

        $otherMatter = $this->matter();
        $elsewhere = $this->time($otherMatter, 60, 25000);
        $mine = $this->time($matter, 60, 25000);

        $this->postJson("/api/matters/{$matter->id}/invoices", ['time_entry_ids' => [$mine->id, $elsewhere->id]])
            ->assertJsonValidationErrors('time_entry_ids');

        $this->postJson("/api/matters/{$matter->id}/invoices", ['time_entry_ids' => [$mine->id], 'expense_ids' => []])->assertCreated();
        // Already on that draft, so it can't go on a second one.
        $this->postJson("/api/matters/{$matter->id}/invoices", ['time_entry_ids' => [$mine->id]])->assertJsonValidationErrors('time_entry_ids');
    }

    public function test_billed_time_and_expenses_are_locked(): void
    {
        $matter = $this->matter();
        $entry = $this->time($matter, 60, 25000);
        $expense = $this->expense($matter, 1000);
        $this->postJson("/api/matters/{$matter->id}/invoices")->assertCreated();

        $this->putJson("/api/time-entries/{$entry->id}", ['minutes' => 6])
            ->assertConflict()
            ->assertJsonPath('message', 'This time is on invoice Draft. Remove it from the draft, or void the invoice, to change it.');
        $this->deleteJson("/api/time-entries/{$entry->id}")->assertConflict();
        $this->putJson("/api/expenses/{$expense->id}", ['amount_cents' => 1])->assertConflict();

        $this->getJson("/api/matters/{$matter->id}/time-entries")
            ->assertJsonPath('data.0.billed', true)
            ->assertJsonPath('data.0.can_edit', false)
            ->assertJsonPath('data.0.invoice.label', 'Draft');
    }

    public function test_removing_a_line_or_deleting_the_draft_makes_the_work_unbilled_again(): void
    {
        $matter = $this->matter();
        $first = $this->time($matter, 60, 25000);
        $second = $this->time($matter, 30, 25000);
        $invoiceId = $this->postJson("/api/matters/{$matter->id}/invoices")->json('data.id');
        $lineId = Invoice::find($invoiceId)->lines()->where('time_entry_id', $first->id)->value('id');

        $this->deleteJson("/api/invoice-lines/{$lineId}")
            ->assertOk()
            ->assertJsonCount(1, 'data.lines')
            ->assertJsonPath('data.total_cents', 12500);
        $this->assertNull($first->fresh()->invoice_id);

        $this->deleteJson("/api/invoices/{$invoiceId}")->assertNoContent();
        $this->assertNull($second->fresh()->invoice_id);
        $this->assertDatabaseCount('invoice_lines', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice.draft_deleted']);
    }

    public function test_issuing_numbers_invoices_without_gaps_per_firm_and_freezes_them(): void
    {
        $matter = $this->matter();
        $this->lawyer->currentFirm->forceFill(['invoice_address' => "1 Court St\nBoston, MA", 'invoice_due_days' => 14])->save();

        $this->time($matter, 60, 25000);
        $deleted = $this->postJson("/api/matters/{$matter->id}/invoices")->json('data.id');
        $this->deleteJson("/api/invoices/{$deleted}");
        $first = $this->postJson("/api/matters/{$matter->id}/invoices")->json('data.id');

        $this->postJson("/api/invoices/{$first}/issue")
            ->assertOk()
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.number', 'INV-2026-0001') // the deleted draft used no number
            ->assertJsonPath('data.issued_on', '2026-11-04')
            ->assertJsonPath('data.due_on', '2026-11-18')
            ->assertJsonPath('data.firm.address', "1 Court St\nBoston, MA");

        $this->time($matter, 30, 25000);
        $second = $this->postJson("/api/matters/{$matter->id}/invoices")->json('data.id');
        $this->postJson("/api/invoices/{$second}/issue", ['due_on' => '2026-12-01'])
            ->assertJsonPath('data.number', 'INV-2026-0002')
            ->assertJsonPath('data.due_on', '2026-12-01');

        // Another firm's numbering is its own.
        $other = $this->member(Role::Owner);
        $theirMatter = $this->matter(user: $other);
        $this->actingAs($other);
        $this->time($theirMatter, 60, 25000)->forceFill(['user_id' => $other->id])->save();
        $theirs = $this->postJson("/api/matters/{$theirMatter->id}/invoices")->json('data.id');
        $this->postJson("/api/invoices/{$theirs}/issue")->assertJsonPath('data.number', 'INV-2026-0001');
        $this->actingAs($this->lawyer);

        // Frozen: the client moves, the sent invoice still shows the old address.
        Contact::where('first_name', 'Grace')->first()->update(['address_line1' => '99 New Rd']);
        $this->getJson("/api/invoices/{$first}")->assertJsonPath('data.bill_to', "Grace Okafor\n12 Elm St\nDorchester, MA 02124");

        $line = Invoice::find($first)->lines()->value('id');
        $this->deleteJson("/api/invoice-lines/{$line}")->assertConflict();
        $this->deleteJson("/api/invoices/{$first}")->assertConflict();
        $this->postJson("/api/invoices/{$first}/issue")->assertJsonValidationErrors(['invoice' => 'This invoice has already been issued.']);
    }

    public function test_voiding_keeps_the_number_and_frees_the_work_for_a_corrected_invoice(): void
    {
        $matter = $this->matter();
        $entry = $this->time($matter, 60, 25000);
        $id = $this->postJson("/api/matters/{$matter->id}/invoices")->json('data.id');

        $this->postJson("/api/invoices/{$id}/void", ['reason' => 'x'])->assertJsonValidationErrors(['invoice' => 'A draft isn’t voided, it’s deleted.']);
        $this->postJson("/api/invoices/{$id}/issue");
        $this->postJson("/api/invoices/{$id}/void")->assertJsonValidationErrors(['reason' => 'Say why it’s being voided (e.g. "Wrong client address").']);

        $this->postJson("/api/invoices/{$id}/void", ['reason' => 'Wrong client address'])
            ->assertOk()
            ->assertJsonPath('data.status', 'void')
            ->assertJsonPath('data.number', 'INV-2026-0001')
            ->assertJsonPath('data.void_reason', 'Wrong client address');

        $this->assertNull($entry->fresh()->invoice_id);
        $this->assertSame('invoice.voided', AuditLog::latest('id')->first()->action);

        $corrected = $this->postJson("/api/matters/{$matter->id}/invoices")->assertCreated()->json('data.id');
        $this->postJson("/api/invoices/{$corrected}/issue")->assertJsonPath('data.number', 'INV-2026-0002');
    }

    public function test_voiding_a_flat_fee_installment_puts_it_back_in_the_remaining_fee(): void
    {
        $matter = $this->matter(PayerType::PrivateFlatFee, ['flat_fee_cents' => 250000]);
        $id = $this->postJson("/api/matters/{$matter->id}/invoices", ['flat_fee_cents' => 100000])->json('data.id');
        $this->postJson("/api/invoices/{$id}/issue");

        $this->postJson("/api/invoices/{$id}/void", ['reason' => 'Wrong amount']);

        $this->getJson("/api/matters/{$matter->id}/billing")->assertJsonPath('flat_fee.remaining_cents', 250000);
    }

    public function test_invoices_are_for_billing_people_only_and_stay_inside_the_firm(): void
    {
        $matter = $this->matter();
        $this->time($matter, 60, 25000);
        $id = $this->postJson("/api/matters/{$matter->id}/invoices")->json('data.id');

        $paralegal = $this->member(Role::Paralegal, $this->lawyer->currentFirm);
        $this->actingAs($paralegal)->getJson("/api/invoices/{$id}")->assertForbidden();
        $this->getJson('/api/invoices')->assertForbidden();
        $this->postJson("/api/matters/{$matter->id}/invoices")->assertForbidden();

        $this->actingAs($this->member(Role::Owner))->getJson("/api/invoices/{$id}")->assertNotFound();
    }

    public function test_the_list_shows_drafts_first_and_filters_by_status(): void
    {
        $matter = $this->matter();
        $this->time($matter, 60, 25000);
        $sent = $this->postJson("/api/matters/{$matter->id}/invoices")->json('data.id');
        $this->postJson("/api/invoices/{$sent}/issue");
        $this->time($matter, 30, 25000);
        $draft = $this->postJson("/api/matters/{$matter->id}/invoices")->json('data.id');

        $this->getJson('/api/invoices')->assertJsonPath('data.0.id', $draft)->assertJsonPath('data.1.id', $sent);
        $this->getJson('/api/invoices?status=sent')->assertJsonCount(1, 'data')->assertJsonPath('data.0.matter.reference', $matter->reference);
    }

    public function test_the_pdf_downloads_as_a_file(): void
    {
        $matter = $this->matter();
        $this->time($matter, 60, 25000, ['description' => '<b>Drafted</b> the petition']);
        $id = $this->postJson("/api/matters/{$matter->id}/invoices")->json('data.id');
        $this->postJson("/api/invoices/{$id}/issue");

        $response = $this->get("/api/invoices/{$id}/pdf")->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=INV-2026-0001.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice.downloaded', 'subject_id' => $id]);
    }

    public function test_the_invoice_letterhead_is_set_by_the_owner(): void
    {
        $this->putJson('/api/settings/invoices', ['invoice_due_days' => 30])->assertForbidden();

        $owner = $this->member(Role::Owner, $this->lawyer->currentFirm);
        $this->actingAs($owner)->putJson('/api/settings/invoices', [
            'invoice_address' => "1 Court St\nBoston, MA 02108",
            'invoice_email' => 'billing@example.test',
            'invoice_footer' => 'Please pay within 30 days.',
            'invoice_due_days' => 21,
        ])->assertOk()->assertJsonPath('invoice_due_days', 21);

        $this->putJson('/api/settings/invoices', ['invoice_email' => 'not-an-email', 'invoice_due_days' => 30])->assertJsonValidationErrors('invoice_email');
        $this->assertDatabaseHas('audit_logs', ['action' => 'firm.invoice_settings_changed']);
    }
}
