import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { BoardSkeleton } from "@/components/loading/skeletons";
import { PRACTICE_AREAS } from "@/lib/matters";
import { backendGet } from "@/lib/server-api";
import { cn } from "@/lib/utils";
import type { Pipeline, PracticeArea } from "@/lib/types";
import { Board, type BoardMatter } from "./board";

export const metadata: Metadata = { title: "Pipeline · Alison Burgess" };

export default function PipelinePage({ searchParams }: PageProps<"/pipeline">) {
  return (
    <div className="space-y-6">
      <div className="space-y-1">
        <h1 className="text-2xl font-semibold tracking-tight">Pipeline</h1>
        <p className="text-sm text-muted-foreground">
          Where every open matter stands. Drag a card to its next stage, or use its menu.
        </p>
      </div>
      <Suspense fallback={<BoardSkeleton label="Loading the pipeline…" />}>
        <PipelineBoard searchParams={searchParams} />
      </Suspense>
    </div>
  );
}

async function PipelineBoard({ searchParams }: { searchParams: PageProps<"/pipeline">["searchParams"] }) {
  const params = await searchParams;
  const requested = typeof params.area === "string" ? params.area : "";
  const area = (PRACTICE_AREAS.some((option) => option.value === requested) ? requested : "estate_planning") as PracticeArea;

  const { data } = await backendGet<Pipeline>(`/api/pipelines/${area}`);

  // "Days in stage" comes from the API: calendar days in the firm's time zone.
  const matters: BoardMatter[] = (data?.matters ?? []).map((matter) => ({
    id: matter.id,
    reference: matter.reference,
    title: matter.title,
    stage_id: matter.stage_id,
    clients: matter.clients,
    responsible_user: matter.responsible_user,
    days_in_stage: matter.days_in_stage ?? null,
  }));

  return (
    <div className="space-y-4">
      <nav aria-label="Practice area" className="flex flex-wrap gap-1 border-b">
        {PRACTICE_AREAS.map((option) => (
          <Link
            key={option.value}
            href={`/pipeline?area=${option.value}`}
            aria-current={option.value === area ? "page" : undefined}
            className={cn(
              "-mb-px border-b-2 px-3 py-2 text-sm",
              option.value === area ? "border-foreground font-medium" : "border-transparent text-muted-foreground hover:text-foreground",
            )}
          >
            {option.label}
          </Link>
        ))}
      </nav>

      {!data ? (
        <p className="text-sm text-destructive">Couldn&apos;t load the pipeline. Please refresh.</p>
      ) : (
        // key: a fresh board (and fresh local state) per practice area.
        <Board key={area} stages={data.stages} initialMatters={matters} />
      )}
    </div>
  );
}
