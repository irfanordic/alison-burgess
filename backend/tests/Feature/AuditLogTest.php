<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Support\Audit;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_owners_can_read_their_firms_audit_log(): void
    {
        $owner = $this->member(Role::Owner);
        $this->actingAs($owner);
        Audit::record('test.event', $owner);

        $this->getJson('/api/audit-logs')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'test.event')
            ->assertJsonPath('data.0.user.name', $owner->name);
    }

    public function test_lawyers_and_paralegals_cannot_read_the_audit_log(): void
    {
        foreach ([Role::Lawyer, Role::Paralegal] as $role) {
            $this->actingAs($this->member($role))->getJson('/api/audit-logs')->assertForbidden();
        }
    }

    public function test_a_firm_never_sees_another_firms_entries(): void
    {
        $ours = $this->member(Role::Owner);
        $theirs = $this->member(Role::Owner);

        Audit::record('their.secret', $theirs, actor: $theirs);
        Audit::record('our.event', $ours, actor: $ours);

        $this->actingAs($ours)->getJson('/api/audit-logs')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'our.event');

        $this->assertSame(['our.event'], AuditLog::pluck('action')->all());
    }

    public function test_tenant_queries_return_nothing_without_a_current_firm(): void
    {
        $owner = $this->member(Role::Owner);
        Audit::record('some.event', $owner, actor: $owner);
        Audit::record('auth.login_failed', metadata: ['email' => 'nobody@example.test']); // no firm

        $this->assertGuest();
        $this->assertSame(0, AuditLog::count());
        $this->assertSame(2, AuditLog::withoutGlobalScopes()->count());
    }

    public function test_entries_cannot_be_changed_through_the_model(): void
    {
        $owner = $this->member(Role::Owner);
        $this->actingAs($owner);
        $log = Audit::record('original.action', $owner);

        $this->expectException(LogicException::class);
        $log->update(['action' => 'rewritten']);
    }

    public function test_the_database_itself_refuses_updates_and_deletes(): void
    {
        $owner = $this->member(Role::Owner);
        Audit::record('original.action', $owner, actor: $owner);

        foreach ([
            fn () => DB::table('audit_logs')->update(['action' => 'rewritten']),
            fn () => DB::table('audit_logs')->delete(),
        ] as $tamper) {
            try {
                DB::transaction($tamper);
                $this->fail('The database allowed an audit log to be changed.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }

        $this->assertDatabaseHas('audit_logs', ['action' => 'original.action']);
    }
}
