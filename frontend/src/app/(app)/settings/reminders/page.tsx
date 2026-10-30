import type { Metadata } from "next";
import { Suspense } from "react";
import { CardsSkeleton } from "@/components/loading/skeletons";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { backendGet, getCurrentUser } from "@/lib/server-api";
import { ReminderDaysForm } from "./reminder-days-form";

export const metadata: Metadata = { title: "Reminders · Alison Burgess" };

export default function ReminderSettingsPage() {
  return (
    <div className="max-w-2xl space-y-6">
      <div className="space-y-1">
        <h1 className="text-2xl font-semibold tracking-tight">Reminders</h1>
        <p className="text-sm text-muted-foreground">
          When the app reminds people about deadlines and tasks: in the bell at the top, and by email.
        </p>
      </div>
      <Suspense fallback={<CardsSkeleton label="Loading reminder settings…" cards={1} lines={3} />}>
        <Settings />
      </Suspense>
    </div>
  );
}

async function Settings() {
  const [me, { data }] = await Promise.all([getCurrentUser(), backendGet<{ offsets: number[] }>("/api/settings/reminders")]);

  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">Remind us…</CardTitle>
        <CardDescription>
          Deadlines remind the matter’s responsible lawyer; tasks remind the person assigned. With nobody responsible, every owner and
          lawyer is reminded. Overdue items stay red on the dashboard.
        </CardDescription>
      </CardHeader>
      <CardContent>
        <ReminderDaysForm initial={data?.offsets ?? [7, 1, 0]} editable={me.abilities.includes("manage-firm-settings")} />
      </CardContent>
    </Card>
  );
}
