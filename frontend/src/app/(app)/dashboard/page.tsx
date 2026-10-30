import { ShieldCheck, Users } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { LoadingRegion } from "@/components/loading/skeletons";
import { Badge } from "@/components/ui/badge";
import { Card, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { getCurrentUser } from "@/lib/server-api";

export const metadata: Metadata = { title: "Dashboard · Alison Burgess" };

export default function DashboardPage() {
  return (
    <Suspense fallback={<DashboardSkeleton />}>
      <Dashboard />
    </Suspense>
  );
}

async function Dashboard() {
  const me = await getCurrentUser();
  const canManageTeam = me.abilities.includes("manage-members");

  return (
    <div className="space-y-8">
      <div className="space-y-1">
        <h1 className="text-2xl font-semibold tracking-tight">Welcome, {me.user.name.split(" ")[0]}</h1>
        <p className="text-sm text-muted-foreground">
          You&apos;re working in <strong className="text-foreground">{me.firm?.name}</strong> as{" "}
          <span className="capitalize">{me.role}</span>.
        </p>
      </div>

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

      <section className="space-y-3">
        <h2 className="text-sm font-medium text-muted-foreground">Coming next</h2>
        <p className="text-sm text-muted-foreground">
          Matters, contacts, deadlines, documents, time and billing are on the way.
        </p>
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

function DashboardSkeleton() {
  return (
    <LoadingRegion label="Loading your dashboard…" className="space-y-8">
      <div className="space-y-2">
        <Skeleton className="h-8 w-64" />
        <Skeleton className="h-4 w-80 max-w-full" />
      </div>
      <div className="space-y-3">
        <Skeleton className="h-4 w-24" />
        <div className="grid gap-4 sm:grid-cols-2">
          <Skeleton className="h-24 rounded-xl" />
          <Skeleton className="h-24 rounded-xl" />
        </div>
      </div>
    </LoadingRegion>
  );
}
