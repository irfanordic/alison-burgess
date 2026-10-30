"use client";

import { Plus, Trash2 } from "lucide-react";
import { useRouter } from "next/navigation";
import { useId, useRef, useState, type FormEvent } from "react";
import { Field, FormError } from "@/components/form";
import { Button } from "@/components/ui/button";
import { send } from "@/lib/client-api";
import type { ConflictCheck } from "@/lib/types";
import { Spinner } from "@/components/loading/spinner";

type Row = { key: number; name: string; email: string };


export function NewCheckForm() {
  const router = useRouter();
  // Unique per form instance and identical on server and client (unlike a module-level counter,
  // which keeps counting across every request the server handles).
  const idPrefix = useId();
  const nextKey = useRef(1);
  // Each row needs a stable `key` so React keeps typed text in the right row when one is removed.
  const [rows, setRows] = useState<Row[]>([{ key: 0, name: "", email: "" }]);

  function addRow() {
    setRows((current) => [...current, { key: nextKey.current++, name: "", email: "" }]);
  }
  const [subject, setSubject] = useState("");
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  function update(key: number, field: "name" | "email", value: string) {
    setRows((current) => current.map((row) => (row.key === key ? { ...row, [field]: value } : row)));
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending(true);
    setMessage(null);
    setErrors({});

    // Skip fully empty rows, but remember each sent party's on-screen row so
    // Laravel's errors ("parties.1.name") land on the right row.
    const sent = rows.map((row, index) => ({ row, index })).filter(({ row }) => row.name.trim() || row.email.trim());
    const parties = sent.map(({ row }) => ({ name: row.name.trim(), email: row.email.trim() || null }));

    const result = await send<{ data: ConflictCheck }>("POST", "/api/conflict-checks", { subject: subject || null, parties });
    setPending(false);

    if (!result.ok) {
      setErrors(
        Object.fromEntries(
          Object.entries(result.errors).map(([key, value]) => [
            key.replace(/^parties\.(\d+)\./, (_, n: string) => `parties.${sent[Number(n)]?.index ?? n}.`),
            value,
          ]),
        ),
      );
      setMessage(result.errors.parties?.[0] ?? (Object.keys(result.errors).length ? "Please fix the highlighted fields." : result.message));
      return;
    }

    router.push(`/conflicts/${result.data.data.id}`);
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-6">
      <FormError message={message} />

      <Field
        label="What is this check for? (optional)"
        name="subject"
        value={subject}
        onChange={(event) => setSubject(event.target.value)}
        placeholder="e.g. Guardianship defense — Elena Rivera"
      />

      <fieldset className="space-y-3">
        <legend className="text-sm font-medium">People and organizations to search</legend>
        <p className="text-sm text-muted-foreground">
          Include the prospective client, the other side, and anyone closely involved (family members, the petitioner,
          their lawyer).
        </p>

        {rows.map((row, index) => (
          <div key={row.key} className="grid gap-3 rounded-lg border p-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
            <Field
              label={`Name ${index + 1}`}
              id={`${idPrefix}-name-${row.key}`}
              name={`name-${row.key}`}
              value={row.name}
              onChange={(event) => update(row.key, "name", event.target.value)}
              required={index === 0}
              error={errors[`parties.${index}.name`]}
            />
            <Field
              label="Email (optional)"
              id={`${idPrefix}-email-${row.key}`}
              name={`email-${row.key}`}
              type="email"
              value={row.email}
              onChange={(event) => update(row.key, "email", event.target.value)}
              error={errors[`parties.${index}.email`]}
            />
            <Button
              type="button"
              variant="ghost"
              size="icon"
              className="size-9"
              aria-label={`Remove name ${index + 1}`}
              disabled={rows.length === 1}
              onClick={() => setRows((current) => current.filter((r) => r.key !== row.key))}
            >
              <Trash2 />
            </Button>
          </div>
        ))}

        <Button type="button" variant="outline" className="h-9" onClick={addRow} disabled={rows.length >= 20}>
          <Plus /> Add another person
        </Button>
      </fieldset>

      <Button type="submit" disabled={pending} className="h-9">
        {pending && <Spinner />}
        {pending ? "Searching…" : "Run conflict check"}
      </Button>
    </form>
  );
}
