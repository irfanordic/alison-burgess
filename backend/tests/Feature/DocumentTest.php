<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Http\Controllers\DocumentController;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Matter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    use RefreshDatabase;

    private User $paralegal;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
        $this->paralegal = $this->member(Role::Paralegal);
        $this->actingAs($this->paralegal);
    }

    private function matter(?User $user = null): Matter
    {
        return Matter::factory()->for(($user ?? $this->paralegal)->currentFirm)->create();
    }

    /** A real file from tests/fixtures, so the type check reads actual contents. */
    private function fixture(string $name, ?string $uploadAs = null): UploadedFile
    {
        return new UploadedFile(base_path("tests/fixtures/{$name}"), $uploadAs ?? $name, null, null, true);
    }

    /** @param  array<string, mixed>  $fields */
    private function upload(Matter $matter, ?UploadedFile $file = null, array $fields = []): Document
    {
        $id = $this->post("/api/matters/{$matter->id}/documents", ['file' => $file ?? $this->fixture('medical-certificate.pdf')] + $fields, ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');

        return Document::findOrFail($id);
    }

    public function test_anyone_in_the_firm_can_upload_a_document(): void
    {
        $matter = $this->matter();

        $response = $this->post("/api/matters/{$matter->id}/documents", [
            'file' => $this->fixture('medical-certificate.pdf'),
            'folder' => 'Medical',
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'medical-certificate') // defaults to the file name, without ".pdf"
            ->assertJsonPath('data.folder', 'Medical')
            ->assertJsonPath('data.versions.0.version', 1)
            ->assertJsonPath('data.versions.0.original_name', 'medical-certificate.pdf')
            ->assertJsonPath('data.versions.0.mime_type', 'application/pdf')
            ->assertJsonPath('data.versions.0.uploaded_by', $this->paralegal->name);

        $version = DocumentVersion::sole();
        Storage::disk('documents')->assertExists($version->path);
        // Stored under a random name we chose, not the uploader's file name.
        $this->assertStringStartsWith("firm-{$matter->firm_id}/matter-{$matter->id}/", $version->path);
        $this->assertStringNotContainsString('medical-certificate', $version->path);
        $this->assertSame(hash_file('sha256', base_path('tests/fixtures/medical-certificate.pdf')), $version->sha256);

        $log = AuditLog::where('action', 'document.uploaded')->sole();
        $this->assertSame($this->paralegal->id, $log->user_id);
        $this->assertSame($version->sha256, $log->after['sha256']);
        $this->assertSame($response->json('data.id'), $log->subject_id);
    }

    public function test_word_documents_and_photos_are_accepted(): void
    {
        $matter = $this->matter();

        $this->upload($matter, $this->fixture('engagement-letter.docx'), ['name' => 'Engagement letter']);
        $this->upload($matter, $this->fixture('signed-plan-page-1.png'));

        $this->assertSame(2, Document::count());
    }

    public function test_a_very_long_file_name_still_makes_a_valid_document_name(): void
    {
        $longName = str_repeat('Rivera ', 32).'.pdf'; // 228 characters; names hold 200

        $this->upload($this->matter(), $this->fixture('medical-certificate.pdf', $longName));

        $this->assertSame(200, mb_strlen(Document::sole()->name));
        $this->assertSame($longName, DocumentVersion::sole()->original_name);
    }

    public function test_the_type_is_checked_from_the_contents_not_the_name(): void
    {
        // A web page renamed to look like a PDF. Trusting the name would let someone
        // store HTML (which a browser runs) as a "petition".
        $path = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($path, '<html><body><script>alert(1)</script></body></html>');
        $page = new UploadedFile($path, 'petition.pdf', 'application/pdf', null, true);

        $this->post("/api/matters/{$this->matter()->id}/documents", ['file' => $page], ['Accept' => 'application/json'])
            ->assertJsonValidationErrors('file');

        $this->assertSame(0, Document::count());
        $this->assertEmpty(Storage::disk('documents')->allFiles());
    }

    public function test_files_over_50_mb_and_other_types_are_rejected(): void
    {
        $url = "/api/matters/{$this->matter()->id}/documents";

        $this->post($url, ['file' => UploadedFile::fake()->create('huge-scan.pdf', 50 * 1024 + 1, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertJsonValidationErrors('file');
        $this->post($url, ['file' => UploadedFile::fake()->create('setup.exe', 10, 'application/x-msdownload')], ['Accept' => 'application/json'])
            ->assertJsonValidationErrors('file');
        $this->post($url, [], ['Accept' => 'application/json'])->assertJsonValidationErrors('file');
    }

    public function test_replacing_a_file_keeps_the_old_one_as_a_version(): void
    {
        $document = $this->upload($this->matter());
        $first = DocumentVersion::sole();

        $this->post("/api/documents/{$document->id}/versions", ['file' => $this->fixture('medical-certificate.pdf', 'medical-certificate-signed.pdf')], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.versions.*.version', [2, 1]) // newest first
            ->assertJsonPath('data.versions.0.original_name', 'medical-certificate-signed.pdf');

        Storage::disk('documents')->assertExists($first->path);
        $this->assertCount(2, Storage::disk('documents')->allFiles());

        $log = AuditLog::where('action', 'document.version_added')->sole();
        $this->assertSame(1, $log->before['version']);
        $this->assertSame(2, $log->after['version']);
    }

    public function test_renaming_and_moving_to_a_folder_is_recorded(): void
    {
        $matter = $this->matter();
        $document = $this->upload($matter);
        $this->upload($matter, fields: ['name' => 'Petition', 'folder' => 'Court filings']);

        $this->putJson("/api/documents/{$document->id}", ['name' => 'Medical certificate (Dr. Okafor)', 'folder' => 'Medical'])
            ->assertOk()
            ->assertJsonPath('data.folder', 'Medical');

        $log = AuditLog::where('action', 'document.updated')->sole();
        $this->assertSame(['name' => 'medical-certificate', 'folder' => null], $log->before);

        $this->getJson("/api/matters/{$matter->id}/documents")
            ->assertJsonPath('folders', ['Court filings', 'Medical'])
            ->assertJsonPath('data.*.name', ['Petition', 'Medical certificate (Dr. Okafor)']); // by folder, then name

        $this->putJson("/api/documents/{$document->id}", ['name' => ''])->assertJsonValidationErrors('name');
    }

    public function test_where_the_signed_original_is_kept_can_be_recorded_and_cleared(): void
    {
        // A scan is only a copy; for a will, the court usually wants the signed paper.
        $document = $this->upload($this->matter());

        $this->putJson("/api/documents/{$document->id}", ['original_held_at' => 'Vault, drawer 3'])
            ->assertOk()
            ->assertJsonPath('data.original_held_at', 'Vault, drawer 3');

        $log = AuditLog::where('action', 'document.updated')->sole();
        $this->assertSame(['original_held_at' => null], $log->before);
        $this->assertSame(['original_held_at' => 'Vault, drawer 3'], $log->after);

        $this->putJson("/api/documents/{$document->id}", ['original_held_at' => null])
            ->assertOk()
            ->assertJsonPath('data.original_held_at', null);
    }

    public function test_where_the_original_is_kept_has_a_length_limit(): void
    {
        $document = $this->upload($this->matter());

        $this->putJson("/api/documents/{$document->id}", ['original_held_at' => str_repeat('a', 256)])
            ->assertJsonValidationErrors('original_held_at');
        $this->putJson("/api/documents/{$document->id}", ['original_held_at' => str_repeat('a', 255)])
            ->assertOk();
    }

    public function test_archiving_hides_a_document_but_keeps_its_files(): void
    {
        $matter = $this->matter();
        $document = $this->upload($matter);

        $this->postJson("/api/documents/{$document->id}/archive")->assertOk()->assertJsonPath('data.archived', true);

        $this->getJson("/api/matters/{$matter->id}/documents")->assertJsonCount(0, 'data');
        Storage::disk('documents')->assertExists(DocumentVersion::sole()->path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'document.archived', 'subject_id' => $document->id]);

        $this->post("/api/documents/{$document->id}/versions", ['file' => $this->fixture('medical-certificate.pdf')], ['Accept' => 'application/json'])->assertConflict();
        $this->putJson("/api/documents/{$document->id}", ['name' => 'Back'])->assertConflict();
        $this->putJson("/api/documents/{$document->id}", ['original_held_at' => 'Vault, drawer 3'])->assertConflict();
    }

    public function test_a_closed_matter_can_still_receive_documents(): void
    {
        // The final decree or the signed will often arrives after the matter is closed.
        $matter = $this->matter();
        $matter->forceFill(['status' => Matter::STATUS_CLOSED])->save();

        $this->upload($matter);

        $this->assertSame(1, Document::count());
    }

    public function test_a_signed_link_downloads_the_file_for_a_few_minutes(): void
    {
        $this->upload($this->matter());
        $version = DocumentVersion::sole();

        $url = $this->postJson("/api/document-versions/{$version->id}/link")
            ->assertOk()
            ->assertJsonStructure(['url', 'expires_at'])
            ->json('url');
        $this->assertStringStartsWith("/api/document-versions/{$version->id}/download?expires=", $url);
        $this->assertDatabaseHas('audit_logs', ['action' => 'document.download_link_created', 'subject_id' => $version->document_id]);

        // The link alone is enough: no login, like clicking it in a fresh browser.
        $this->app['auth']->forgetGuards();

        $response = $this->get($url)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload('medical-certificate.pdf');
        $this->assertSame(file_get_contents(base_path('tests/fixtures/medical-certificate.pdf')), $response->streamedContent());

        $this->travel(DocumentController::LINK_MINUTES + 1)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_an_edited_or_unsigned_link_is_refused(): void
    {
        $matter = $this->matter();
        $this->upload($matter);
        $this->upload($matter);
        [$first, $second] = DocumentVersion::orderBy('id')->get();

        $url = $this->postJson("/api/document-versions/{$first->id}/link")->json('url');
        $this->app['auth']->forgetGuards();

        // Pointing a valid link at another file breaks the signature.
        $this->get(str_replace("/{$first->id}/", "/{$second->id}/", $url))->assertForbidden();
        $this->get("/api/document-versions/{$first->id}/download")->assertForbidden();
    }

    public function test_another_firms_documents_are_not_found(): void
    {
        $theirMatter = $this->matter($this->member(Role::Owner));
        $this->actingAs($theirMatter->firm->memberships()->first()->user);
        $theirs = $this->upload($theirMatter);
        $theirVersion = DocumentVersion::sole();
        $this->actingAs($this->paralegal);

        $this->getJson("/api/matters/{$theirMatter->id}/documents")->assertNotFound();
        $this->post("/api/matters/{$theirMatter->id}/documents", ['file' => $this->fixture('medical-certificate.pdf')], ['Accept' => 'application/json'])->assertNotFound();
        $this->post("/api/documents/{$theirs->id}/versions", ['file' => $this->fixture('medical-certificate.pdf')], ['Accept' => 'application/json'])->assertNotFound();
        $this->putJson("/api/documents/{$theirs->id}", ['name' => 'Sneaky'])->assertNotFound();
        $this->postJson("/api/documents/{$theirs->id}/archive")->assertNotFound();
        $this->postJson("/api/document-versions/{$theirVersion->id}/link")->assertNotFound();
    }
}
