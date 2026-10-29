"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { FormError } from "@/components/form";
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

  async function move(stageId: number) {
    setPending(true);
    setError(null);
    const result = await send("POST", `/api/matters/${matterId}/stage`, { stage_id: stageId });
    setPending(false);
    if (!result.ok) {
      setError(result.errors.stage_id?.[0] ?? result.message);
      return;
    }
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
            value={currentStageId ?? ""}
            disabled={pending}
            onChange={(event) => void move(Number(event.target.value))}
            className={selectClass}
          >
            {stages.map((stage) => (
              <option key={stage.id} value={stage.id}>
                {stage.position}. {stage.name}
              </option>
            ))}
          </select>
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
