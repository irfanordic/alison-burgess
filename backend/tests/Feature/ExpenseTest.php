<?php

namespace Tests\Feature;

use App\Enums\PayerType;
use App\Enums\Role;
use App\Models\Expense;
use App\Models\Matter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseTest extends TestCase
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

    private function matter(PayerType $payer = PayerType::PrivateHourly, ?User $user = null): Matter
    {
        return Matter::factory()->for(($user ?? $this->lawyer)->currentFirm)->create(['payer_type' => $payer]);
    }

    public function test_recording_a_pass_through_cost(): void
    {
        $matter = $this->matter();

        $this->postJson("/api/matters/{$matter->id}/expenses", [
            'incurred_on' => '2026-11-03',
            'description' => 'Probate filing fee',
            'amount_cents' => 37500,
            'pass_through' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.pass_through', true)
            ->assertJsonPath('data.billable', true)
            ->assertJsonPath('data.can_edit', true);

        $expense = Expense::sole();
        $this->assertSame($this->lawyer->id, $expense->created_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'expense.created', 'subject_id' => $expense->id]);

        $this->getJson("/api/matters/{$matter->id}/billing")->assertJsonPath('expenses.0.description', 'Probate filing fee');
    }

    public function test_what_a_valid_expense_needs(): void
    {
        $matter = $this->matter();

        $this->postJson("/api/matters/{$matter->id}/expenses", [])->assertJsonValidationErrors(['incurred_on', 'description', 'amount_cents']);
        $this->postJson("/api/matters/{$matter->id}/expenses", ['incurred_on' => '2026-11-05', 'description' => 'x', 'amount_cents' => 0])
            ->assertJsonValidationErrors(['incurred_on' => 'An expense can’t be in the future.', 'amount_cents' => 'Enter the amount.']);
    }

    public function test_expenses_on_a_pro_bono_matter_are_never_billable(): void
    {
        $matter = $this->matter(PayerType::ProBono);
        $payload = ['incurred_on' => '2026-11-03', 'description' => 'Filing fee', 'amount_cents' => 100];

        $this->postJson("/api/matters/{$matter->id}/expenses", $payload + ['billable' => true])->assertJsonValidationErrors('billable');
        $this->postJson("/api/matters/{$matter->id}/expenses", $payload)->assertCreated()->assertJsonPath('data.billable', false);
    }

    public function test_paralegals_cant_record_expenses_and_other_firms_matters_are_not_found(): void
    {
        $matter = $this->matter();
        $payload = ['incurred_on' => '2026-11-03', 'description' => 'Copies', 'amount_cents' => 100];

        $this->actingAs($this->member(Role::Paralegal, $this->lawyer->currentFirm))
            ->postJson("/api/matters/{$matter->id}/expenses", $payload)->assertForbidden();

        $this->actingAs($this->lawyer)
            ->postJson('/api/matters/'.$this->matter(user: $this->member(Role::Owner))->id.'/expenses', $payload)->assertNotFound();
    }

    public function test_editing_and_deleting_keep_an_audit_trail(): void
    {
        $matter = $this->matter();
        $id = $this->postJson("/api/matters/{$matter->id}/expenses", ['incurred_on' => '2026-11-03', 'description' => 'Copies', 'amount_cents' => 1200])->json('data.id');

        $this->putJson("/api/expenses/{$id}", ['amount_cents' => 1500])->assertOk()->assertJsonPath('data.amount_cents', 1500);
        $this->assertDatabaseHas('audit_logs', ['action' => 'expense.updated', 'subject_id' => $id]);

        $this->deleteJson("/api/expenses/{$id}")->assertNoContent();
        $this->assertSoftDeleted('expenses', ['id' => $id]);
        $this->getJson("/api/matters/{$matter->id}/billing")->assertJsonCount(0, 'expenses');
    }
}
