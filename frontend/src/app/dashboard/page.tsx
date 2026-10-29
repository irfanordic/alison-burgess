import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { getCurrentUser } from "@/lib/server-api";
import { LogoutButton } from "./logout-button";

export const metadata: Metadata = { title: "Dashboard · Alison Burgess" };

export default function DashboardPage() {
  return (
    <main className="mx-auto w-full max-w-3xl flex-1 px-4 py-10">
      {/* Reading the session happens per request, so it streams in behind Suspense. */}
      <Suspense fallback={<p className="text-sm text-zinc-500">Loading your firm…</p>}>
        <Dashboard />
      </Suspense>
    </main>
  );
}

async function Dashboard() {
  const me = await getCurrentUser();

  return (
    <div className="space-y-8">
      <header className="flex items-start justify-between gap-4">
        <div>
          <p className="text-sm font-medium text-zinc-500">{me.firm?.name ?? "No firm selected"}</p>
          <h1 className="text-2xl font-semibold tracking-tight">Welcome, {me.user.name.split(" ")[0]}</h1>
        </div>
        <LogoutButton />
      </header>

      <dl className="grid gap-4 sm:grid-cols-3">
        <Stat label="Your role" value={me.role ? me.role[0].toUpperCase() + me.role.slice(1) : "—"} />
        <Stat label="Signed in as" value={me.user.email} />
        <Stat label="Two-factor login" value={me.user.two_factor_enabled ? "On" : "Off — set up soon"} />
      </dl>

      <p className="text-sm">
        <Link href="/settings/security" className="underline underline-offset-4">
          Security settings
        </Link>{" "}
        — turn on two-factor login. ·{" "}
        <Link href="/settings/members" className="underline underline-offset-4">
          Team
        </Link>
      </p>

      <section className="space-y-2">
        <h2 className="text-sm font-medium text-zinc-500">What your role allows</h2>
        {me.abilities.length ? (
          <ul className="flex flex-wrap gap-2">
            {me.abilities.map((ability) => (
              <li key={ability} className="rounded-full bg-zinc-100 px-3 py-1 text-xs dark:bg-zinc-800">
                {ability.replaceAll("-", " ")}
              </li>
            ))}
          </ul>
        ) : (
          <p className="text-sm">Day-to-day case work (contacts, matters, tasks, documents).</p>
        )}
      </section>
    </div>
  );
}

function Stat({ label, value }: { label: string; value: string }) {
  return (
    <div className="rounded-lg border border-zinc-200 px-4 py-3 dark:border-zinc-800">
      <dt className="text-xs text-zinc-500">{label}</dt>
      <dd className="mt-1 truncate text-sm font-medium">{value}</dd>
    </div>
  );
}
