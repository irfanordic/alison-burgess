import { Suspense } from "react";
import { getHealth } from "@/lib/server-api";
import { Container } from "./section";

/**
 * A developer's check that the API and database are up (see README). Only
 * rendered by `next dev`; in a production build this is skipped, so the home
 * page stays static and visitors never see it.
 */
export function DevApiStatus() {
  if (process.env.NODE_ENV !== "development") return null;
  return (
    <Container className="pb-10">
      <Suspense fallback={<StatusRow label="Checking API…" tone="muted" />}>
        <ApiStatus />
      </Suspense>
    </Container>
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
