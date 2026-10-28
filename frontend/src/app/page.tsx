import Link from "next/link";
import { Suspense } from "react";
import { getHealth } from "@/lib/server-api";

export default function Home() {
  return (
    <main className="mx-auto flex w-full max-w-2xl flex-1 flex-col justify-center gap-8 px-4 py-16">
      <div className="space-y-2">
        <h1 className="text-3xl font-semibold tracking-tight">Alison Burgess</h1>
        <p className="text-zinc-600 dark:text-zinc-400">
          Practice management for solo lawyers in estate planning, probate, guardianship and mental-health defense.
        </p>
      </div>
      <div className="flex gap-3">
        <Link
          href="/login"
          className="rounded-md bg-zinc-900 px-4 py-2.5 text-sm font-medium text-white hover:bg-zinc-700 dark:bg-zinc-100 dark:text-zinc-900"
        >
          Log in
        </Link>
        <Link
          href="/register"
          className="rounded-md border border-zinc-300 px-4 py-2.5 text-sm font-medium hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-900"
        >
          Create your firm account
        </Link>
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
