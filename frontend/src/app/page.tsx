import Link from "next/link";
import { Suspense } from "react";
import { buttonVariants } from "@/components/ui/button";
import { getHealth } from "@/lib/server-api";

export default function Home() {
  return (
    <main className="mx-auto flex w-full max-w-2xl flex-1 flex-col justify-center gap-8 px-4 py-16">
      <div className="space-y-2">
        <h1 className="text-3xl font-semibold tracking-tight">Alison Burgess</h1>
        <p className="text-muted-foreground">
          Practice management for solo lawyers in estate planning, probate, guardianship and mental-health defense.
        </p>
      </div>
      <div className="flex gap-3">
        <Link href="/login" className={buttonVariants({ size: "lg" })}>
          Log in
        </Link>
        <Link href="/register" className={buttonVariants({ variant: "outline", size: "lg" })}>
          Create your firm account
        </Link>
      </div>
      {/* A developer's check that the API is up. Visitors to the real site don't need it. */}
      {process.env.NODE_ENV === "development" && (
        <Suspense fallback={<StatusRow label="Checking API…" tone="muted" />}>
          <ApiStatus />
        </Suspense>
      )}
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
  const dot = { good: "bg-emerald-500", bad: "bg-red-500", muted: "bg-muted-foreground" }[tone];
  return (
    <p className="flex items-center gap-3 rounded-lg border px-4 py-3 text-sm">
      <span className={`size-2.5 rounded-full ${dot}`} aria-hidden />
      {label}
    </p>
  );
}
