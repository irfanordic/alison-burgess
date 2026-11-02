"use client";

import { Check, ChevronDown, ChevronRight, Paperclip, X } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Button } from "@/components/ui/button";
import { get, send } from "@/lib/client-api";
import { formatBytes } from "@/lib/documents";
import type { EmailAddress, EmailFiling, EmailMessage } from "@/lib/types";

type Props = { initial: EmailFiling[] };

const timeFormat = new Intl.DateTimeFormat("en-US", { dateStyle: "medium", timeStyle: "short", timeZone: "America/New_York" });

function names(addresses: EmailAddress[]): string {
  return addresses.map((address) => address.name ?? address.email).join(", ");
}

export function EmailsPanel({ initial }: Props) {
  const [filings, setFilings] = useState(initial);
  const suggested = filings.filter((filing) => filing.status === "suggested");
  const filed = filings.filter((filing) => filing.status === "filed");

  function replace(updated: EmailFiling) {
    setFilings((current) => current.map((filing) => (filing.id === updated.id ? updated : filing)).filter((filing) => filing.status !== "dismissed"));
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
    </div>
  );
}

function ThreadRow({ filing, onChange }: { filing: EmailFiling; onChange: (filing: EmailFiling) => void }) {
  const [open, setOpen] = useState(false);
  const [messages, setMessages] = useState<EmailMessage[] | null>(null);
  const [pending, setPending] = useState<"read" | "file" | "dismiss" | null>(null);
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

  async function decide(action: "file" | "dismiss") {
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
