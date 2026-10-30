import type { Metadata } from "next";
import { Suspense } from "react";
import { CardsSkeleton } from "@/components/loading/skeletons";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { PRACTICE_AREAS } from "@/lib/matters";
import { backendGet, getCurrentUser } from "@/lib/server-api";
import type { Stage } from "@/lib/types";
import { StageEditor } from "./stage-editor";

export const metadata: Metadata = { title: "Pipelines · Alison Burgess" };

export default function PipelineSettingsPage() {
  return (
    <div className="max-w-3xl space-y-6">
      <div className="space-y-1">
        <h1 className="text-2xl font-semibold tracking-tight">Pipelines</h1>
        <p className="text-sm text-muted-foreground">
          The stages a matter moves through, for each practice area. Rename them to match how you already work.
        </p>
      </div>
      <Suspense fallback={<CardsSkeleton label="Loading pipelines…" cards={4} lines={4} />}>
        <Editors />
      </Suspense>
    </div>
  );
}

async function Editors() {
  const [me, { data }] = await Promise.all([getCurrentUser(), backendGet<{ data: Stage[] }>("/api/stages")]);

  if (!me.abilities.includes("manage-pipelines")) {
    return <p className="text-sm text-muted-foreground">Only firm owners can change pipelines.</p>;
  }

  return (
    <div className="space-y-6">
      {PRACTICE_AREAS.map((area) => (
        <Card key={area.value}>
          <CardHeader>
            <CardTitle className="text-base">{area.label}</CardTitle>
            <CardDescription>A stage can only be deleted when no matters are in it.</CardDescription>
          </CardHeader>
          <CardContent>
            <StageEditor
              area={area.value}
              areaLabel={area.label}
              stages={(data?.data ?? []).filter((stage) => stage.practice_area === area.value)}
            />
          </CardContent>
        </Card>
      ))}
    </div>
  );
}
