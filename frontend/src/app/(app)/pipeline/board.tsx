"use client";

import { GripVertical } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type DragEvent } from "react";
import { FormError } from "@/components/form";
import { send } from "@/lib/client-api";
import { cn } from "@/lib/utils";
import type { Matter, Stage } from "@/lib/types";

/** A matter as the board needs it. */
export type BoardMatter = Pick<Matter, "id" | "reference" | "title" | "stage_id" | "clients" | "responsible_user"> & {
  days_in_stage: number | null;
};

type Props = { stages: Stage[]; initialMatters: BoardMatter[] };

export function Board({ stages, initialMatters }: Props) {
  const router = useRouter();
  const [matters, setMatters] = useState(initialMatters);
  const [dragOver, setDragOver] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [announcement, setAnnouncement] = useState("");

  async function move(matterId: number, stageId: number) {
    const matter = matters.find((m) => m.id === matterId);
    if (!matter || matter.stage_id === stageId) return;

    const previous = matters;
    const stageName = stages.find((s) => s.id === stageId)?.name ?? "";
    setError(null);

    // Optimistic update: move the card now; undo it if the server says no.
    setMatters((current) => current.map((m) => (m.id === matterId ? { ...m, stage_id: stageId, days_in_stage: 0 } : m)));
    setAnnouncement(`Moved ${matter.title} to ${stageName}.`);

    const result = await send("POST", `/api/matters/${matterId}/stage`, { stage_id: stageId });

    if (!result.ok) {
      setMatters(previous);
      setError(result.errors.stage_id?.[0] ?? result.message);
      setAnnouncement(`Could not move ${matter.title}.`);
      return;
    }
    router.refresh(); // re-sync with the server in the background
  }

  function onDrop(event: DragEvent<HTMLElement>, stageId: number) {
    event.preventDefault();
    setDragOver(null);
    const matterId = Number(event.dataTransfer.getData("text/plain"));
    if (matterId) void move(matterId, stageId);
  }

  return (
    <div className="space-y-3">
      <FormError message={error} />
      {/* Screen readers hear moves, whether made by dragging or with the menu. */}
      <p aria-live="polite" className="sr-only">
        {announcement}
      </p>

      <div className="flex gap-3 overflow-x-auto pb-3 outline-none focus-visible:ring-3 focus-visible:ring-ring/50" tabIndex={0} role="region" aria-label="Pipeline board, scrolls sideways">
        {stages.map((stage) => {
          const cards = matters.filter((m) => m.stage_id === stage.id);
          return (
            <section
              key={stage.id}
              aria-label={`${stage.name}, ${cards.length} ${cards.length === 1 ? "matter" : "matters"}`}
              onDragOver={(event) => {
                event.preventDefault(); // required, or the browser won't allow a drop here
                setDragOver(stage.id);
              }}
              onDragLeave={() => setDragOver((current) => (current === stage.id ? null : current))}
              onDrop={(event) => onDrop(event, stage.id)}
              className={cn(
                "flex w-64 shrink-0 flex-col gap-2 rounded-xl border bg-muted/40 p-2 transition-colors",
                dragOver === stage.id && "border-foreground/40 bg-muted",
              )}
            >
              <h2 className="flex items-center justify-between px-1 pt-1 text-sm font-medium">
                {stage.name}
                <span className="rounded-full bg-background px-2 text-xs text-muted-foreground">{cards.length}</span>
              </h2>

              {cards.length === 0 && <p className="rounded-lg border border-dashed px-2 py-6 text-center text-xs text-muted-foreground">Drop a matter here</p>}

              {cards.map((matter) => (
                <article
                  key={matter.id}
                  draggable
                  onDragStart={(event) => {
                    event.dataTransfer.setData("text/plain", String(matter.id));
                    event.dataTransfer.effectAllowed = "move";
                  }}
                  className="group space-y-2 rounded-lg border bg-background p-2.5 text-sm shadow-xs"
                >
                  <div className="flex items-start gap-1.5">
                    <GripVertical className="mt-0.5 size-4 shrink-0 cursor-grab text-muted-foreground/60" aria-hidden />
                    <div className="min-w-0">
                      <Link href={`/matters/${matter.id}`} className="font-medium hover:underline">
                        {matter.title}
                      </Link>
                      <p className="truncate text-xs text-muted-foreground">
                        <span className="font-mono">{matter.reference}</span>
                        {matter.clients?.length ? ` · ${matter.clients.join(", ")}` : ""}
                      </p>
                    </div>
                  </div>
                  <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                    <span>
                      {matter.days_in_stage === null ? "" : matter.days_in_stage === 0 ? "Moved today" : `${matter.days_in_stage}d in stage`}
                      {matter.responsible_user ? ` · ${matter.responsible_user.name.split(" ")[0]}` : ""}
                    </span>
                    {/* Keyboard-friendly alternative to dragging. */}
                    <select
                      aria-label={`Move ${matter.title} to stage`}
                      value={matter.stage_id ?? ""}
                      onChange={(event) => void move(matter.id, Number(event.target.value))}
                      className="max-w-28 rounded border bg-transparent px-1 py-0.5 text-xs"
                    >
                      {stages.map((option) => (
                        <option key={option.id} value={option.id}>
                          {option.name}
                        </option>
                      ))}
                    </select>
                  </div>
                </article>
              ))}
            </section>
          );
        })}
      </div>
    </div>
  );
}
