import { Suspense } from "react";
import { getHealth } from "@/lib/api";

export default function Home() {
  return (
    <main className="mx-auto flex w-full max-w-2xl flex-1 flex-col justify-center gap-8 px-4 py-16">
      <div className="space-y-2">
        <h1 className="text-3xl font-semibold tracking-tight">Alison Burgess</h1>
        <p className="text-zinc-600 dark:text-zinc-400">
          Practice management for solo lawyers. Foundation in progress.
        </p>
      </div>
      <Suspense fallback={<StatusRow label="Checking API…" tone="muted" />}>
        <ApiStatus />
      </Suspense>
    </main>
  );
}

async function ApiStatus() {
  const health = await getHealth();

  if (!health) {
    return <StatusRow label="API unreachable — is the Laravel server running?" tone="bad" />;
  }
  if (health.status !== "ok") {
    return <StatusRow label={`API up, database ${health.database}`} tone="bad" />;
  }
  return <StatusRow label="API and database connected" tone="good" />;
}

function StatusRow({ label, tone }: { label: string; tone: "good" | "bad" | "muted" }) {
  const dot = { good: "bg-emerald-500", bad: "bg-red-500", muted: "bg-zinc-400" }[tone];
  return (
    <p className="flex items-center gap-3 rounded-lg border border-zinc-200 px-4 py-3 text-sm dark:border-zinc-800">
      <span className={`size-2.5 rounded-full ${dot}`} aria-hidden />
      {label}
    </p>
  );
}
