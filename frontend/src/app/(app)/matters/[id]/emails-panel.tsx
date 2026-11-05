"use client";

import { Check, ChevronDown, ChevronRight, FileDown, Paperclip, Search, Undo2, X } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { get, send } from "@/lib/client-api";
import { formatBytes } from "@/lib/documents";
import type { EmailAddress, EmailFiling, EmailMessage, GmailSearchResult } from "@/lib/types";

type Props = { matterId: number; initial: EmailFiling[]; gmailConnected: boolean };

const timeFormat = new Intl.DateTimeFormat("en-US", { dateStyle: "medium", timeStyle: "short", timeZone: "America/New_York" });

function names(addresses: EmailAddress[]): string {
  return addresses.map((address) => address.name ?? address.email).join(", ");
}

export function EmailsPanel({ matterId, initial, gmailConnected }: Props) {
  const [filings, setFilings] = useState(initial);
  const suggested = filings.filter((filing) => filing.status === "suggested");
  const filed = filings.filter((filing) => filing.status === "filed");

  function replace(updated: EmailFiling) {
    setFilings((current) => current.map((filing) => (filing.id === updated.id ? updated : filing)).filter((filing) => filing.status !== "dismissed"));
  }

  /** Filed by hand: it may have been a suggestion here already, so replace rather than duplicate. */
  function add(filed: EmailFiling) {
    setFilings((current) => [filed, ...current.filter((filing) => filing.id !== filed.id)]);
  }

  return (
    <div className="space-y-5 text-sm">
      {suggested.length > 0 && (
        <section className="space-y-2">
          <div>
            <h3 className="text-xs font-medium uppercase tracking-wide text-muted-foreground">Suggested from your Gmail</h3>
            <p className="text-xs text-muted-foreground">Only you see these until you file them.</p>
          </div>
          <ul className="space-y-2">
            {suggested.map((filing) => (
              <ThreadRow key={filing.id} filing={filing} onChange={replace} />
            ))}
          </ul>
        </section>
      )}

      <section className="space-y-2">
        {suggested.length > 0 && <h3 className="text-xs font-medium uppercase tracking-wide text-muted-foreground">Filed</h3>}
        {filed.length === 0 ? (
          <p className="text-muted-foreground">
            No emails filed yet.{" "}
            {suggested.length === 0 && (
              <>
                <Link href="/settings/email" className="underline underline-offset-4">
                  Connect your Gmail
                </Link>{" "}
                and emails with this matter’s people will be suggested here.
              </>
            )}
          </p>
        ) : (
          <ul className="space-y-2">
            {filed.map((filing) => (
              <ThreadRow key={filing.id} filing={filing} onChange={replace} />
            ))}
          </ul>
        )}
      </section>

      {gmailConnected && <GmailSearch matterId={matterId} onFiled={add} />}
    </div>
  );
}

/**
 * "File an email by hand": searches the member's own Gmail (with Gmail's own
 * search words, e.g. from:maria), for conversations the automatic matching missed.
 */
function GmailSearch({ matterId, onFiled }: { matterId: number; onFiled: (filing: EmailFiling) => void }) {
  const [results, setResults] = useState<GmailSearchResult[] | null>(null);
  const [pending, setPending] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function search(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const q = (e.currentTarget.elements.namedItem("q") as HTMLInputElement).value.trim();
    if (!q) return;
    setPending("search");
    setError(null);
    const result = await get<{ data: GmailSearchResult[] }>(`/api/matters/${matterId}/emails/search?q=${encodeURIComponent(q)}`);
    setPending(null);
    if (!result.ok) return setError(result.errors.q?.[0] ?? result.message);
    setResults(result.data.data);
  }

  async function file(threadId: string) {
    setPending(threadId);
    setError(null);
    const result = await send<{ data: EmailFiling }>("POST", `/api/matters/${matterId}/emails`, { gmail_thread_id: threadId });
    setPending(null);
    if (!result.ok) return setError(result.message);
    onFiled(result.data.data);
    setResults((current) => current?.map((r) => (r.gmail_thread_id === threadId ? { ...r, filed_on_this_matter: true } : r)) ?? null);
  }

  return (
    <section className="space-y-2 rounded-md border p-3">
      {/* method="post" so the search words never land in the address bar (or server logs) if JavaScript hasn't loaded. */}
      <form method="post" onSubmit={search} className="space-y-1.5">
        <Label htmlFor={`gmail-search-${matterId}`}>Find in your Gmail</Label>
        <div className="flex gap-2">
          <Input
            id={`gmail-search-${matterId}`}
            name="q"
            maxLength={200}
            placeholder="e.g. from:maria or hearing date"
            aria-describedby={`gmail-search-${matterId}-help`}
            className="h-9"
          />
          <Button type="submit" variant="outline" disabled={pending !== null} className="h-9">
            {pending === "search" ? <Spinner /> : <Search />} Search
          </Button>
        </div>
        <p id={`gmail-search-${matterId}-help`} className="text-xs text-muted-foreground">
          For emails the automatic matching missed. Results are only shown to you; nothing is saved until you file it.
        </p>
      </form>
      <FormError message={error} />
      {results?.length === 0 && <p className="text-muted-foreground">Nothing found in your Gmail.</p>}
      {results && results.length > 0 && (
        <ul className="divide-y">
          {results.map((result) => (
            <li key={result.gmail_thread_id} className="flex items-start justify-between gap-3 py-2">
              <div className="min-w-0">
                <p className="font-medium">{result.subject}</p>
                <p className="truncate text-muted-foreground">
                  <span className="text-foreground">{result.from}: </span>
                  {result.snippet}
                </p>
                <p className="text-xs text-muted-foreground">{timeFormat.format(new Date(result.sent_at))}</p>
              </div>
              {result.filed_on_this_matter ? (
                <span className="flex shrink-0 items-center gap-1 text-xs text-muted-foreground">
                  <Check className="size-3.5" aria-hidden /> Filed
                </span>
              ) : (
                <Button size="sm" variant="outline" onClick={() => file(result.gmail_thread_id)} disabled={pending !== null} className="shrink-0">
                  {pending === result.gmail_thread_id ? <Spinner /> : <Check />} File here
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}

function ThreadRow({ filing, onChange }: { filing: EmailFiling; onChange: (filing: EmailFiling) => void }) {
  const [open, setOpen] = useState(false);
  const [messages, setMessages] = useState<EmailMessage[] | null>(null);
  const [pending, setPending] = useState<"read" | "file" | "dismiss" | "unfile" | null>(null);
  const [error, setError] = useState<string | null>(null);
  const { thread } = filing;
  const isSuggestion = filing.status === "suggested";

  async function toggle() {
    if (open) return setOpen(false);
    setOpen(true);
    if (messages) return;
    setPending("read");
    setError(null);
    const result = await get<{ data: EmailFiling }>(`/api/email-filings/${filing.id}`);
    setPending(null);
    if (!result.ok) return setError(result.message);
    setMessages(result.data.data.messages ?? []);
  }

  async function decide(action: "file" | "dismiss" | "unfile") {
    if (action === "unfile" && !window.confirm(`Take “${thread.subject}” off this matter? The emails aren’t deleted, and it won’t be suggested here again.`)) return;
    setPending(action);
    setError(null);
    const result = await send<{ data: EmailFiling }>("POST", `/api/email-filings/${filing.id}/${action}`);
    setPending(null);
    if (!result.ok) return setError(result.message);
    onChange(result.data.data);
  }

  return (
    <li className="rounded-md border">
      <button
        type="button"
        onClick={toggle}
        aria-expanded={open}
        className="flex w-full items-start gap-2 p-3 text-left hover:bg-muted/50"
      >
        {open ? <ChevronDown className="mt-0.5 size-4 shrink-0" aria-hidden /> : <ChevronRight className="mt-0.5 size-4 shrink-0" aria-hidden />}
        <span className="min-w-0 flex-1 space-y-0.5">
          <span className="flex flex-wrap items-baseline justify-between gap-x-3">
            <span className="font-medium">{thread.subject}</span>
            <span className="text-xs text-muted-foreground">{timeFormat.format(new Date(thread.last_message_at))}</span>
          </span>
          <span className="block truncate text-muted-foreground">
            {thread.from && <span className="text-foreground">{thread.from}: </span>}
            {thread.snippet}
          </span>
          <span className="block text-xs text-muted-foreground">
            {thread.message_count} {thread.message_count === 1 ? "message" : "messages"}
            {!isSuggestion && thread.owner && ` · from ${thread.owner}’s mailbox`}
            {!isSuggestion && filing.decided_by && ` · filed by ${filing.decided_by}`}
          </span>
        </span>
      </button>

      {/* Filed on the wrong matter? Tucked inside the opened conversation, so it isn't clicked by accident. */}
      {open && !isSuggestion && (
        <div className="flex justify-end border-t px-3 py-2">
          <Button size="sm" variant="ghost" onClick={() => decide("unfile")} disabled={pending !== null}>
            {pending === "unfile" ? <Spinner /> : <Undo2 />} Unfile from this matter
          </Button>
        </div>
      )}

      {isSuggestion && (
        <div className="flex flex-wrap gap-2 border-t px-3 py-2">
          <Button size="sm" onClick={() => decide("file")} disabled={pending !== null}>
            {pending === "file" ? <Spinner /> : <Check />} File on this matter
          </Button>
          <Button size="sm" variant="outline" onClick={() => decide("dismiss")} disabled={pending !== null}>
            {pending === "dismiss" ? <Spinner /> : <X />} Not related
          </Button>
        </div>
      )}

      {(open || error) && (
        <div className="space-y-3 border-t p-3">
          <FormError message={error} />
          {pending === "read" && (
            <p className="flex items-center gap-2 text-muted-foreground" role="status">
              <Spinner /> Loading the conversation…
            </p>
          )}
          {open &&
            messages?.map((message) => (
              <article key={message.id} className="space-y-1 border-b pb-3 last:border-b-0 last:pb-0">
                <header className="flex flex-wrap items-baseline justify-between gap-x-3">
                  <p>
                    <span className="font-medium">{message.from_name ?? message.from_email}</span>
                    {message.from_name && <span className="text-muted-foreground"> &lt;{message.from_email}&gt;</span>}
                  </p>
                  <time dateTime={message.sent_at} className="text-xs text-muted-foreground">
                    {timeFormat.format(new Date(message.sent_at))}
                  </time>
                </header>
                {message.to.length > 0 && <p className="text-xs text-muted-foreground">To: {names(message.to)}</p>}
                {message.cc.length > 0 && <p className="text-xs text-muted-foreground">Cc: {names(message.cc)}</p>}
                {/* Plain text, shown as text: React escapes it, so nothing in an email can run as code here. */}
                <p className="whitespace-pre-wrap break-words pt-1">{message.body_text || <em className="text-muted-foreground">(no text)</em>}</p>
                {message.attachments.length > 0 && (
                  <ul className="flex flex-wrap gap-2 pt-1">
                    {message.attachments.map((attachment, index) => (
                      <li key={index} className="flex items-center gap-1 rounded border px-2 py-1 text-xs">
                        <Paperclip className="size-3" aria-hidden /> {attachment.filename}
                        <span className="text-muted-foreground">({formatBytes(attachment.size)})</span>
                        {!isSuggestion && <SaveAttachmentButton filingId={filing.id} messageId={message.id} index={index} filename={attachment.filename} />}
                      </li>
                    ))}
                  </ul>
                )}
              </article>
            ))}
        </div>
      )}
    </li>
  );
}

/** Copies an attachment of a filed email into the matter's Documents (fetched from Gmail on the server). */
function SaveAttachmentButton({ filingId, messageId, index, filename }: { filingId: number; messageId: number; index: number; filename: string }) {
  const router = useRouter();
  const [state, setState] = useState<"idle" | "saving" | "saved">("idle");
  const [error, setError] = useState<string | null>(null);

  async function save() {
    setState("saving");
    setError(null);
    const result = await send("POST", `/api/email-filings/${filingId}/attachments`, { message_id: messageId, index });
    if (!result.ok) {
      setState("idle");
      return setError(result.errors.file?.[0] ?? result.message);
    }
    setState("saved");
    router.refresh(); // so the Documents card shows the new file
  }

  if (state === "saved") {
    return (
      <span className="ml-1 flex items-center gap-1 text-muted-foreground" role="status">
        <Check className="size-3" aria-hidden /> In Documents
      </span>
    );
  }

  return (
    <>
      <Button
        size="sm"
        variant="ghost"
        onClick={save}
        disabled={state === "saving"}
        aria-label={`Save ${filename} to Documents`}
        className="ml-1 h-6 px-1.5 text-xs"
      >
        {state === "saving" ? <Spinner /> : <FileDown />} Save to Documents
      </Button>
      {error && (
        <span role="alert" className="text-destructive">
          {error}
        </span>
      )}
    </>
  );
}
