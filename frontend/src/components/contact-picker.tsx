"use client";

import { Building2, User, X } from "lucide-react";
import Link from "next/link";
import { useEffect, useId, useState } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import type { Contact, Paginated } from "@/lib/types";

type Picked = Pick<Contact, "id" | "display_name" | "type" | "email">;

type Props = {
  label: string;
  value: Picked | null;
  onChange: (contact: Picked | null) => void;
  error?: string[];
};

/** Search-as-you-type picker over the firm's contacts. */
export function ContactPicker({ label, value, onChange, error }: Props) {
  const id = useId();
  const [query, setQuery] = useState("");
  const [results, setResults] = useState<Picked[]>([]);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    const term = query.trim();
    if (term.length < 2) return; // results are cleared in onChange, not here (no setState in effects)

    const controller = new AbortController();
    // Debounce: wait until typing pauses before calling the API.
    const timer = setTimeout(async () => {
      setLoading(true);
      try {
        const res = await fetch(`/backend/api/contacts?${new URLSearchParams({ q: term })}`, {
          headers: { Accept: "application/json" },
          signal: controller.signal,
        });
        const body = (await res.json()) as Paginated<Contact>;
        setResults(body.data.slice(0, 8));
      } catch {
        // Aborted because a newer search started (or the network failed): ignore.
      } finally {
        if (!controller.signal.aborted) setLoading(false);
      }
    }, 250);

    // Runs when `query` changes again: cancel the timer and any in-flight request,
    // so an old, slow response can never overwrite a newer one.
    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [query]);

  if (value) {
    return (
      <div className="grid gap-1.5">
        <span className="text-sm font-medium">{label}</span>
        <div className="flex h-9 items-center justify-between gap-2 rounded-lg border bg-muted/40 px-2.5 text-sm">
          <span className="flex min-w-0 items-center gap-2">
            {value.type === "person" ? <User className="size-4 shrink-0" aria-hidden /> : <Building2 className="size-4 shrink-0" aria-hidden />}
            <span className="truncate">{value.display_name}</span>
          </span>
          <Button type="button" variant="ghost" size="icon-xs" aria-label={`Clear ${label.toLowerCase()}`} onClick={() => onChange(null)}>
            <X />
          </Button>
        </div>
      </div>
    );
  }

  return (
    <div className="relative grid gap-1.5">
      <label htmlFor={id} className="text-sm font-medium">
        {label}
      </label>
      <Input
        id={id}
        type="search"
        value={query}
        onChange={(event) => {
          setQuery(event.target.value);
          if (event.target.value.trim().length < 2) setResults([]);
        }}
        placeholder="Type at least 2 letters of a name…"
        autoComplete="off"
        aria-invalid={error ? true : undefined}
        aria-describedby={error ? `${id}-error` : undefined}
        className="h-9"
      />
      {error && (
        <p id={`${id}-error`} className="text-sm text-destructive">
          {error[0]}
        </p>
      )}
      {query.trim().length >= 2 && (
        <div className="rounded-lg border bg-popover p-1 shadow-sm">
          {loading && results.length === 0 ? (
            <p className="px-2 py-1.5 text-sm text-muted-foreground">Searching…</p>
          ) : results.length === 0 ? (
            <p className="px-2 py-1.5 text-sm text-muted-foreground">
              No contacts match. <Link href="/contacts/new" target="_blank" className="underline">Add a contact</Link> first.
            </p>
          ) : (
            <ul aria-label={`${label} suggestions`}>
              {results.map((contact) => (
                <li key={contact.id}>
                  <button
                    type="button"
                    onClick={() => {
                      onChange(contact);
                      setQuery("");
                    }}
                    className="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm hover:bg-muted focus-visible:bg-muted focus-visible:outline-none"
                  >
                    {contact.type === "person" ? <User className="size-4 text-muted-foreground" aria-hidden /> : <Building2 className="size-4 text-muted-foreground" aria-hidden />}
                    <span className="truncate">{contact.display_name}</span>
                    {contact.email && <span className="ml-auto truncate text-xs text-muted-foreground">{contact.email}</span>}
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </div>
  );
}
