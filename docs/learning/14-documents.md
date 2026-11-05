# Lesson 14 — Documents (M4, part 1)

## The law behind it, in plain English

*(Simplified for understanding. It's not legal advice.)*

**The case file.** Every matter has a **file**: the papers that tell its story. That includes the **petition** (the formal request that starts a court case), the **medical certificate** (a clinician's written opinion about the person's condition), letters to and from the court, the signed **engagement letter** (the contract between lawyer and client), and the final **decree** (the judge's written decision). Lawyers used to keep these in a folder per client, then on a shared drive. Our design partner went back to folders after a pipeline tool was too complicated. The Documents panel is that folder, sitting next to the deadlines and hearings it relates to.

**Why a medical certificate matters so much.** In commitment and guardianship cases the clinician's report is often the main evidence. In a guardianship case the court won't appoint a guardian without a recent medical certificate. In a commitment case the hospital's doctors are the ones saying the person must stay. The respondent's lawyer (that's us) reads it line by line, looking for gaps: how old is it, did the doctor actually examine the person, does it match the hospital record? So the lawyer needs **the exact version that was filed**, not a later draft. That's why replacing a file never overwrites it. The old one stays as an earlier version.

**Confidentiality.** Lawyers have a professional duty to keep client information confidential, and to make *reasonable efforts* to stop anyone else getting at it. In Massachusetts that duty is Rule 1.6 of the Rules of Professional Conduct. A medical certificate about someone's mental health is about as sensitive as data gets. So files are never public, links expire after 5 minutes, and every time someone asks to download a file, the audit log records who and when.

**Keeping records.** A closed matter is not thrown away. Lawyers keep closed files for years, often six or more, and some for much longer. That's why documents are **archived** (hidden but kept), not deleted, and why you can still add documents to a closed matter: the final decree or a signed will often arrives after the work is done.

**Original wills.** For a will, *the original signed paper* is what counts. When someone dies, the probate court usually wants the original, and a photocopy may not be accepted without extra proceedings. Many estate-planning lawyers keep clients' original wills in a fireproof safe or vault and must be able to find them decades later. A scan in our system is the *copy*. Recording where the *original* is kept is your turn (below).

---

## What we built
- **Upload files to a matter**: PDF, Word (.docx) and photos, up to 50 MB each, several at once, with a progress bar.
- **Folders**: type any folder name or pick a suggestion ("Court filings", "Medical", …). The list groups documents by folder.
- **Version history**: "Upload new version" keeps every earlier file, downloadable under "Earlier versions".
- **Rename or move**, and **archive** (hidden from the matter, kept with its files). Everything is audit-logged.
- **Downloads only through short-lived signed links**: the API hands out a link that works for 5 minutes, and only for that one file.
- API: `GET/POST /api/matters/{id}/documents`, `PUT /api/documents/{id}`, `POST /api/documents/{id}/versions`, `POST /api/documents/{id}/archive`, `POST /api/document-versions/{id}/link`, and the signed `GET /api/document-versions/{id}/download`.

## Concepts

### Files go in storage, facts about them go in the database
A database is good at small, structured facts ("version 2, uploaded by Jamie, 1.2 MB") and bad at holding 50 MB blobs. So the **bytes** go to file storage (a folder on your machine now, an S3 bucket in production) and the **database row** records where they are plus everything we know about them. The `documents` table is the *thing* ("Medical certificate"). `document_versions` holds one row per *file* uploaded for it.

### We choose the file's name, not the uploader
A file is stored as `firm-1/matter-5/a8Fk…Q2.pdf`, a random name. The name on the uploader's computer is kept as data (`original_name`) and used only when downloading. If we used the uploader's name as the storage path, a name like `../../config/app.php` could try to write outside the folder (a **path traversal** attack), and two files called `scan.pdf` would overwrite each other.

### Check what a file *is*, not what it's called
Anyone can rename `evil.html` to `petition.pdf`. Laravel's `File::types([...])` rule reads the first bytes of the file (its **magic bytes**: every PDF starts with `%PDF`, every PNG with `\x89PNG`) to decide the real type. `test_the_type_is_checked_from_the_contents_not_the_name` uploads a web page named `petition.pdf` and expects a rejection. On download we also send:
- `Content-Disposition: attachment`: the browser saves the file instead of opening it inside our site.
- `X-Content-Type-Options: nosniff`: the browser must trust our `Content-Type` and not guess.

Together, a file can't be turned into a page that runs JavaScript on our domain.

**A testing trap I hit:** Laravel's `UploadedFile::fake()` makes fake files whose type is decided by the *file name*, so the content check never runs, and my first version of that test passed for the wrong reason. The test now writes a real temporary file. Small real files live in `backend/tests/fixtures/`.

### Signed links
A **signed URL** is a link with an expiry time and a **signature**: a code computed from the URL and the app's secret key (`APP_KEY`, using HMAC, a standard way to "sign" data with a secret).

```
/api/document-versions/7/download?expires=1793442708&signature=a00e6e9f…
```

Change the `7` to `8`, or push `expires` later, and the signature no longer matches, so Laravel's `signed` middleware answers 403. Nobody can compute a new signature without the secret key. This is why the download route needs no login: **the link itself is the permission**, and only a logged-in member of the right firm can get one. It's the same idea as the S3 "presigned URLs" the PRD mentions. We made it **relative** (no `http://localhost:8000` in it) because the browser reaches Laravel through the frontend's `/backend` proxy, so the host is different.

Since the download route has no logged-in user, the firm scope would hide every row (it fails closed, lesson 01). `DocumentDownloadController` switches the scope off for that one lookup, which is safe only because the signature already proves we issued that link.

### Two systems can't share a transaction
Saving an upload touches **storage** (write the file) and the **database** (insert the rows). A database transaction can roll back rows, but it can't un-write a file. So `withStoredFile()` writes the file first, runs the database work in a transaction, and **deletes the file if the database part fails**. Otherwise you'd get **orphans**: files nobody can see that still cost money and still hold client data. Undoing step 1 because step 2 failed is called a **compensating action**.

### Versions are append-only
A version row is never edited. "Replace the file" means "add version N+1". Like the audit log, this makes history trustworthy: version 1 is exactly the bytes uploaded on Oct 31. We also store each file's **SHA-256 fingerprint** (a 64-character code computed from the contents; change one byte and it changes completely). Later we can prove a file hasn't changed since upload, or spot the same file uploaded twice.

Two people uploading a new version at the same moment could both compute "version 3". The controller **locks** the document row first, so the second upload waits (same trick as matter numbers in lesson 07), and a unique index on `(document_id, version)` is the safety net.

### Upload limits stack up (the bug I hit)
A request passes through several layers, and **each one has its own size limit**. The smallest one wins:

| Layer | Default | Now |
|---|---|---|
| Browser check (`MAX_UPLOAD_BYTES`) | — | 50 MB, a friendly message before uploading anything |
| Next.js `/backend` proxy (`proxyClientMaxBodySize`) | **10 MB** | 55 MB (`next.config.ts`) |
| PHP `post_max_size` / `upload_max_filesize` | **8 MB / 2 MB** | 55 MB / 50 MB (`backend/php/uploads.ini`) |
| Laravel validation | — | 50 MB, the real rule |

All the backend tests passed, but in the real app a 30 MB upload hung for 30 seconds and failed. Sending the same file straight to Laravel worked in 2 seconds, so the problem was the proxy in between. Testing 9 MB (fine) and 11 MB (hangs) pinned it to the Next.js 10 MB default: the proxy cut the body off at 10 MB, and Laravel kept waiting for the rest. Tests call Laravel directly and skip the proxy, which is why only a real end-to-end try found it.

PHP's limits can't be changed by the app at runtime, so `composer serve` starts the dev server with `PHP_INI_SCAN_DIR` pointing at `backend/php/`, which makes PHP read our extra `uploads.ini`. **Use `composer serve` instead of `php artisan serve` from now on** (README updated).

### Upload progress needs XMLHttpRequest
`fetch()` can't report how much of the body has been *sent*, so a 50 MB upload would just sit there. The older `XMLHttpRequest` has `xhr.upload.onprogress`, so `upload()` in `client-api.ts` uses it. It shares the error handling (`toResult`) with `send()`, so both functions show the same messages.

### Encryption at rest
"Encrypted at rest" means the bytes on disk are encrypted, so a stolen disk or a leaked backup is unreadable without the key. In production the `documents` disk switches to S3 with `ServerSideEncryption: AES256`: the bucket encrypts each file as it's written and decrypts it for us on read. Locally, files sit unencrypted in `storage/app/private/documents/` (gitignored), which is fine because dev data is fictional. *In transit* (TLS/HTTPS) is the other half, and is a deploy setting.

## 🔦 Syntax spotlight: `Storage::disk()` and `$file->store()`

**What it is.** Laravel's file-storage layer. The same code saves files to a folder on your laptop or to an S3 bucket in production. Only the config changes.

```php
// app/Http/Controllers/DocumentController.php
'path' => $file->store("firm-{$matter->firm_id}/matter-{$matter->id}", self::DISK),   // save the upload
Storage::disk(self::DISK)->delete($stored['path']);                                    // undo if the DB failed
```

**How it works.**
- A **disk** is a named storage location defined in `config/filesystems.php`. Ours is called `documents`: a local folder in development, an encrypted S3 bucket in production.
- `$file->store($folder, $disk)` saves an uploaded file under a **random file name** in that folder and returns the path (`firm-1/matter-5/a8Fk…Q2.pdf`). That random name is the path-traversal protection described above.
- `Storage::disk('documents')` gives you that disk, ready to use.

**Common methods:**
| Call | Does |
|---|---|
| `->put($path, $contents)` | write a file |
| `->get($path)` | read it |
| `->exists($path)` | is it there? |
| `->delete($path)` | remove it |
| `->download($path, $name)` | an HTTP response that downloads it under `$name` |
| `->temporaryUrl($path, now()->addMinutes(5))` | a time-limited link straight to the file (built for S3; we sign our own API link instead, see above) |

**In tests:** `Storage::fake('documents')` swaps the disk for a throwaway folder, so tests never touch real files. Then `Storage::disk('documents')->assertExists($path)` checks the result.

## Before this ships (deploy checklist)
- Install `league/flysystem-aws-s3-v3`, create a **private** bucket (block all public access), set `DOCUMENTS_DRIVER=s3` and the AWS keys. Add a test that a file in the bucket is not readable without a signed link.
- Raise PHP's `upload_max_filesize`/`post_max_size` (and the web server's body limit, e.g. nginx `client_max_body_size`) on the production server.
- **Check the frontend host's request-body limit for the `/backend` rewrite.** Serverless platforms often cap request bodies at a few MB. If it's lower than 50 MB, uploads should go straight from the browser to S3 with a presigned *upload* URL, and the API then records the result.
- Back up the bucket (versioning or replication), not just the database. A restored database pointing at missing files is useless.

## Not in this part (possible follow-ups)
- **Tags** (the PRD says "folders/tags"; we did folders, one per document).
- Previewing PDFs and images in the page instead of downloading.
- Unarchiving, plus a list of archived documents for the Owner.
- Search by document name (F9), Gmail attachments saved to Documents (F8), virus scanning of uploads.

## Your turn: "Original held at" 📝

**Goal (PRD F5):** a document can record where the *original paper* is kept, e.g. *"Vault, drawer 3"*, for signed wills.

Build it on a new branch (`feature/original-held-at`) and open a PR for me to review.

1. **Migration**: a *new* migration that adds a nullable `original_held_at` string (max 255) to `documents`. Don't edit the existing migration. It has already run on every machine (and, later, in production), so a change there would never run again anywhere.
2. **Backend**: make it fillable on `Document`, accept it in `DocumentController::update` (`sometimes`, `nullable`, `string`, `max:255`), and return it from `DocumentResource`. Look at how `folder` works: the audit before/after comes for free from the existing code. Should it be settable at upload time too? Your call. Explain it in the PR.
3. **Frontend**: add the field to `MatterDocument` in `types.ts`, a text input in `EditForm`, and show it on the row when set (e.g. `Original: Vault, drawer 3`) so it stands out.
4. **Tests** in `DocumentTest`:
   - setting it returns it, and the audit log has `before: null` → `after: "Vault, drawer 3"`;
   - clearing it (sending `null`) works;
   - 256 characters is a validation error;
   - an archived document can't be changed (already true, just check it still is).

Run `php artisan test --compact tests/Feature/DocumentTest.php`, `pnpm typecheck` and `pnpm lint` before pushing.

## Interview questions
- *Where do you store uploaded files, and why not in the database?* — Object storage for the bytes, a database row for the metadata. Databases are slow and expensive for large blobs, and backups balloon.
- *How do you stop someone uploading a malicious file?* — Allow-list types by content (magic bytes), never trust the name or the browser's `Content-Type`, store under random names, serve as `attachment` with `nosniff`, keep the files on a separate domain or bucket, and (at scale) virus-scan.
- *What is a signed URL?* — A URL with an expiry and an HMAC signature over its contents. The server can verify it without a database lookup or a session, and any edit invalidates it.
- *A request writes a file and inserts a row. What can go wrong?* — One can succeed while the other fails. Use a compensating action (delete the file if the insert fails) or a cleanup job for orphans.
- *Upload works in tests but fails at 11 MB in the browser. Where do you look?* — Every layer between the browser and the app: proxies, load balancers, web server, PHP, framework. Each has its own limit, and the smallest wins.
