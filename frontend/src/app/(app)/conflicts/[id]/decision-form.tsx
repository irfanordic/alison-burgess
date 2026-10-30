"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { FormError } from "@/components/form";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { send } from "@/lib/client-api";
import { cn } from "@/lib/utils";
import type { ConflictDecision } from "@/lib/types";
import { Spinner } from "@/components/loading/spinner";

const OPTIONS: { value: ConflictDecision; label: string; help: string }[] = [
  { value: "clear", label: "Clear", help: "No conflict. The firm may take the matter." },
  { value: "conflict", label: "Conflict", help: "A conflict exists. Decline the matter." },
  { value: "waived", label: "Waived", help: "A conflict exists, but the affected clients gave informed consent in writing." },
];

export function DecisionForm({ checkId }: { checkId: number }) {
  const router = useRouter();
  const [decision, setDecision] = useState<ConflictDecision | null>(null);
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const { note } = Object.fromEntries(new FormData(event.currentTarget)) as { note: string };
    setPending(true);
    setMessage(null);
    setErrors({});

    const result = await send("POST", `/api/conflict-checks/${checkId}/decision`, { decision, note: note || null });
    setPending(false);

    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }
    router.refresh();
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-4">
      <FormError message={message} />
      <fieldset className="grid gap-2 sm:grid-cols-3">
        <legend className="mb-2 text-sm font-medium">Your decision</legend>
        {OPTIONS.map((option) => (
          <label
            key={option.value}
            className={cn(
              "cursor-pointer rounded-lg border p-3 text-sm transition-colors hover:bg-muted/50 has-[:focus-visible]:ring-3 has-[:focus-visible]:ring-ring/50",
              decision === option.value && "border-foreground bg-muted",
            )}
          >
            <input
              type="radio"
              name="decision"
              value={option.value}
              checked={decision === option.value}
              onChange={() => setDecision(option.value)}
              className="sr-only"
            />
            <span className="font-medium">{option.label}</span>
            <span className="mt-1 block text-xs text-muted-foreground">{option.help}</span>
          </label>
        ))}
      </fieldset>
      {errors.decision && <p className="text-sm text-destructive">{errors.decision[0]}</p>}

      <div className="grid gap-1.5">
        <Label htmlFor="note">Note {decision && decision !== "clear" ? "(required)" : "(optional)"}</Label>
        <textarea
          id="note"
          name="note"
          rows={3}
          aria-invalid={errors.note ? true : undefined}
          aria-describedby={errors.note ? "note-error" : undefined}
          placeholder={decision === "waived" ? "Who consented, when, and where the signed waiver is filed" : "Reasoning for the record"}
          className="w-full rounded-lg border border-input bg-transparent px-2.5 py-2 text-sm outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 aria-invalid:border-destructive dark:bg-input/30"
        />
        {errors.note && (
          <p id="note-error" className="text-sm text-destructive">
            {errors.note[0]}
          </p>
        )}
      </div>

      <div className="space-y-2">
        <Button type="submit" disabled={pending || !decision} className="h-9">
          {pending && <Spinner />}
          {pending ? "Saving…" : "Record decision"}
        </Button>
        <p className="text-xs text-muted-foreground">A decision can&apos;t be changed later. To reconsider, run a new check.</p>
      </div>
    </form>
  );
}
