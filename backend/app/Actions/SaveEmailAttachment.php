<?php

namespace App\Actions;

use App\Http\Controllers\DocumentController;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\EmailFiling;
use App\Models\EmailMessage;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;
use Throwable;

/**
 * Turns an email attachment into a document on the matter, with exactly the
 * same rules as an upload: the type is checked from the contents, the size is
 * capped, the file gets a random name we choose, and its fingerprint is kept.
 *
 * This repeats a few lines of DocumentController's private upload code on
 * purpose: that controller is being changed in the "original held at" slice,
 * and sharing the code is easier once that lands.
 */
class SaveEmailAttachment
{
    /**
     * @param  array{attachment_id: string, filename: string, mime_type: string, size: int}  $attachment
     */
    public function handle(User $user, EmailFiling $filing, EmailMessage $message, array $attachment, string $bytes, ?string $folder): Document
    {
        // Through a temporary file, so the same validation rule as an upload can read it.
        $temporary = tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($temporary, $bytes);

        try {
            $file = new UploadedFile($temporary, $attachment['filename'], $attachment['mime_type'], null, true);

            // A ValidationException becomes a normal 422 answer, like a bad upload.
            Validator::make(['file' => $file], [
                'file' => [File::types(DocumentController::TYPES)->max(DocumentController::MAX_KILOBYTES)],
            ])->validate();

            $matter = $filing->matter;
            $path = $file->store("firm-{$matter->firm_id}/matter-{$matter->id}", DocumentController::DISK);

            try {
                return DB::transaction(function () use ($user, $filing, $message, $attachment, $file, $folder, $path, $matter) {
                    $document = new Document([
                        'name' => Str::limit(pathinfo($attachment['filename'], PATHINFO_FILENAME), 200, '') ?: 'Attachment',
                        'folder' => $folder,
                    ]);
                    $document->matter_id = $matter->id;
                    $document->created_by = $user->id;
                    $document->save();

                    $version = new DocumentVersion;
                    $version->forceFill([
                        'firm_id' => $document->firm_id,
                        'document_id' => $document->id,
                        'version' => 1,
                        'disk' => DocumentController::DISK,
                        'path' => $path,
                        'original_name' => mb_substr($attachment['filename'], 0, 255),
                        'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                        'size' => $file->getSize(),
                        'sha256' => hash_file('sha256', $file->getRealPath()),
                        'uploaded_by' => $user->id,
                    ])->save();

                    Audit::record('document.uploaded', $document,
                        after: [
                            'matter_id' => $matter->id,
                            'name' => $document->name,
                            'folder' => $document->folder,
                            'version' => 1,
                            'original_name' => $version->original_name,
                            'mime_type' => $version->mime_type,
                            'size' => $version->size,
                            'sha256' => $version->sha256,
                        ],
                        // Where it came from, so the trail leads back to the email.
                        metadata: ['source' => 'email', 'email_filing_id' => $filing->id, 'email_message_id' => $message->id]);

                    return $document;
                });
            } catch (Throwable $e) {
                // The database part failed: don't leave an orphan file in storage.
                Storage::disk(DocumentController::DISK)->delete($path);
                throw $e;
            }
        } finally {
            @unlink($temporary);
        }
    }
}
