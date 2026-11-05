"use client";

import { FileText, Lock, Upload } from "lucide-react";
import { useId, useRef, useState, type FormEvent } from "react";
import { confirmDialog } from "@/components/confirm-dialog";
import { FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { send, upload } from "@/lib/client-api";
import { ACCEPT, MAX_UPLOAD_BYTES, SUGGESTED_FOLDERS, byFolder, fileKind, formatBytes } from "@/lib/documents";
import type { DocumentVersion, MatterDocument } from "@/lib/types";

type Props = { matterId: number; initial: MatterDocument[]; folders: string[] };

const timeFormat = new Intl.DateTimeFormat("en-US", { dateStyle: "medium", timeStyle: "short", timeZone: "America/New_York" });

/** Asks the API for a short-lived signed link, then lets the browser download it. */
async function download(version: DocumentVersion): Promise<string | null> {
  const result = await send<{ url: string }>("POST", `/api/document-versions/${version.id}/link`);
  if (!result.ok) return result.message;
  // A temporary link click: the server answers "attachment", so the browser saves the file and stays on this page.
  const link = window.document.createElement("a");
  link.href = `/backend${result.data.url}`;
  link.click();
  return null;
}

function tooBig(file: File): string | null {
  return file.size > MAX_UPLOAD_BYTES ? `“${file.name}” is ${formatBytes(file.size)}. The limit is ${formatBytes(MAX_UPLOAD_BYTES)}.` : null;
}

export function DocumentsPanel({ matterId, initial, folders: initialFolders }: Props) {
  const [documents, setDocuments] = useState(initial);
  const folders = [...new Set([...initialFolders, ...documents.map((d) => d.folder).filter((f) => f !== null), ...SUGGESTED_FOLDERS])];
  const listId = useId();

  function replace(updated: MatterDocument) {
    setDocuments((current) => (updated.archived ? current.filter((d) => d.id !== updated.id) : current.map((d) => (d.id === updated.id ? updated : d))));
  }

  return (
    <div className="space-y-4 text-sm">
      <datalist id={listId}>
        {folders.map((folder) => (
          <option key={folder} value={folder} />
        ))}
      </datalist>

      {documents.length === 0 && <p className="text-muted-foreground">No documents yet.</p>}
      {byFolder(documents).map(({ folder, documents: inFolder }) => (
        <section key={folder ?? ""} className="space-y-2">
          <h3 className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{folder ?? "No folder"}</h3>
          <ul className="space-y-3">
            {inFolder.map((document) => (
              <DocumentRow key={document.id} document={document} folderListId={listId} onChange={replace} />
            ))}
          </ul>
        </section>
      ))}

      <UploadForm matterId={matterId} folderListId={listId} onUploaded={(created) => setDocuments((current) => [...current, created])} />
    </div>
  );
}

function UploadForm({ matterId, folderListId, onUploaded }: { matterId: number; folderListId: string; onUploaded: (document: MatterDocument) => void }) {
  const [status, setStatus] = useState<string | null>(null);
  const [progress, setProgress] = useState(0);
  const [error, setError] = useState<string | null>(null);
  const [fileError, setFileError] = useState<string[] | undefined>();
  const formRef = useRef<HTMLFormElement>(null);

  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = e.currentTarget;
    const files = [...((form.elements.namedItem("file") as HTMLInputElement).files ?? [])];
    const folder = (form.elements.namedItem("folder") as HTMLInputElement).value.trim();
    setError(null);
    setFileError(undefined);

    if (files.length === 0) return setFileError(["Choose at least one file."]);
    const big = files.map(tooBig).find(Boolean);
    if (big) return setFileError([big]);

    // One request per file, so one bad file doesn't lose the others.
    for (const [index, file] of files.entries()) {
      setStatus(files.length > 1 ? `Uploading ${index + 1} of ${files.length}…` : "Uploading…");
      setProgress(0);
      const body = new FormData();
      body.append("file", file);
      if (folder) body.append("folder", folder);
      const result = await upload<{ data: MatterDocument }>(`/api/matters/${matterId}/documents`, body, setProgress);
      if (!result.ok) {
        setStatus(null);
        const message = result.errors.file?.[0] ?? result.message;
        return setError(`“${file.name}” wasn’t uploaded: ${message}`);
      }
      onUploaded(result.data.data);
    }
    setStatus(null);
    formRef.current?.reset();
  }

  const uploading = status !== null;

  return (
    <form ref={formRef} onSubmit={submit} className="space-y-3 rounded-md border p-3">
      <FormError message={error} />
      <div className="grid gap-3 sm:grid-cols-2">
        <div className="grid gap-1.5">
          <Label htmlFor={`file-${matterId}`}>Files</Label>
          <Input
            id={`file-${matterId}`}
            name="file"
            type="file"
            multiple
            accept={ACCEPT}
            disabled={uploading}
            aria-invalid={fileError ? true : undefined}
            aria-describedby={`file-${matterId}-help`}
            className="h-9 file:mr-3"
          />
        </div>
        <div className="grid gap-1.5">
          <Label htmlFor={`folder-${matterId}`}>Folder (optional)</Label>
          <Input id={`folder-${matterId}`} name="folder" list={folderListId} maxLength={80} disabled={uploading} placeholder="e.g. Medical" className="h-9" />
        </div>
      </div>
      <p id={`file-${matterId}-help`} className={fileError ? "text-destructive" : "text-xs text-muted-foreground"}>
        {fileError?.[0] ?? "PDF, Word (.docx) or photos, up to 50 MB each."}
      </p>
      {uploading && (
        <div className="space-y-1" role="status">
          <p className="text-xs text-muted-foreground">{status}</p>
          <div className="h-1.5 overflow-hidden rounded-full bg-muted">
            <div className="h-full bg-primary transition-[width]" style={{ width: `${Math.round(progress * 100)}%` }} />
          </div>
        </div>
      )}
      <Button type="submit" disabled={uploading} className="h-9">
        {uploading ? <Spinner /> : <Upload />}
        {uploading ? "Uploading…" : "Upload"}
      </Button>
    </form>
  );
}

function DocumentRow({ document, folderListId, onChange }: { document: MatterDocument; folderListId: string; onChange: (document: MatterDocument) => void }) {
  const [editing, setEditing] = useState(false);
  const [pending, setPending] = useState<string | null>(null);
  const [progress, setProgress] = useState(0);
  const [error, setError] = useState<string | null>(null);
  const replaceInput = useRef<HTMLInputElement>(null);
  const [current, ...older] = document.versions;

  async function run(label: string, action: () => Promise<string | null>) {
    setPending(label);
    setError(null);
    const message = await action();
    setPending(null);
    setError(message);
  }

  async function replaceFile(file: File) {
    const big = tooBig(file);
    if (big) return setError(big);
    await run("Uploading…", async () => {
      setProgress(0);
      const body = new FormData();
      body.append("file", file);
      const result = await upload<{ data: MatterDocument }>(`/api/documents/${document.id}/versions`, body, setProgress);
      if (!result.ok) return result.errors.file?.[0] ?? result.message;
      onChange(result.data.data);
      return null;
    });
  }

  async function archive() {
    if (!(await confirmDialog({ title: `Archive “${document.name}”?`, description: "It disappears from this matter but is kept, with all its versions.", confirmLabel: "Archive" }))) return;
    await run("Archiving…", async () => {
      const result = await send<{ data: MatterDocument }>("POST", `/api/documents/${document.id}/archive`);
      if (!result.ok) return result.message;
      onChange(result.data.data);
      return null;
    });
  }

  if (editing) {
    return (
      <li>
        <EditForm
          document={document}
          folderListId={folderListId}
          onDone={(updated) => {
            if (updated) onChange(updated);
            setEditing(false);
          }}
        />
      </li>
    );
  }

  return (
    <li className="space-y-1">
      <FormError message={error} />
      <p className="flex items-start gap-2 font-medium">
        <FileText className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden />
        <button type="button" className="text-left underline-offset-4 hover:underline" onClick={() => void run("Preparing…", () => download(current))} disabled={pending !== null}>
          {document.name}
        </button>
      </p>
      <p className="pl-6 text-xs text-muted-foreground">
        {fileKind(current.mime_type)} · {formatBytes(current.size)}
        {current.version > 1 && ` · version ${current.version}`} · {current.uploaded_by ?? "Someone"}, {timeFormat.format(new Date(current.uploaded_at))}
      </p>
      {document.original_held_at && (
        <p className="ml-6 inline-flex items-center gap-1 rounded-md bg-amber-50 px-2 py-0.5 text-xs text-amber-900 dark:bg-amber-950 dark:text-amber-200">
          <Lock className="size-3" aria-hidden />
          Original: {document.original_held_at}
        </p>
      )}
      {pending === "Uploading…" && (
        <div className="ml-6 h-1.5 overflow-hidden rounded-full bg-muted" role="status" aria-label="Uploading the new version">
          <div className="h-full bg-primary transition-[width]" style={{ width: `${Math.round(progress * 100)}%` }} />
        </div>
      )}
      <div className="flex flex-wrap gap-x-3 gap-y-1 pl-6 text-xs">
        {pending ? (
          <span className="text-muted-foreground">{pending}</span>
        ) : (
          <>
            <button type="button" className="underline-offset-4 hover:underline" onClick={() => void run("Preparing…", () => download(current))}>
              Download
            </button>
            <button type="button" className="underline-offset-4 hover:underline" onClick={() => replaceInput.current?.click()}>
              Upload new version
            </button>
            <button type="button" className="underline-offset-4 hover:underline" onClick={() => setEditing(true)}>
              Rename or move
            </button>
            <button type="button" className="text-destructive underline-offset-4 hover:underline" onClick={() => void archive()}>
              Archive
            </button>
          </>
        )}
        <input
          ref={replaceInput}
          type="file"
          accept={ACCEPT}
          className="hidden"
          aria-label={`New version of ${document.name}`}
          onChange={(e) => {
            const file = e.target.files?.[0];
            e.target.value = ""; // so choosing the same file again still triggers a change
            if (file) void replaceFile(file);
          }}
        />
      </div>
      {older.length > 0 && (
        <details className="pl-6">
          <summary className="cursor-pointer text-xs text-muted-foreground hover:text-foreground">Earlier versions ({older.length})</summary>
          <ul className="mt-1 space-y-1 text-xs">
            {older.map((version) => (
              <li key={version.id}>
                <button type="button" className="underline-offset-4 hover:underline" onClick={() => void run("Preparing…", () => download(version))} disabled={pending !== null}>
                  Version {version.version}: {version.original_name}
                </button>
                <span className="text-muted-foreground">
                  {" "}
                  · {formatBytes(version.size)} · {version.uploaded_by ?? "Someone"}, {timeFormat.format(new Date(version.uploaded_at))}
                </span>
              </li>
            ))}
          </ul>
        </details>
      )}
    </li>
  );
}

function EditForm({ document, folderListId, onDone }: { document: MatterDocument; folderListId: string; onDone: (document: MatterDocument | null) => void }) {
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const fields = Object.fromEntries(new FormData(e.currentTarget)) as Record<string, string>;
    setPending(true);
    setMessage(null);
    setErrors({});
    const result = await send<{ data: MatterDocument }>("PUT", `/api/documents/${document.id}`, {
      name: fields.name,
      folder: fields.folder.trim() || null,
      original_held_at: fields.original_held_at.trim() || null,
    });
    setPending(false);
    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }
    onDone(result.data.data);
  }

  return (
    <form onSubmit={submit} className="space-y-3 rounded-md border p-3">
      <FormError message={message} />
      <div className="grid gap-3 sm:grid-cols-2">
        <div className="grid gap-1.5">
          <Label htmlFor={`doc-name-${document.id}`}>Name</Label>
          <Input id={`doc-name-${document.id}`} name="name" defaultValue={document.name} required maxLength={200} aria-invalid={errors.name ? true : undefined} className="h-9" />
          {errors.name && <p className="text-sm text-destructive">{errors.name[0]}</p>}
        </div>
        <div className="grid gap-1.5">
          <Label htmlFor={`doc-folder-${document.id}`}>Folder</Label>
          <Input id={`doc-folder-${document.id}`} name="folder" defaultValue={document.folder ?? ""} list={folderListId} maxLength={80} placeholder="No folder" className="h-9" />
          {errors.folder && <p className="text-sm text-destructive">{errors.folder[0]}</p>}
        </div>
      </div>
      <div className="grid gap-1.5">
        <Label htmlFor={`doc-original-${document.id}`}>Original held at (optional)</Label>
        <Input
          id={`doc-original-${document.id}`}
          name="original_held_at"
          defaultValue={document.original_held_at ?? ""}
          maxLength={255}
          placeholder="Vault 2, drawer 1"
          aria-describedby={`doc-original-${document.id}-help`}
          className="h-9"
        />
        <p id={`doc-original-${document.id}-help`} className="text-xs text-muted-foreground">
          Where the signed paper is kept, e.g. for an original will.
        </p>
        {errors.original_held_at && <p className="text-sm text-destructive">{errors.original_held_at[0]}</p>}
      </div>
      <div className="flex gap-2">
        <Button type="submit" disabled={pending} className="h-9">
          {pending && <Spinner />}
          {pending ? "Saving…" : "Save"}
        </Button>
        <Button type="button" variant="ghost" className="h-9" onClick={() => onDone(null)}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
