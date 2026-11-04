<?php

namespace App\Http\Controllers;

use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Matter;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\File;
use Throwable;

/**
 * Files on a matter. Every member of the firm may upload and organise them.
 *
 * Unlike hearings and tasks, documents can still be added to a closed matter:
 * the final court decree or a signed will often arrives after the work is done,
 * and the file has to stay complete.
 */
class DocumentController extends Controller
{
    public const DISK = 'documents';

    /** PDFs, Word documents and photos/scans — checked by reading the file, not trusting its name. */
    public const TYPES = ['pdf', 'docx', 'jpg', 'jpeg', 'png', 'webp', 'heic'];

    public const MAX_KILOBYTES = 50 * 1024; // 50 MB

    /** How long a download link works. Long enough to click, too short to be useful if it leaks. */
    public const LINK_MINUTES = 5;

    /**
     * GET /api/matters/{matter}/documents — active documents, by folder then name,
     * each with its version history. `folders` lists the folders already in use.
     */
    public function index(Matter $matter): AnonymousResourceCollection
    {
        $documents = $matter->documents()->active()
            ->with('versions.uploader:id,name')
            ->orderByRaw('folder asc nulls first')->orderBy('name')->orderBy('id')
            ->get();

        return DocumentResource::collection($documents)->additional([
            'folders' => $documents->pluck('folder')->filter()->unique()->sort()->values(),
        ]);
    }

    /** POST /api/matters/{matter}/documents (multipart) — file, optional name and folder. */
    public function store(Request $request, Matter $matter): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', $this->fileRule()],
            'name' => ['nullable', 'string', 'max:200'],
            'folder' => ['nullable', 'string', 'max:80'],
        ]);

        /** @var UploadedFile $file */
        $file = $data['file'];

        $document = $this->withStoredFile($file, $matter, function (array $stored) use ($request, $matter, $data, $file) {
            $document = new Document([
                // Default name: the file's name without ".pdf".
                'name' => $data['name'] ?? (mb_substr(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 0, 200) ?: 'Untitled'),
                'folder' => $data['folder'] ?? null,
            ]);
            $document->matter_id = $matter->id;
            $document->created_by = $request->user()->id;
            $document->save();

            $version = $this->addVersion($document, $stored, $request);

            Audit::record('document.uploaded', $document, after: [
                ...Arr::only($document->getAttributes(), ['matter_id', 'name', 'folder']),
                ...$this->fileFacts($version),
            ]);

            return $document;
        });

        return DocumentResource::make($document->load('versions.uploader:id,name'))->response()->setStatusCode(201);
    }

    /**
     * POST /api/documents/{document}/versions (multipart) — replace the file.
     * The old file stays, downloadable, as an earlier version.
     */
    public function storeVersion(Request $request, Document $document): DocumentResource|JsonResponse
    {
        if ($document->isArchived()) {
            return response()->json(['message' => 'This document was archived.'], 409);
        }

        $data = $request->validate(['file' => ['required', $this->fileRule()]]);

        $this->withStoredFile($data['file'], $document->matter, function (array $stored) use ($request, $document) {
            // Lock the document so two uploads at once can't both become "version 3".
            Document::whereKey($document->id)->lockForUpdate()->first();
            $previous = $document->currentVersion()->first();

            $version = $this->addVersion($document, $stored, $request);

            Audit::record('document.version_added', $document,
                before: $previous ? $this->fileFacts($previous) : null,
                after: $this->fileFacts($version));
        });

        return DocumentResource::make($document->load('versions.uploader:id,name'));
    }

    /** PUT /api/documents/{document} — rename or move to another folder. */
    public function update(Request $request, Document $document): DocumentResource|JsonResponse
    {
        if ($document->isArchived()) {
            return response()->json(['message' => 'This document was archived.'], 409);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:200'],
            'folder' => ['sometimes', 'nullable', 'string', 'max:80'],
            'original_held_at' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($document, $data) {
            $document->fill($data);
            if (! $document->isDirty()) {
                return;
            }

            $original = $document->getRawOriginal();
            $document->save();
            $changed = array_keys(Arr::except($document->getChanges(), ['updated_at']));

            Audit::record('document.updated', $document, before: Arr::only($original, $changed), after: Arr::only($document->getAttributes(), $changed));
        });

        return DocumentResource::make($document->load('versions.uploader:id,name'));
    }

    /** POST /api/documents/{document}/archive — hidden from the matter, kept (with its files) as a record. */
    public function archive(Request $request, Document $document): DocumentResource|JsonResponse
    {
        if ($document->isArchived()) {
            return response()->json(['message' => 'This document was already archived.'], 409);
        }

        DB::transaction(function () use ($request, $document) {
            $document->forceFill(['archived_at' => now(), 'archived_by' => $request->user()->id])->save();
            Audit::record('document.archived', $document, before: Arr::only($document->getAttributes(), ['name', 'folder']));
        });

        return DocumentResource::make($document->load('versions.uploader:id,name'));
    }

    /**
     * POST /api/document-versions/{version}/link — a download link that works for a few minutes.
     *
     * The link is signed: Laravel adds an expiry time and a signature made with the
     * app's secret key. Changing the version number or the expiry breaks the
     * signature, so the link can't be edited to reach another file or to last longer.
     * Asking for a link is a "who opened this client's file" event, so it's audited.
     */
    public function link(DocumentVersion $version): JsonResponse
    {
        $expiresAt = now()->addMinutes(self::LINK_MINUTES);

        // Relative (no host), so it works through the frontend's /backend proxy.
        $url = URL::temporarySignedRoute('document-versions.download', $expiresAt, ['id' => $version->id], absolute: false);

        Audit::record('document.download_link_created', $version->document, metadata: ['version' => $version->version, 'expires_at' => $expiresAt->toIso8601String()]);

        return response()->json(['url' => $url, 'expires_at' => $expiresAt->toIso8601String()]);
    }

    private function fileRule(): File
    {
        return File::types(self::TYPES)->max(self::MAX_KILOBYTES);
    }

    /**
     * Writes the file to storage, then runs $save (the database part) in a transaction.
     *
     * Storage and the database can't share one transaction, so if saving the rows
     * fails we delete the file we just wrote. Otherwise it would sit in storage
     * forever, with nothing pointing at it.
     *
     * @template T
     *
     * @param  callable(array<string, mixed>): T  $save
     * @return T
     */
    private function withStoredFile(UploadedFile $file, Matter $matter, callable $save): mixed
    {
        $stored = [
            // A random name chosen by us; the extension comes from the file's real contents.
            'path' => $file->store("firm-{$matter->firm_id}/matter-{$matter->id}", self::DISK),
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
        ];

        try {
            return DB::transaction(fn () => $save($stored));
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($stored['path']);
            throw $e;
        }
    }

    /** @param  array<string, mixed>  $stored */
    private function addVersion(Document $document, array $stored, Request $request): DocumentVersion
    {
        $version = new DocumentVersion;
        $version->forceFill([
            ...$stored,
            'firm_id' => $document->firm_id,
            'document_id' => $document->id,
            'version' => ((int) $document->versions()->reorder()->max('version')) + 1,
            'disk' => self::DISK,
            'uploaded_by' => $request->user()->id,
        ])->save();

        return $version;
    }

    /** @return array<string, mixed> */
    private function fileFacts(DocumentVersion $version): array
    {
        return Arr::only($version->getAttributes(), ['version', 'original_name', 'mime_type', 'size', 'sha256']);
    }
}
