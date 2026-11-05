"use client";

import { ArrowDown, ArrowUp, Check, Pencil, Trash2, X } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { confirmDialog } from "@/components/confirm-dialog";
import { FormError } from "@/components/form";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { send } from "@/lib/client-api";
import type { PracticeArea, Stage } from "@/lib/types";

type Props = { area: PracticeArea; areaLabel: string; stages: Stage[] };

/** One practice area's stages: rename, reorder, add, delete (owners only — the API enforces it). */
export function StageEditor({ area, areaLabel, stages }: Props) {
  const router = useRouter();
  const [editing, setEditing] = useState<number | null>(null);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function run(request: Promise<{ ok: boolean; message?: string; errors?: Record<string, string[]> }>) {
    setPending(true);
    setError(null);
    const result = await request;
    setPending(false);
    if (!result.ok) {
      setError(result.errors?.name?.[0] ?? result.message ?? "Something went wrong.");
      return false;
    }
    router.refresh();
    return true;
  }

  function reorder(index: number, direction: -1 | 1) {
    const ids = stages.map((stage) => stage.id);
    [ids[index], ids[index + direction]] = [ids[index + direction], ids[index]];
    void run(send("PUT", "/api/stages/order", { practice_area: area, stage_ids: ids }));
  }

  async function rename(event: FormEvent<HTMLFormElement>, stage: Stage) {
    event.preventDefault();
    const name = String(new FormData(event.currentTarget).get("name") ?? "");
    if (await run(send("PUT", `/api/stages/${stage.id}`, { name }))) setEditing(null);
  }

  async function add(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const name = String(new FormData(form).get("name") ?? "");
    if (await run(send("POST", "/api/stages", { practice_area: area, name }))) form.reset();
  }

  return (
    <div className="space-y-3">
      <FormError message={error} />
      <ol className="divide-y rounded-lg border">
        {stages.map((stage, index) => (
          <li key={stage.id} className="flex items-center gap-2 px-3 py-2 text-sm">
            <span className="w-5 text-right font-mono text-xs text-muted-foreground">{index + 1}</span>
            {editing === stage.id ? (
              <form method="post" onSubmit={(event) => rename(event, stage)} className="flex flex-1 items-center gap-1">
                <Input name="name" defaultValue={stage.name} maxLength={50} required autoFocus aria-label={`New name for ${stage.name}`} className="h-8" />
                <Button type="submit" size="icon-sm" variant="ghost" aria-label="Save name" disabled={pending}>
                  <Check />
                </Button>
                <Button type="button" size="icon-sm" variant="ghost" aria-label="Cancel renaming" onClick={() => setEditing(null)}>
                  <X />
                </Button>
              </form>
            ) : (
              <>
                <span className="flex-1">{stage.name}</span>
                <span className="text-xs text-muted-foreground">
                  {stage.matter_count ? `${stage.matter_count} open` : ""}
                </span>
                <Button size="icon-sm" variant="ghost" aria-label={`Move ${stage.name} up`} disabled={pending || index === 0} onClick={() => reorder(index, -1)}>
                  <ArrowUp />
                </Button>
                <Button size="icon-sm" variant="ghost" aria-label={`Move ${stage.name} down`} disabled={pending || index === stages.length - 1} onClick={() => reorder(index, 1)}>
                  <ArrowDown />
                </Button>
                <Button size="icon-sm" variant="ghost" aria-label={`Rename ${stage.name}`} onClick={() => setEditing(stage.id)}>
                  <Pencil />
                </Button>
                <Button
                  size="icon-sm"
                  variant="ghost"
                  aria-label={`Delete ${stage.name}`}
                  disabled={pending}
                  onClick={async () => {
                    if (await confirmDialog({ title: `Delete the “${stage.name}” stage?`, description: `It's removed from ${areaLabel}.`, confirmLabel: "Delete stage", destructive: true })) void run(send("DELETE", `/api/stages/${stage.id}`));
                  }}
                >
                  <Trash2 />
                </Button>
              </>
            )}
          </li>
        ))}
      </ol>
      <form method="post" onSubmit={add} className="flex gap-2">
        <Input name="name" maxLength={50} required placeholder="New stage name" aria-label={`New stage for ${areaLabel}`} className="h-9 max-w-xs" />
        <Button type="submit" variant="outline" className="h-9" disabled={pending}>
          Add stage
        </Button>
      </form>
    </div>
  );
}
