import { Pencil } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { DetailSkeleton } from "@/components/loading/skeletons";
import { StartTimerButton } from "@/components/time/start-timer-button";
import { Badge } from "@/components/ui/badge";
import { buttonVariants } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { backendGet, getCurrentUser } from "@/lib/server-api";
import { formatMoney } from "@/lib/time";
import type { EmailFiling, GmailStatus, Matter, MatterBilling, MatterDeadlines, MatterDocument, MatterEvent, MatterTime, RunningTimer, Stage, Task, Team } from "@/lib/types";
import { BillingPanel } from "./billing-panel";
import { CloseMatterForm } from "./close-matter-form";
import { DeadlinesPanel } from "./deadlines-panel";
import { DocumentsPanel } from "./documents-panel";
import { EmailsPanel } from "./emails-panel";
import { EventsPanel } from "./events-panel";
import { ParticipantsPanel } from "./participants-panel";
import { ReopenMatterButton } from "./reopen-matter-button";
import { StagePanel } from "./stage-panel";
import { TasksPanel } from "./tasks-panel";
import { TimePanel } from "./time-panel";

export const metadata: Metadata = { title: "Matter · Alison Burgess" };

// Date-only values ("2026-10-29") are midnight UTC; format them in UTC or they show a day early in Boston.
const dateFormat = new Intl.DateTimeFormat("en-US", { dateStyle: "medium", timeZone: "UTC" });

export default function MatterPage({ params }: PageProps<"/matters/[id]">) {
  return (
    <Suspense fallback={<DetailSkeleton label="Loading the matter…" aside className="max-w-4xl" />}>
      <MatterDetail params={params} />
    </Suspense>
  );
}

async function MatterDetail({ params }: { params: PageProps<"/matters/[id]">["params"] }) {
  const { id } = await params;
  if (!/^\d+$/.test(id)) notFound();

  const [{ status, data }, stages, deadlines, tasks, events, documents, emails, gmail, time, timer, billing, team, me] = await Promise.all([
    backendGet<{ data: Matter }>(`/api/matters/${id}`),
    backendGet<{ data: Stage[] }>("/api/stages"),
    backendGet<MatterDeadlines>(`/api/matters/${id}/deadlines`),
    backendGet<{ data: Task[] }>(`/api/matters/${id}/tasks`),
    backendGet<{ data: MatterEvent[]; today: string }>(`/api/matters/${id}/events`),
    backendGet<{ data: MatterDocument[]; folders: string[] }>(`/api/matters/${id}/documents`),
    backendGet<{ data: EmailFiling[] }>(`/api/matters/${id}/emails`),
    backendGet<GmailStatus>("/api/gmail"),
    backendGet<MatterTime>(`/api/matters/${id}/time-entries`),
    backendGet<{ data: RunningTimer | null }>("/api/timer"),
    backendGet<MatterBilling>(`/api/matters/${id}/billing`), // 403 for paralegals: then no Billing card
    backendGet<Team>("/api/members"),
    getCurrentUser(),
  ]);
  if (status === 404 || !data) notFound();

  const matter = data.data;
  const areaStages = (stages.data?.data ?? []).filter((stage) => stage.practice_area === matter.practice_area);
  const isOpen = matter.status === "open";
  const canSeeBilling = me.abilities.includes("view-billing");
  const showBilling = canSeeBilling && billing.status === 200 && Boolean(billing.data);
  const clients = (matter.participants ?? []).filter((p) => p.role === "client").map((p) => p.contact);
  const sections = [
    { id: "deadlines", label: "Deadlines" },
    { id: "hearings", label: "Hearings" },
    { id: "tasks", label: "Tasks" },
    { id: "time", label: "Time" },
    ...(showBilling ? [{ id: "billing", label: "Billing" }] : []),
    { id: "documents", label: "Documents" },
    { id: "emails", label: "Emails" },
    { id: "people", label: "People" },
  ];

  const details: [string, React.ReactNode][] = [
    ["Practice area", matter.practice_area_label],
    ["Who pays", matter.payer_type_label],
    ...(canSeeBilling ? ([["Rate tier", matter.rate_tier ? matter.rate_tier.name : "Firm default"]] as [string, React.ReactNode][]) : []),
    ...(canSeeBilling && matter.flat_fee_cents != null ? ([["Flat fee", formatMoney(matter.flat_fee_cents)]] as [string, React.ReactNode][]) : []),
    ["Responsible", matter.responsible_user?.name ?? "Not assigned"],
    ["Opened", dateFormat.format(new Date(matter.opened_on))],
    ["Docket number", matter.docket_number ?? "—"],
    [
      "Conflict check",
      matter.conflict_check ? (
        <Link href={`/conflicts/${matter.conflict_check.id}`} className="underline underline-offset-4">
          {matter.conflict_check.decision === "waived" ? "Waived with consent" : "Cleared"}
        </Link>
      ) : (
        <span className="text-amber-700 dark:text-amber-400">None linked</span>
      ),
    ],
  ];

  return (
    <div className="max-w-4xl space-y-6">
      <div className="space-y-1">
        <Link href="/matters" className="text-sm text-muted-foreground hover:underline">
          ← Matters
        </Link>
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p className="font-mono text-sm text-muted-foreground">{matter.reference}</p>
            <h1 className="flex flex-wrap items-center gap-2 text-2xl font-semibold tracking-tight">
              {matter.title}
              <Badge variant={isOpen ? "default" : "secondary"}>{isOpen ? "Open" : "Closed"}</Badge>
            </h1>
            <p className="mt-1 text-sm text-muted-foreground">
              {clients.length > 0 ? (
                <>
                  {clients.length === 1 ? "Client" : "Clients"}:{" "}
                  {clients.map((client, index) => (
                    <span key={client.id}>
                      {index > 0 && ", "}
                      <Link href={`/contacts/${client.id}`} className="font-medium text-foreground hover:underline">
                        {client.display_name}
                      </Link>
                    </span>
                  ))}
                </>
              ) : (
                <span className="text-amber-700 dark:text-amber-400">No client linked</span>
              )}
              {" · "}
              {matter.practice_area_label}
              {matter.responsible_user && <> · {matter.responsible_user.name}</>}
            </p>
          </div>
          <div className="flex flex-wrap items-start gap-2">
            {/* Time is logged on closed matters too (the closing letter is still work). */}
            <StartTimerButton
              matter={{ id: matter.id, reference: matter.reference, title: matter.title, payer_type: matter.payer_type }}
              initialTimer={timer.data?.data ?? null}
            />
            <Link href={`/matters/${matter.id}/edit`} className={buttonVariants({ variant: "outline", className: "h-9" })}>
              <Pencil /> Edit
            </Link>
          </div>
        </div>
      </div>

      <nav aria-label="Sections of this matter" className="sticky top-0 z-10 -mx-1 overflow-x-auto bg-background/95 px-1 py-2 backdrop-blur">
        <ul className="flex gap-1 text-sm whitespace-nowrap">
          {sections.map((section) => (
            <li key={section.id}>
              <a href={`#${section.id}`} className="inline-block rounded-md px-2.5 py-1 text-muted-foreground hover:bg-muted hover:text-foreground">
                {section.label}
              </a>
            </li>
          ))}
        </ul>
      </nav>

      <div className="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <div className="min-w-0 space-y-6">
          <Card id="deadlines" className="scroll-mt-16">
            <CardHeader>
              <CardTitle className="text-base"><h2>Deadlines</h2></CardTitle>
            </CardHeader>
            <CardContent>
              <DeadlinesPanel
                // Remount with fresh data when the server data changes (e.g. after a stage move refreshes the page).
                key={JSON.stringify(deadlines.data)}
                matterId={matter.id}
                initial={deadlines.data ?? { key_dates: [], deadlines: [] }}
                editable={isOpen}
                canConfirm={me.abilities.includes("confirm-deadlines")}
              />
            </CardContent>
          </Card>

          <Card id="hearings" className="scroll-mt-16">
            <CardHeader>
              <CardTitle className="text-base"><h2>Hearings &amp; meetings</h2></CardTitle>
            </CardHeader>
            <CardContent>
              <EventsPanel
                key={JSON.stringify(events.data)}
                matterId={matter.id}
                initial={events.data?.data ?? []}
                today={events.data?.today ?? matter.opened_on}
                editable={isOpen}
              />
            </CardContent>
          </Card>

          <Card id="tasks" className="scroll-mt-16">
            <CardHeader>
              <CardTitle className="text-base"><h2>Tasks</h2></CardTitle>
            </CardHeader>
            <CardContent>
              <TasksPanel
                key={JSON.stringify(tasks.data)}
                matterId={matter.id}
                initial={tasks.data?.data ?? []}
                members={team.data?.members ?? []}
                editable={isOpen}
              />
            </CardContent>
          </Card>

          <Card id="time" className="scroll-mt-16">
            <CardHeader>
              <CardTitle className="text-base"><h2>Time</h2></CardTitle>
            </CardHeader>
            <CardContent>
              {/* Not tied to isOpen either: the closing letter is still work to log. */}
              <TimePanel
                key={JSON.stringify(time.data)}
                matter={{ id: matter.id, reference: matter.reference, title: matter.title, payer_type: matter.payer_type }}
                initial={time.data ?? { data: [], totals: { minutes: 0, hours: "0.0", billable_minutes: 0, billable_hours: "0.0" }, today: matter.opened_on }}
                timer={timer.data?.data ?? null}
                canSeeBilling={canSeeBilling}
              />
            </CardContent>
          </Card>

          {showBilling && billing.data && (
            <Card id="billing" className="scroll-mt-16">
              <CardHeader>
                <CardTitle className="text-base"><h2>Billing</h2></CardTitle>
              </CardHeader>
              <CardContent>
                <BillingPanel key={JSON.stringify(billing.data)} matterId={matter.id} payer={matter.payer_type} initial={billing.data} />
              </CardContent>
            </Card>
          )}

          <Card id="documents" className="scroll-mt-16">
            <CardHeader>
              <CardTitle className="text-base"><h2>Documents</h2></CardTitle>
            </CardHeader>
            <CardContent>
              {/* Not tied to isOpen: a closed matter still receives the final decree or the signed will. */}
              <DocumentsPanel
                key={JSON.stringify(documents.data)}
                matterId={matter.id}
                initial={documents.data?.data ?? []}
                folders={documents.data?.folders ?? []}
              />
            </CardContent>
          </Card>

          <Card id="emails" className="scroll-mt-16">
            <CardHeader>
              <CardTitle className="text-base"><h2>Emails</h2></CardTitle>
            </CardHeader>
            <CardContent>
              <EmailsPanel
                key={JSON.stringify(emails.data)}
                matterId={matter.id}
                initial={emails.data?.data ?? []}
                gmailConnected={Boolean(gmail.data?.account && !gmail.data.account.needs_reconnect)}
              />
            </CardContent>
          </Card>

          <Card id="people" className="scroll-mt-16">
            <CardHeader>
              <CardTitle className="text-base"><h2>People involved</h2></CardTitle>
            </CardHeader>
            <CardContent>
              <ParticipantsPanel matterId={matter.id} participants={matter.participants ?? []} editable={isOpen} />
            </CardContent>
          </Card>
        </div>

        <div className="space-y-6">
          <Card>
            <CardHeader>
              <CardTitle className="text-base"><h2>Stage</h2></CardTitle>
            </CardHeader>
            <CardContent>
              <StagePanel
                matterId={matter.id}
                currentStageId={matter.stage_id}
                stages={areaStages}
                history={matter.stage_history ?? []}
                editable={isOpen}
              />
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle className="text-base"><h2>Details</h2></CardTitle>
            </CardHeader>
            <CardContent>
              <dl className="space-y-3 text-sm">
                {details.map(([label, value]) => (
                  <div key={label}>
                    <dt className="text-xs text-muted-foreground">{label}</dt>
                    <dd>{value}</dd>
                  </div>
                ))}
              </dl>
              {matter.description && <p className="mt-4 whitespace-pre-wrap border-t pt-4 text-sm">{matter.description}</p>}
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle className="text-base"><h2>{isOpen ? "Finish" : "Closed"}</h2></CardTitle>
            </CardHeader>
            <CardContent className="text-sm">
              {isOpen ? (
                <CloseMatterForm matterId={matter.id} />
              ) : (
                <div className="space-y-3">
                  <p>
                    {matter.closing_reason} · {matter.closed_on && dateFormat.format(new Date(matter.closed_on))}
                  </p>
                  <ReopenMatterButton matterId={matter.id} />
                </div>
              )}
            </CardContent>
          </Card>
        </div>
      </div>
    </div>
  );
}
