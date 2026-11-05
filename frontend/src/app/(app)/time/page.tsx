import type { Metadata } from "next";
import { Suspense } from "react";
import { CardsSkeleton } from "@/components/loading/skeletons";
import { backendGet, getCurrentUser } from "@/lib/server-api";
import type { Team, TimeSheet as TimeSheetData } from "@/lib/types";
import { TimeSheet } from "./time-sheet";

export const metadata: Metadata = { title: "Time · Alison Burgess" };

export default function TimePage({ searchParams }: PageProps<"/time">) {
  return (
    <div className="max-w-4xl space-y-6">
      <div className="space-y-1">
        <h1 className="text-2xl font-semibold tracking-tight">Time</h1>
        <p className="text-sm text-muted-foreground">A week of logged time, day by day. Start a timer from the top bar or any matter, or log time here.</p>
      </div>
      <Suspense fallback={<CardsSkeleton label="Loading time…" cards={2} lines={4} />}>
        <Sheet searchParams={searchParams} />
      </Suspense>
    </div>
  );
}

async function Sheet({ searchParams }: { searchParams: PageProps<"/time">["searchParams"] }) {
  const params = await searchParams;
  const query = new URLSearchParams();
  for (const key of ["from", "user_id"] as const) {
    const value = params[key];
    if (typeof value === "string" && /^[\d-]+$/.test(value)) query.set(key, value);
  }

  const [me, sheet, team] = await Promise.all([
    getCurrentUser(),
    backendGet<TimeSheetData>(`/api/time-entries?${query}`),
    backendGet<Team>("/api/members"),
  ]);

  if (!sheet.data || sheet.status !== 200) {
    return <p className="text-sm text-destructive">Couldn’t load that week. Check the date and try again.</p>;
  }

  const personId = Number(query.get("user_id") ?? me.user.id);

  return (
    <TimeSheet
      key={`${sheet.data.from}-${personId}-${JSON.stringify(sheet.data.data.map((e) => e.id))}`}
      sheet={sheet.data}
      personId={personId}
      myId={me.user.id}
      members={(team.data?.members ?? []).map((member) => ({ id: member.id, name: member.name }))}
      canSeeBilling={me.abilities.includes("view-billing")}
    />
  );
}
