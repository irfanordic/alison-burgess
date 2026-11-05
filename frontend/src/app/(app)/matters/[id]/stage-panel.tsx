"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { send } from "@/lib/client-api";
import { selectClass } from "@/lib/matters";
import type { Stage, StageHistoryEntry } from "@/lib/types";

type Props = {
  matterId: number;
  currentStageId: number | null;
  stages: Stage[];
  history: StageHistoryEntry[];
  editable: boolean;
};

const timeFormat = new Intl.DateTimeFormat("en-US", { dateStyle: "medium", timeStyle: "short", timeZone: "America/New_York" });

export function StagePanel({ matterId, currentStageId, stages, history, editable }: Props) {
  const router = useRouter();
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  // Picking a stage only *proposes* the move: moving can add deadlines, so it takes a second, deliberate click.
  const [chosen, setChosen] = useState<number | null>(null);
  const target = stages.find((stage) => stage.id === chosen);

  async function move(stageId: number) {
    setPending(true);
    setError(null);
    const result = await send("POST", `/api/matters/${matterId}/stage`, { stage_id: stageId });
    setPending(false);
    if (!result.ok) {
      setError(result.errors.stage_id?.[0] ?? result.message);
      return;
    }
    setChosen(null);
    router.refresh();
  }

  return (
    <div className="space-y-4 text-sm">
      <FormError message={error} />

      {editable ? (
        <div className="grid gap-1.5">
          <Label htmlFor="stage">Current stage</Label>
          <select
            id="stage"
            value={chosen ?? currentStageId ?? ""}
            disabled={pending}
            onChange={(event) => {
              const id = Number(event.target.value);
              setChosen(id === currentStageId ? null : id);
            }}
            className={selectClass}
          >
            {stages.map((stage) => (
              <option key={stage.id} value={stage.id}>
                {stage.position}. {stage.name}
              </option>
            ))}
          </select>
          {target && (
            <div className="space-y-2 rounded-md bg-muted/50 p-2.5">
              <p>
                Move to <strong>{target.name}</strong>? Its deadline rules may add new deadlines.
              </p>
              <div className="flex gap-2">
                <Button className="h-8" disabled={pending} onClick={() => void move(target.id)}>
                  {pending && <Spinner />}
                  Move
                </Button>
                <Button variant="ghost" className="h-8" disabled={pending} onClick={() => setChosen(null)}>
                  Cancel
                </Button>
              </div>
            </div>
          )}
        </div>
      ) : (
        <p>
          Final stage: <strong>{stages.find((s) => s.id === currentStageId)?.name ?? "—"}</strong>
        </p>
      )}

      {history.length > 0 && (
        <div className="space-y-2">
          <p className="text-xs font-medium text-muted-foreground">History</p>
          <ol className="space-y-2 border-l pl-3">
            {history.map((entry, index) => (
              <li key={index} className="relative">
                <span className="absolute top-1.5 -left-[17px] size-2 rounded-full bg-muted-foreground/50" aria-hidden />
                <p>{entry.from ? <>{entry.from} → <strong>{entry.to}</strong></> : <>Opened in <strong>{entry.to}</strong></>}</p>
                <p className="text-xs text-muted-foreground">
                  {timeFormat.format(new Date(entry.at))}
                  {entry.by ? ` · ${entry.by}` : ""}
                </p>
              </li>
            ))}
          </ol>
        </div>
      )}
    </div>
  );
}
