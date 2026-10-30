import { Building2, User } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { DetailSkeleton } from "@/components/loading/skeletons";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { groupRolesByMatter } from "@/lib/matters";
import { backendGet, getCurrentUser } from "@/lib/server-api";
import type { ConflictCheck, ConflictHit } from "@/lib/types";
import { DecisionBadge } from "../decision-badge";
import { DecisionForm } from "./decision-form";

export const metadata: Metadata = { title: "Conflict check · Alison Burgess" };

const timeFormat = new Intl.DateTimeFormat("en-US", { dateStyle: "medium", timeStyle: "short" });

const strengthStyle: Record<ConflictHit["strength"], string> = {
  exact: "bg-red-100 text-red-900 dark:bg-red-950 dark:text-red-200",
  strong: "bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200",
  possible: "bg-muted text-muted-foreground",
};

export default function ConflictCheckPage({ params }: PageProps<"/conflicts/[id]">) {
  return (
    <Suspense fallback={<DetailSkeleton label="Loading the conflict check…" className="max-w-3xl" />}>
      <CheckDetail params={params} />
    </Suspense>
  );
}

async function CheckDetail({ params }: { params: PageProps<"/conflicts/[id]">["params"] }) {
  const { id } = await params;
  if (!/^\d+$/.test(id)) notFound();

  const [{ status, data }, me] = await Promise.all([
    backendGet<{ data: ConflictCheck }>(`/api/conflict-checks/${id}`),
    getCurrentUser(),
  ]);
  if (status === 404 || !data) notFound();

  const check = data.data;
  const canDecide = me.abilities.includes("decide-conflicts");

  return (
    <div className="max-w-3xl space-y-6">
      <div className="space-y-1">
        <Link href="/conflicts" className="text-sm text-muted-foreground hover:underline">
          ← Conflict checks
        </Link>
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h1 className="text-2xl font-semibold tracking-tight">{check.subject || "Conflict check"}</h1>
          <DecisionBadge decision={check.decision} />
        </div>
        <p className="text-sm text-muted-foreground">
          Run by {check.created_by} on {timeFormat.format(new Date(check.created_at))} · {check.hit_count}{" "}
          {check.hit_count === 1 ? "match" : "matches"}. Results are saved exactly as found at that time.
        </p>
      </div>

      {check.results?.map(({ party, hits }, index) => (
        <Card key={index}>
          <CardHeader>
            <CardTitle className="text-base">
              {party.name}
              {party.email && <span className="ml-2 text-sm font-normal text-muted-foreground">{party.email}</span>}
            </CardTitle>
          </CardHeader>
          <CardContent>
            {hits.length === 0 ? (
              <p className="text-sm text-muted-foreground">No matches among your firm&apos;s contacts.</p>
            ) : (
              <ul className="divide-y">
                {hits.map((hit) => (
                  <li key={hit.contact_id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                    <div className="min-w-0">
                      <Link href={`/contacts/${hit.contact_id}`} className="flex items-center gap-2 text-sm font-medium hover:underline">
                        {hit.type === "person" ? <User className="size-4 text-muted-foreground" aria-hidden /> : <Building2 className="size-4 text-muted-foreground" aria-hidden />}
                        {hit.display_name}
                        {hit.archived && <Badge variant="outline">Former / archived</Badge>}
                      </Link>
                      <p className="text-xs text-muted-foreground">
                        Matched on {hit.matched_on}
                        {hit.matched_on !== "name" && <>: &ldquo;{hit.matched_value}&rdquo;</>}
                      </p>
                      {hit.matters && hit.matters.length > 0 && (
                        <ul className="mt-1 space-y-0.5 text-xs">
                          {groupRolesByMatter(hit.matters, (matter) => matter.role).map((matter) => (
                            <li key={matter.reference}>
                              <strong>{matter.roles.join(", ")}</strong> in <span className="font-mono">{matter.reference}</span> {matter.title}
                              {matter.status === "closed" && <span className="text-muted-foreground"> (closed)</span>}
                            </li>
                          ))}
                        </ul>
                      )}
                    </div>
                    <Badge className={`capitalize ${strengthStyle[hit.strength]}`}>{hit.strength}</Badge>
                  </li>
                ))}
              </ul>
            )}
          </CardContent>
        </Card>
      ))}

      <Card>
        <CardHeader>
          <CardTitle className="text-base">Decision</CardTitle>
        </CardHeader>
        <CardContent>
          {check.decision ? (
            <div className="space-y-2 text-sm">
              <DecisionBadge decision={check.decision} />
              <p className="text-muted-foreground">
                Decided by {check.decided_by} on {check.decided_at && timeFormat.format(new Date(check.decided_at))}
              </p>
              {check.decision_note && <p className="whitespace-pre-wrap">{check.decision_note}</p>}
            </div>
          ) : canDecide ? (
            <DecisionForm checkId={check.id} />
          ) : (
            <p className="text-sm text-muted-foreground">A lawyer or the firm owner needs to review these results and record a decision.</p>
          )}
        </CardContent>
      </Card>
    </div>
  );
}
