import { BadgeDollarSign, FolderPlus, Mail, Pin, ReceiptText, ShieldCheck, Users } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { LoadingRegion } from "@/components/loading/skeletons";
import { Badge } from "@/components/ui/badge";
import { Card, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { clock } from "@/lib/calendar";
import { countdown, formatDate, shortDate } from "@/lib/dates";
import { deadlineStatusBadge } from "@/lib/deadlines";
import { backendGet, getCurrentUser } from "@/lib/server-api";
import type { Dashboard as DashboardData, DashboardItem, DashboardSection, DeadlineStatus, Onboarding } from "@/lib/types";
import { cn } from "@/lib/utils";

export const metadata: Metadata = { title: "Dashboard · Alison Burgess" };

const SECTIONS: DashboardSection[] = ["pinned", "overdue", "today_items", "upcoming"];

export default function DashboardPage({ searchParams }: PageProps<"/dashboard">) {
  return (
    <Suspense fallback={<DashboardSkeleton />}>
      <Dashboard searchParams={searchParams} />
    </Suspense>
  );
}

async function Dashboard({ searchParams }: { searchParams: PageProps<"/dashboard">["searchParams"] }) {
  const params = await searchParams;
  // ?all=overdue shows every overdue item; otherwise each section shows the first 50.
  const all = SECTIONS.find((section) => section === params.all) ?? null;
  const me = await getCurrentUser();
  const canManageFirm = me.abilities.includes("manage-firm-settings");
  const [{ data }, onboarding] = await Promise.all([
    backendGet<DashboardData>(`/api/dashboard${all ? `?all=${all}` : ""}`),
    canManageFirm ? backendGet<Onboarding>("/api/onboarding") : null,
  ]);
  const steps = onboarding?.data?.data;
  const canManageTeam = me.abilities.includes("manage-members");
  const nothingDue = data && !data.pinned.length && !data.overdue.length && !data.today_items.length && !data.upcoming.length;

  return (
    <div className="space-y-8">
      <div className="space-y-1">
        <h1 className="text-2xl font-semibold tracking-tight">Welcome, {me.user.name.split(" ")[0]}</h1>
        <p className="text-sm text-muted-foreground">
          You&apos;re working in <strong className="text-foreground">{me.firm?.name}</strong> as{" "}
          <span className="capitalize">{me.role}</span>.
        </p>
      </div>

      {data && data.pinned.length > 0 && (
        <section aria-labelledby="pinned-heading" className="space-y-3 rounded-xl border-2 border-destructive/40 p-4">
          <div>
            <h2 id="pinned-heading" className="flex items-center gap-2 font-semibold">
              <Pin className="size-4" aria-hidden /> Commitment cases
            </h2>
            <p className="text-sm text-muted-foreground">Always on top: someone is held in a hospital, and the hearing comes within days.</p>
          </div>
          <ItemList items={data.pinned} />
          <MoreLink section="pinned" data={data} all={all} />
        </section>
      )}

      {data && (
        <div className="grid gap-6 xl:grid-cols-3">
          <Bucket title="Overdue" section="overdue" data={data} all={all} accent="border-l-destructive" empty="Nothing overdue." />
          <Bucket title="Today" section="today_items" data={data} all={all} accent="border-l-amber-500" empty="Nothing due today." />
          <Bucket title="Next 7 days" section="upcoming" data={data} all={all} accent="border-l-primary/40" empty="Nothing due this week." />
        </div>
      )}
      {nothingDue && <p className="text-sm text-muted-foreground">Nothing needs you in the next 7 days.</p>}
      {!data && <p className="text-sm text-destructive">Couldn’t load what’s due. Try refreshing the page.</p>}

      <section className="space-y-3">
        <h2 className="text-sm font-medium text-muted-foreground">Get set up</h2>
        <div className="grid gap-4 sm:grid-cols-2">
          <SetupCard
            href="/settings/security"
            icon={<ShieldCheck className="size-4" />}
            title="Two-factor login"
            description="Protect client data with a code from your phone."
            done={me.user.two_factor_enabled}
          />
          {steps && (
            <>
              <SetupCard href="/settings/rates" icon={<BadgeDollarSign className="size-4" />} title="Set your rates" description="Your hourly rate, and any reduced or pro bono tiers." done={steps.rates} />
              <SetupCard href="/settings/rates" icon={<ReceiptText className="size-4" />} title="Add your invoice details" description="The address and payment terms printed on every invoice." done={steps.invoice_details} />
              <SetupCard href="/settings/email" icon={<Mail className="size-4" />} title="Connect Gmail" description="File client emails and attachments straight into their matters." done={steps.gmail} />
              <SetupCard href="/matters/new" icon={<FolderPlus className="size-4" />} title="Open your first matter" description="Start with one real case." done={steps.first_matter} />
            </>
          )}
          {canManageTeam && (
            <SetupCard
              href="/settings/members"
              icon={<Users className="size-4" />}
              title="Invite your team"
              description="Add a lawyer or paralegal to your firm."
            />
          )}
        </div>
      </section>

    </div>
  );
}

function SetupCard(props: { href: string; icon: React.ReactNode; title: string; description: string; done?: boolean }) {
  return (
    <Link href={props.href} className="rounded-xl outline-none focus-visible:ring-3 focus-visible:ring-ring/50">
      <Card className="h-full transition-colors hover:bg-muted/50">
        <CardHeader>
          <div className="flex items-center justify-between gap-2">
            <CardTitle className="flex items-center gap-2">
              {props.icon}
              {props.title}
            </CardTitle>
            {props.done !== undefined && (
              <Badge variant={props.done ? "default" : "secondary"}>{props.done ? "Done" : "To do"}</Badge>
            )}
          </div>
          <CardDescription>{props.description}</CardDescription>
        </CardHeader>
      </Card>
    </Link>
  );
}

type SectionProps = { section: DashboardSection; data: DashboardData; all: DashboardSection | null };

function Bucket({ title, section, data, all, accent, empty }: SectionProps & { title: string; accent: string; empty: string }) {
  const id = `bucket-${title.toLowerCase().replaceAll(" ", "-")}`;
  const items = data[section];
  return (
    <section aria-labelledby={id} className={cn("min-w-0 space-y-3 border-l-4 pl-4", accent)}>
      <h2 id={id} className="font-semibold">
        {title} <span className="text-sm font-normal text-muted-foreground">({data.counts[section]})</span>
      </h2>
      {items.length ? <ItemList items={items} /> : <p className="text-sm text-muted-foreground">{empty}</p>}
      <MoreLink section={section} data={data} all={all} />
    </section>
  );
}

/** "Show all 399" under a section that was cut at the limit; "Show fewer" when it's open. */
function MoreLink({ section, data, all }: SectionProps) {
  const total = data.counts[section];
  if (all === section) {
    return (
      <Link href="/dashboard" scroll={false} className="block text-sm underline underline-offset-4">
        Show fewer
      </Link>
    );
  }
  if (total <= data[section].length) return null;
  return (
    <Link href={`/dashboard?all=${section}`} scroll={false} className="block text-sm underline underline-offset-4">
      Show all {total}
    </Link>
  );
}

function ItemList({ items }: { items: DashboardItem[] }) {
  return (
    <ul className="space-y-2">
      {items.map((item) => (
        <li key={`${item.type}-${item.id}`}>
          <ItemRow item={item} />
        </li>
      ))}
    </ul>
  );
}

function ItemRow({ item }: { item: DashboardItem }) {
  const due = item.days_until !== null ? countdown(item.days_until) : null;
  const badge = item.type === "deadline" && item.status in deadlineStatusBadge ? deadlineStatusBadge[item.status as DeadlineStatus] : null;
  // For hearings and meetings the status is the kind ("hearing"); for the rest, the type.
  const label = item.type === "event" ? item.status : item.type;

  return (
    <Link
      href={`/matters/${item.matter.id}`}
      className="block rounded-lg border bg-card p-3 text-sm outline-none transition-colors hover:bg-muted/50 focus-visible:ring-3 focus-visible:ring-ring/50"
    >
      {/* flex-wrap: on a very narrow screen (or 400% zoom) the date drops below instead of pushing the page sideways. */}
      <div className="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
        <div className="min-w-40 flex-1 space-y-1">
          <p className="font-medium [overflow-wrap:anywhere]">
            <span className="mr-1.5 text-xs font-normal uppercase tracking-wide text-muted-foreground">{label}</span>
            {item.title}
          </p>
          <p className="truncate text-xs text-muted-foreground">
            <span className="font-mono">{item.matter.reference}</span> · {item.matter.title}
          </p>
          {item.location && <p className="truncate text-xs text-muted-foreground">{item.location}</p>}
          <div className="flex flex-wrap gap-1.5">
            {badge && <Badge variant={badge.variant}>{badge.label}</Badge>}
            {item.owner === "other_party" && <Badge variant="outline">Other party’s deadline</Badge>}
            {item.assignee && <Badge variant="secondary">{item.assignee}</Badge>}
          </div>
        </div>
        <p className="ml-auto shrink-0 text-right">
          {item.due_on ? (
            <>
              <span className="block font-medium">
                {formatDate(item.due_on, shortDate)}
                {item.starts_at && `, ${clock(item.starts_at)}`}
              </span>
              {due && <span className={cn("text-xs font-medium", due.tone)}>{due.text}</span>}
            </>
          ) : (
            <span className="text-xs font-medium text-destructive">Date missing</span>
          )}
        </p>
      </div>
    </Link>
  );
}

// Same shape as the loaded page (heading + three columns), so nothing jumps when the data arrives.
function DashboardSkeleton() {
  return (
    <LoadingRegion label="Loading your dashboard…" className="space-y-8">
      <div className="space-y-2">
        <Skeleton className="h-8 w-64" />
        <Skeleton className="h-4 w-80 max-w-full" />
      </div>
      <div className="grid gap-6 xl:grid-cols-3">
        {[0, 1, 2].map((column) => (
          <div key={column} className="space-y-3 border-l-4 border-l-muted pl-4">
            <Skeleton className="h-5 w-28" />
            <Skeleton className="h-20 rounded-lg" />
            <Skeleton className="h-20 rounded-lg" />
          </div>
        ))}
      </div>
    </LoadingRegion>
  );
}
