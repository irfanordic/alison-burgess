<?php

namespace App\Actions;

use App\Http\Controllers\DocumentController;
use App\Models\DataExport;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Builds the "everything" ZIP for one firm (F9):
 *
 *   README.txt              what's inside and how to read it
 *   data/contacts.csv       one CSV per table, every row of this firm
 *   data/…
 *   files/2026-0002/…       every version of every document, by matter
 *
 * It reads the tables directly (not through the models) so the export is
 * complete and boring: the same columns the database has, nothing renamed.
 * Secrets never leave: passwords, two-factor secrets, Gmail tokens and
 * invitation tokens are left out.
 */
class BuildFirmExport
{
    /**
     * Firm-owned tables, and the columns we never export.
     *
     * @var array<string, list<string>>
     */
    public const TABLES = [
        'contacts' => [],
        'conflict_checks' => [],
        'matters' => [],
        'matter_participants' => [],
        'matter_key_dates' => [],
        'stages' => [],
        'stage_changes' => [],
        'deadline_rules' => [],
        'deadlines' => [],
        'tasks' => [],
        'events' => [],
        'reminders' => [],
        'documents' => [],
        'document_versions' => ['disk', 'path'], // storage details; see the file_in_zip column instead
        'rate_tiers' => [],
        'time_entries' => [],
        'expenses' => [],
        'invoices' => [],
        'invoice_lines' => [],
        'payments' => [],
        'email_threads' => [],
        'email_messages' => [],
        'email_filings' => [],
        'gmail_accounts' => ['access_token', 'refresh_token'],
        'invitations' => ['token_hash'],
        'audit_logs' => [],
    ];

    /** How many rows are read from the database at a time, so a big table never fills memory. */
    private const CHUNK = 1000;

    public function handle(DataExport $export): void
    {
        $firmId = (int) $export->firm_id;
        $workDir = storage_path('app/private/tmp/export-'.$export->id.'-'.Str::random(8));
        File::ensureDirectoryExists($workDir);

        try {
            $zipPath = $workDir.'/export.zip';
            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the ZIP file.');
            }

            $zip->addFromString('README.txt', $this->readme($export));
            $this->addCsv($zip, $workDir, 'firm', DB::table('firms')->where('id', $firmId), []);
            $this->addCsv($zip, $workDir, 'members', $this->membersQuery($firmId), []);

            foreach (self::TABLES as $table => $hidden) {
                $query = DB::table($table)->where('firm_id', $firmId);
                if ($table === 'document_versions') {
                    $fileNames = $this->fileNames($firmId);
                    $this->addCsv($zip, $workDir, $table, $query, $hidden, fn (object $row) => ['file_in_zip' => $fileNames[$row->id]]);
                } else {
                    $this->addCsv($zip, $workDir, $table, $query, $hidden);
                }
            }

            $fileCount = $this->addDocumentFiles($zip, $workDir, $firmId);

            // The ZIP is only written to disk here. The temporary files it points at must exist until then.
            if (! $zip->close()) {
                throw new RuntimeException('Could not finish the ZIP file.');
            }

            $path = "exports/firm-{$firmId}/".Str::uuid().'.zip';
            $stream = fopen($zipPath, 'rb');
            Storage::disk(DocumentController::DISK)->writeStream($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            $export->forceFill([
                'status' => DataExport::STATUS_READY,
                'disk' => DocumentController::DISK,
                'path' => $path,
                'size' => filesize($zipPath),
                'file_count' => $fileCount,
                'completed_at' => now(),
                'expires_at' => now()->addDays(DataExport::KEEP_DAYS),
            ])->save();
        } finally {
            File::deleteDirectory($workDir);
        }
    }

    /** Users aren't firm-owned (one person can belong to several firms), so members come through memberships. */
    private function membersQuery(int $firmId): Builder
    {
        return DB::table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.firm_id', $firmId)
            ->select([
                'memberships.id', 'users.id as user_id', 'users.name', 'users.email', 'memberships.role',
                'memberships.created_at as joined_at', DB::raw('users.two_factor_confirmed_at is not null as two_factor_enabled'),
            ]);
    }

    /**
     * @param  list<string>  $hidden
     * @param  (callable(object): array<string, mixed>)|null  $extra  more columns for each row
     */
    private function addCsv(ZipArchive $zip, string $workDir, string $name, Builder $query, array $hidden, ?callable $extra = null): void
    {
        $csvPath = "{$workDir}/{$name}.csv";
        $handle = fopen($csvPath, 'wb');
        $header = null;

        // lazyById reads 1,000 rows, writes them, then fetches the next 1,000 ("keyset paging").
        $idColumn = $name === 'members' ? 'memberships.id' : 'id';
        foreach ($query->lazyById(self::CHUNK, $idColumn, 'id') as $row) {
            $values = array_diff_key((array) $row, array_flip($hidden));
            if ($extra !== null) {
                $values += $extra($row);
            }
            if ($header === null) {
                $header = array_keys($values);
                $this->writeRow($handle, $header);
            }
            $this->writeRow($handle, array_map($this->cell(...), array_values($values)));
        }

        // An empty table still gets its column names, so every export has the same files.
        if ($header === null) {
            $columns = array_values(array_diff($this->columnsOf($name, $query), $hidden));
            $this->writeRow($handle, $extra !== null ? [...$columns, 'file_in_zip'] : $columns);
        }

        fclose($handle);
        $zip->addFile($csvPath, "data/{$name}.csv");
    }

    /** @return list<string> */
    private function columnsOf(string $name, Builder $query): array
    {
        if ($name === 'members') {
            return ['id', 'user_id', 'name', 'email', 'role', 'joined_at', 'two_factor_enabled'];
        }

        return DB::getSchemaBuilder()->getColumnListing($query->from);
    }

    /** @param  resource  $handle */
    private function writeRow($handle, array $values): void
    {
        // RFC 4180 CSV: fields in "quotes", a quote inside a field doubled. No backslash escaping.
        fputcsv($handle, $values, ',', '"', '');
    }

    /**
     * One CSV cell. A cell starting with = + - @ is a *formula* to Excel and Google
     * Sheets, so a contact named "=HYPERLINK(…)" could run when the owner opens the
     * file ("CSV injection"). A leading apostrophe makes the spreadsheet show it as text.
     */
    private function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        $text = (string) $value;
        if (! is_numeric($text) && preg_match('/^[=+\-@\t\r]/', $text) === 1) {
            return "'".$text;
        }

        return $text;
    }

    /**
     * Where each document version goes inside the ZIP:
     * files/<matter reference>/<document id>-v<version>-<original name>.
     *
     * @return array<int, string> version id => path in the ZIP
     */
    private function fileNames(int $firmId): array
    {
        return DB::table('document_versions')
            ->join('documents', 'documents.id', '=', 'document_versions.document_id')
            ->join('matters', 'matters.id', '=', 'documents.matter_id')
            ->where('document_versions.firm_id', $firmId)
            ->get(['document_versions.id', 'document_versions.version', 'document_versions.original_name', 'documents.id as document_id', 'matters.reference'])
            ->mapWithKeys(fn (object $row) => [
                $row->id => sprintf('files/%s/%d-v%d-%s', $row->reference, $row->document_id, $row->version, self::safeFileName($row->original_name)),
            ])
            ->all();
    }

    private function addDocumentFiles(ZipArchive $zip, string $workDir, int $firmId): int
    {
        $names = $this->fileNames($firmId);
        $count = 0;
        File::ensureDirectoryExists("{$workDir}/files");

        foreach (DB::table('document_versions')->where('firm_id', $firmId)->lazyById(self::CHUNK) as $version) {
            // Copied to a local temporary file first: the documents may live in R2, not on this server.
            $local = "{$workDir}/files/{$version->id}";
            $source = Storage::disk($version->disk)->readStream($version->path);
            if ($source === null) {
                continue; // missing in storage; the CSV row still records it existed
            }
            $target = fopen($local, 'wb');
            stream_copy_to_stream($source, $target);
            fclose($target);
            fclose($source);

            $zip->addFile($local, $names[$version->id]);
            $count++;
        }

        return $count;
    }

    /** Keeps letters, digits, dots, dashes, underscores and spaces; never a "../" that escapes the folder. */
    public static function safeFileName(string $name): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._ -]+/', '_', basename(str_replace('\\', '/', $name))) ?? 'file';
        $clean = ltrim($clean, '.');

        return Str::limit($clean === '' ? 'file' : $clean, 120, '');
    }

    private function readme(DataExport $export): string
    {
        $created = now()->toIso8601String();

        return <<<TXT
        Alison Burgess — full data export
        Created: {$created} (export #{$export->id})

        data/      One CSV file per kind of record. Every row of your firm, including
                   archived, closed, voided and deleted ones (see the *_at columns).
                   Open them in Excel, Numbers or Google Sheets.
        files/     Every version of every document, grouped by matter reference.
                   document_versions.csv says which file is which (file_in_zip)
                   and holds each file's SHA-256 fingerprint, so you can prove
                   a file is unchanged.

        How to read the columns
        - Money is in cents: amount_cents 12500 means \$125.00.
        - Dates like due_on are calendar dates. Times (*_at) are in UTC.
        - id / *_id columns link the files together: tasks.matter_id = matters.id.
        - A cell that starts with ' had a = + - or @ in front; the apostrophe stops
          spreadsheets running it as a formula.

        Not included, on purpose: passwords, two-factor secrets, Gmail access tokens
        and invitation links.

        This file contains confidential client information. Keep it somewhere safe,
        and delete copies you no longer need.
        TXT;
    }
}
