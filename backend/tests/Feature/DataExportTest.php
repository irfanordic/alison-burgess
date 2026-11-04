<?php

namespace Tests\Feature;

use App\Actions\BuildFirmExport;
use App\Enums\Role;
use App\Jobs\BuildDataExport;
use App\Models\Contact;
use App\Models\DataExport;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\GmailAccount;
use App\Models\Matter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class DataExportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
        $this->owner = $this->member(Role::Owner);
        $this->actingAs($this->owner);
        $this->withHeader('Referer', 'http://localhost:3000');
    }

    /** Asks for an export and runs the queued job right away, as the worker would. */
    private function buildExport(): DataExport
    {
        $id = $this->postJson('/api/exports')->assertAccepted()->json('data.id');
        (new BuildDataExport($id))->handle(app(BuildFirmExport::class));

        return DataExport::findOrFail($id);
    }

    private function openZip(DataExport $export): ZipArchive
    {
        $local = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($local, Storage::disk('documents')->get($export->path));
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($local));

        return $zip;
    }

    /** @return list<array<string, string>> */
    private function csv(ZipArchive $zip, string $name): array
    {
        $lines = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), preg_split('/\R/', trim((string) $zip->getFromName("data/{$name}.csv"))));
        $header = array_shift($lines);

        return array_map(fn ($line) => array_combine($header, $line), $lines);
    }

    private function documentWithFile(Matter $matter, string $originalName, string $bytes): DocumentVersion
    {
        $document = Document::forceCreate(['firm_id' => $matter->firm_id, 'matter_id' => $matter->id, 'name' => 'Signed will']);
        $path = "firm-{$matter->firm_id}/matter-{$matter->id}/".uniqid().'.pdf';
        Storage::disk('documents')->put($path, $bytes);

        return DocumentVersion::forceCreate([
            'firm_id' => $matter->firm_id, 'document_id' => $document->id, 'version' => 1, 'disk' => 'documents', 'path' => $path,
            'original_name' => $originalName, 'mime_type' => 'application/pdf', 'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
        ]);
    }

    public function test_an_owner_starts_an_export_in_the_background(): void
    {
        Queue::fake();

        $this->postJson('/api/exports')->assertAccepted()->assertJsonPath('data.status', 'queued');

        Queue::assertPushed(BuildDataExport::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'firm.export_requested', 'user_id' => $this->owner->id]);
    }

    public function test_only_owners_can_export(): void
    {
        Queue::fake();

        foreach ([Role::Lawyer, Role::Paralegal] as $role) {
            $this->actingAs($this->member($role, $this->owner->currentFirm));
            $this->postJson('/api/exports')->assertForbidden();
            $this->getJson('/api/exports')->assertForbidden();
        }

        Queue::assertNothingPushed();
    }

    public function test_one_export_at_a_time(): void
    {
        Queue::fake();
        $this->postJson('/api/exports')->assertAccepted();

        $this->postJson('/api/exports')->assertConflict();
    }

    public function test_the_zip_has_every_table_and_every_document_but_no_secrets(): void
    {
        $matter = Matter::factory()->for($this->owner->currentFirm)->create(['title' => 'Estate of Elena Rivera']);
        Contact::factory()->for($this->owner->currentFirm)->create(['type' => 'person', 'first_name' => 'Maria', 'last_name' => 'Rivera']);
        $version = $this->documentWithFile($matter, 'Will (signed).pdf', '%PDF-1.7 the will');
        GmailAccount::forceCreate(['firm_id' => $matter->firm_id, 'user_id' => $this->owner->id, 'email' => 'owner@gmail.test', 'access_token' => 'secret-access', 'refresh_token' => 'secret-refresh', 'token_expires_at' => now()->addHour()]);

        $export = $this->buildExport();

        $this->assertSame(DataExport::STATUS_READY, $export->status);
        $this->assertSame(1, $export->file_count);
        $this->assertTrue($export->expires_at->isAfter(now()->addDays(6)));

        $zip = $this->openZip($export);
        $this->assertNotFalse($zip->getFromName('README.txt'));
        $this->assertSame(['Maria Rivera'], array_column($this->csv($zip, 'contacts'), 'display_name'));
        $this->assertSame(['Estate of Elena Rivera'], array_column($this->csv($zip, 'matters'), 'title'));
        $this->assertNotFalse($zip->getFromName('data/time_entries.csv')); // empty tables still get their column names

        $versions = $this->csv($zip, 'document_versions');
        $fileInZip = $versions[0]['file_in_zip'];
        $this->assertSame(sprintf('files/%s/%d-v1-Will _signed_.pdf', $matter->fresh()->reference, $version->document_id), $fileInZip);
        $this->assertSame('%PDF-1.7 the will', $zip->getFromName($fileInZip));
        $this->assertArrayNotHasKey('path', $versions[0]);

        $everything = implode("\n", array_map(fn ($i) => (string) $zip->getFromIndex($i), range(0, $zip->numFiles - 1)));
        $this->assertStringNotContainsString('secret-refresh', $everything);
        $this->assertArrayNotHasKey('refresh_token', $this->csv($zip, 'gmail_accounts')[0]);
        $members = $this->csv($zip, 'members');
        $this->assertSame([$this->owner->email], array_column($members, 'email'));
        $this->assertArrayNotHasKey('password', $members[0]);
    }

    public function test_another_firms_data_is_never_in_the_export(): void
    {
        $outsider = $this->member(Role::Owner);
        Contact::factory()->for($outsider->currentFirm)->create(['type' => 'person', 'first_name' => 'Rosa', 'last_name' => 'Outsider']);
        $theirMatter = Matter::factory()->for($outsider->currentFirm)->create();
        $this->documentWithFile($theirMatter, 'theirs.pdf', 'their secret');

        $zip = $this->openZip($this->buildExport());

        $this->assertSame([], $this->csv($zip, 'contacts'));
        $this->assertSame(0, $this->buildExport()->file_count);
        $this->assertFalse(str_contains(implode("\n", array_map(fn ($i) => (string) $zip->getFromIndex($i), range(0, $zip->numFiles - 1))), 'their secret'));
    }

    public function test_spreadsheet_formulas_in_the_data_are_defused(): void
    {
        Contact::factory()->for($this->owner->currentFirm)->create(['type' => 'organization', 'organization_name' => '=HYPERLINK("http://evil.test","Click")']);

        $zip = $this->openZip($this->buildExport());

        $this->assertSame('\'=HYPERLINK("http://evil.test","Click")', $this->csv($zip, 'contacts')[0]['display_name']);
    }

    public function test_a_ready_export_downloads_through_a_short_lived_audited_link(): void
    {
        $export = $this->buildExport();

        $url = $this->postJson("/api/exports/{$export->id}/link")->assertOk()->json('url');
        $this->assertDatabaseHas('audit_logs', ['action' => 'firm.export_downloaded', 'subject_id' => $export->id]);

        $response = $this->get($url)->assertOk();
        $this->assertStringContainsString('attachment; filename=alison-burgess-export-', $response->headers->get('Content-Disposition'));

        $this->get("/api/exports/{$export->id}/download")->assertForbidden(); // no signature
    }

    public function test_another_firms_owner_cannot_see_or_download_our_export(): void
    {
        $export = $this->buildExport();

        $this->actingAs($this->member(Role::Owner));

        $this->getJson('/api/exports')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("/api/exports/{$export->id}/link")->assertNotFound();
    }

    public function test_old_exports_are_deleted_and_can_no_longer_be_downloaded(): void
    {
        $export = $this->buildExport();
        $path = $export->path;
        $url = $this->postJson("/api/exports/{$export->id}/link")->json('url');

        $this->travel(DataExport::KEEP_DAYS + 1)->days();
        $this->artisan('exports:prune')->assertSuccessful();

        Storage::disk('documents')->assertMissing($path);
        $this->assertSame(DataExport::STATUS_EXPIRED, $export->fresh()->status);
        $this->postJson("/api/exports/{$export->id}/link")->assertStatus(410);
        $this->assertContains($this->get($url)->status(), [403, 410]); // link expired too
    }

    public function test_a_job_handed_out_twice_builds_the_export_only_once(): void
    {
        $export = $this->buildExport();
        $path = $export->path;

        (new BuildDataExport($export->id))->handle(app(BuildFirmExport::class));

        $this->assertSame($path, $export->fresh()->path);
        $this->assertCount(1, Storage::disk('documents')->allFiles('exports'));
    }

    /** When a new firm-owned table is added, this fails until it's added to the export (or deliberately left out). */
    public function test_every_firm_owned_table_is_exported(): void
    {
        $leftOut = [
            'memberships', // exported as members.csv, joined with users
            'timers', // a running stopwatch, not a record
            'data_exports', // the exports themselves
        ];

        $firmTables = collect(DB::select(
            "select table_name from information_schema.columns where table_schema = current_schema() and column_name = 'firm_id'"
        ))->pluck('table_name')->sort()->values()->all();

        $covered = collect(array_keys(BuildFirmExport::TABLES))->merge($leftOut)->sort()->values()->all();

        $this->assertSame($firmTables, $covered);
    }

    public function test_a_failed_build_is_marked_failed_with_a_safe_message(): void
    {
        Queue::fake();
        $id = $this->postJson('/api/exports')->json('data.id');

        (new BuildDataExport($id))->failed(new \RuntimeException('disk full at /secret/path'));

        $this->getJson('/api/exports')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'failed')
            ->assertJsonPath('data.0.error', 'The export could not be built. Please try again.');
        $this->postJson('/api/exports')->assertAccepted(); // and the owner can try again
    }
}
