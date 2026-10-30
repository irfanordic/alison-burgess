import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { FormSkeleton } from "@/components/loading/skeletons";
import { backendGet } from "@/lib/server-api";
import type { Matter } from "@/lib/types";
import { matterFormOptions } from "../../form-options";
import { MatterForm } from "../../matter-form";

export const metadata: Metadata = { title: "Edit matter · Alison Burgess" };

export default function EditMatterPage({ params }: PageProps<"/matters/[id]/edit">) {
  return (
    <div className="max-w-2xl space-y-6">
      <h1 className="text-2xl font-semibold tracking-tight">Edit matter</h1>
      <Suspense fallback={<FormSkeleton label="Loading the matter…" fields={6} />}>
        <EditMatter params={params} />
      </Suspense>
    </div>
  );
}

async function EditMatter({ params }: { params: PageProps<"/matters/[id]/edit">["params"] }) {
  const { id } = await params;
  if (!/^\d+$/.test(id)) notFound();

  const [{ status, data }, options] = await Promise.all([backendGet<{ data: Matter }>(`/api/matters/${id}`), matterFormOptions()]);
  if (status === 404 || !data) notFound();

  return <MatterForm matter={data.data} {...options} />;
}
