"use client";

import { X } from "lucide-react";
import { useEffect, useId, useState, type KeyboardEvent } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import type { Matter, Paginated } from "@/lib/types";

export type PickedMatter = Pick<Matter, "id" | "reference" | "title" | "payer_type">;

type Props = { value: PickedMatter | null; onChange: (matter: PickedMatter | null) => void; error?: string[]; autoFocus?: boolean };

/**
 * Search-as-you-type over the firm's matters (open and closed), by title, reference, docket or client.
 * A combobox: ↑/↓ move through the suggestions, Enter picks one, Escape closes the list.
 */
export function MatterPicker({ value, onChange, error, autoFocus }: Props) {
  const id = useId();
  const [query, setQuery] = useState("");
  const [results, setResults] = useState<PickedMatter[]>([]);
  const [loading, setLoading] = useState(false);
  const [active, setActive] = useState(-1);
  const [dismissed, setDismissed] = useState(false);

  useEffect(() => {
    const term = query.trim();
    if (term.length < 2) return;

    const controller = new AbortController();
    const timer = setTimeout(async () => {
      setLoading(true);
      try {
        const res = await fetch(`/backend/api/matters?${new URLSearchParams({ q: term, status: "all" })}`, {
          headers: { Accept: "application/json" },
          signal: controller.signal,
        });
        const body = (await res.json()) as Paginated<Matter>;
        setResults(body.data.slice(0, 8));
        setActive(-1);
      } catch {
        // Superseded by a newer search, or offline: ignore.
      } finally {
        if (!controller.signal.aborted) setLoading(false);
      }
    }, 250);

    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [query]);

  const listOpen = query.trim().length >= 2 && !dismissed;
  const listId = `${id}-list`;
  const optionId = (index: number) => `${id}-option-${index}`;

  function pick(matter: PickedMatter) {
    onChange(matter);
    setQuery("");
    setActive(-1);
  }

  function onKeyDown(event: KeyboardEvent<HTMLInputElement>) {
    if (event.key === "ArrowDown" || event.key === "ArrowUp") {
      if (!results.length) return;
      event.preventDefault();
      setDismissed(false);
      const step = event.key === "ArrowDown" ? 1 : -1;
      setActive((current) => (current + step + results.length) % results.length);
    } else if (event.key === "Enter" && listOpen && active >= 0 && results[active]) {
      event.preventDefault(); // pick the matter, don't submit the form
      pick(results[active]);
    } else if (event.key === "Escape" && listOpen) {
      event.stopPropagation(); // close the list, not the panel around it
      setDismissed(true);
      setActive(-1);
    }
  }

  if (value) {
    return (
      <div className="grid gap-1.5">
        <span className="text-sm font-medium">Matter</span>
        <div className="flex h-9 items-center justify-between gap-2 rounded-lg border bg-muted/40 px-2.5 text-sm">
          <span className="truncate">
            <span className="font-mono text-xs text-muted-foreground">{value.reference}</span> {value.title}
          </span>
          <Button type="button" variant="ghost" size="icon-xs" aria-label="Choose a different matter" onClick={() => onChange(null)}>
            <X />
          </Button>
        </div>
      </div>
    );
  }

  return (
    <div className="grid gap-1.5">
      <label htmlFor={id} className="text-sm font-medium">
        Matter
      </label>
      <Input
        id={id}
        type="search"
        role="combobox"
        aria-expanded={listOpen && results.length > 0}
        aria-controls={listId}
        aria-autocomplete="list"
        aria-activedescendant={active >= 0 ? optionId(active) : undefined}
        value={query}
        onKeyDown={onKeyDown}
        onChange={(event) => {
          setQuery(event.target.value);
          setDismissed(false);
          if (event.target.value.trim().length < 2) setResults([]);
        }}
        placeholder="Type a client, title or reference…"
        autoComplete="off"
        autoFocus={autoFocus}
        aria-invalid={error ? true : undefined}
        aria-describedby={error ? `${id}-error` : undefined}
        className="h-9"
      />
      {error && (
        <p id={`${id}-error`} className="text-sm text-destructive">
          {error[0]}
        </p>
      )}
      {listOpen && (
        <div className="rounded-lg border bg-popover p-1 shadow-sm">
          {loading && results.length === 0 ? (
            <p className="px-2 py-1.5 text-sm text-muted-foreground">Searching…</p>
          ) : results.length === 0 ? (
            <p className="px-2 py-1.5 text-sm text-muted-foreground">No matters match.</p>
          ) : (
            <ul id={listId} role="listbox" aria-label="Matter suggestions">
              {results.map((matter, index) => (
                <li
                  key={matter.id}
                  id={optionId(index)}
                  role="option"
                  aria-selected={index === active}
                  // mousedown, not click: picks before the input loses focus
                  onMouseDown={(event) => {
                    event.preventDefault();
                    pick(matter);
                  }}
                  onMouseEnter={() => setActive(index)}
                  className={`flex cursor-pointer items-baseline gap-2 rounded-md px-2 py-1.5 text-sm ${index === active ? "bg-muted" : ""}`}
                >
                  <span className="font-mono text-xs text-muted-foreground">{matter.reference}</span>
                  <span className="truncate">{matter.title}</span>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </div>
  );
}
