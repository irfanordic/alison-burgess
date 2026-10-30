import type { Metadata } from "next";
import { Suspense } from "react";
import { FormSkeleton } from "@/components/loading/skeletons";
import { matterFormOptions } from "../form-options";
import { MatterForm } from "../matter-form";

export const metadata: Metadata = { title: "Open a matter · Alison Burgess" };

export default function NewMatterPage() {
  return (
    <div className="max-w-2xl space-y-6">
      <div className="space-y-1">
        <h1 className="text-2xl font-semibold tracking-tight">Open a matter</h1>
        <p className="text-sm text-muted-foreground">
          Tip: run a conflict check first, then link it here. You can add other people (family, the court, the other side)
          after opening.
        </p>
      </div>
      <Suspense fallback={<FormSkeleton label="Loading the matter form…" fields={6} />}>
        <NewMatter />
      </Suspense>
    </div>
  );
}

async function NewMatter() {
  const options = await matterFormOptions();
  return <MatterForm {...options} />;
}
