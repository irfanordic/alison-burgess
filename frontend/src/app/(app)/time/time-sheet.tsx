"use client";

import { ChevronLeft, ChevronRight } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { TimeEntryForm } from "@/components/time/time-entry-form";
import { TimeEntryList } from "@/components/time/time-entry-list";
import { buttonVariants } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { formatDate, longDate, shortDate } from "@/lib/dates";
import { selectClass } from "@/lib/matters";
import { addDays, formatMoney, sumEntries, weekStart } from "@/lib/time";
import type { TimeEntry, TimeSheet as TimeSheetData } from "@/lib/types";

type Props = {
  sheet: TimeSheetData;
  personId: number;
  myId: number;
  members: { id: number; name: string }[];
  canSeeBilling: boolean;
};

export function TimeSheet({ sheet, personId, myId, members, canSeeBilling }: Props) {
  const router = useRouter();
  const [entries, setEntries] = useState(sheet.data);
  const isMine = personId === myId;
  const days = Array.from({ length: 7 }, (_, i) => addDays(sheet.from, i));
  const thisWeek = weekStart(sheet.today);

  function href(from: string, user = personId) {
    const params = new URLSearchParams({ from });
    if (user !== myId) params.set("user_id", String(user));
    return `/time?${params}`;
  }

  const onChanged = (entry: TimeEntry) => setEntries((current) => current.map((e) => (e.id === entry.id ? entry : e)));
  const onDeleted = (id: number) => setEntries((current) => current.filter((e) => e.id !== id));
  const week = sumEntries(entries);

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-1">
          <Link href={href(addDays(sheet.from, -7))} className={buttonVariants({ variant: "outline", size: "icon-lg" })} aria-label="Previous week">
            <ChevronLeft />
          </Link>
          <Link href={href(addDays(sheet.from, 7))} className={buttonVariants({ variant: "outline", size: "icon-lg" })} aria-label="Next week">
            <ChevronRight />
          </Link>
          <p className="ml-2 text-sm font-medium">
            {formatDate(sheet.from, shortDate)} – {formatDate(sheet.to, longDate)}
          </p>
          {sheet.from !== thisWeek && (
            <Link href={href(thisWeek)} className="ml-2 text-sm text-muted-foreground underline underline-offset-4">
              This week
            </Link>
          )}
        </div>
        <label className="flex items-center gap-2 text-sm">
          <span className="text-muted-foreground">Whose time</span>
          <select className={`${selectClass} w-48`} value={personId} onChange={(event) => router.push(href(sheet.from, Number(event.target.value)))}>
            {members.map((member) => (
              <option key={member.id} value={member.id}>
                {member.id === myId ? `${member.name} (me)` : member.name}
              </option>
            ))}
          </select>
        </label>
      </div>

      <Card>
        <CardContent className="flex flex-wrap gap-x-8 gap-y-2 text-sm">
          <Stat label="This week" value={`${week.hours} h`} />
          <Stat label="Billable" value={`${week.billableHours} h`} />
          {canSeeBilling && week.amountCents !== null && <Stat label="Billable value" value={formatMoney(week.amountCents)} />}
        </CardContent>
      </Card>

      {isMine && (
        <Card>
          <CardHeader>
            <CardTitle className="text-base">Log time</CardTitle>
          </CardHeader>
          <CardContent>
            <TimeEntryForm
              matter={null}
              today={sheet.today}
              canSetRate={false}
              onSaved={(entry) => {
                // In this week? Show it. Otherwise jump to the week it belongs to.
                if (entry.worked_on >= sheet.from && entry.worked_on <= sheet.to) setEntries((current) => [entry, ...current]);
                else router.push(href(weekStart(entry.worked_on)));
              }}
            />
          </CardContent>
        </Card>
      )}

      <div className="space-y-4">
        {[...days].reverse().map((day) => {
          const dayEntries = entries.filter((e) => e.worked_on === day).sort((a, b) => b.id - a.id);
          if (dayEntries.length === 0 && day !== sheet.today) return null;
          return (
            <section key={day} aria-labelledby={`day-${day}`} className="space-y-1">
              <h2 id={`day-${day}`} className="flex items-baseline justify-between border-b pb-1 text-sm font-medium">
                {formatDate(day, longDate)}
                <span className="font-mono text-muted-foreground tabular-nums">{sumEntries(dayEntries).hours} h</span>
              </h2>
              <TimeEntryList
                entries={dayEntries}
                today={sheet.today}
                canSeeBilling={canSeeBilling}
                show="person"
                payerFor={(entry) => entry.matter?.payer_type ?? "private_hourly"}
                onChanged={onChanged}
                onDeleted={onDeleted}
              />
            </section>
          );
        })}
        {entries.length === 0 && !days.includes(sheet.today) && <p className="text-sm text-muted-foreground">No time logged this week.</p>}
      </div>
    </div>
  );
}

function Stat({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <p className="text-xs text-muted-foreground">{label}</p>
      <p className="text-lg font-semibold tabular-nums">{value}</p>
    </div>
  );
}
