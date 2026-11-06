import type { Metadata } from "next";
import { Suspense } from "react";
import { CardsSkeleton } from "@/components/loading/skeletons";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { backendGet, getCurrentUser } from "@/lib/server-api";
import type { Team } from "@/lib/types";
import { CancelInvitationButton } from "./cancel-invitation-button";
import { InviteForm } from "./invite-form";

export const metadata: Metadata = { title: "Team · Alison Burgess" };

const dateFormat = new Intl.DateTimeFormat("en-US", { month: "short", day: "numeric", year: "numeric" });

export default function MembersPage() {
  return (
    <div className="max-w-3xl space-y-6">
      <div className="space-y-1">
        <h1 className="text-2xl font-semibold tracking-tight">Team</h1>
        <p className="text-sm text-muted-foreground">Who can work in your firm, and what they can do.</p>
      </div>
      <Suspense fallback={<CardsSkeleton label="Loading your team…" />}>
        <TeamSettings />
      </Suspense>
    </div>
  );
}

async function TeamSettings() {
  const [me, team] = await Promise.all([getCurrentUser(), backendGet<Team>("/api/members")]);
  const canManage = me.abilities.includes("manage-members");

  if (!team.data) {
    return <p className="text-sm text-destructive">Couldn&apos;t load your team. Please refresh.</p>;
  }

  return (
    <div className="space-y-6">
      {canManage && (
        <Card>
          <CardHeader>
            <CardTitle>Invite someone</CardTitle>
            <CardDescription>They&apos;ll get an email with a link that works once and expires in 7 days.</CardDescription>
          </CardHeader>
          <CardContent>
            <InviteForm />
          </CardContent>
        </Card>
      )}

      <Card>
        <CardHeader>
          <CardTitle>Members</CardTitle>
        </CardHeader>
        <CardContent>
          <ul className="divide-y">
            {team.data.members.map((member) => (
              <li key={member.id} className="flex items-center justify-between gap-3 py-3">
                <div className="min-w-0">
                  <p className="truncate text-sm font-medium">
                    {member.name}
                    {member.id === me.user.id && <span className="text-muted-foreground"> (you)</span>}
                  </p>
                  <p className="truncate text-sm text-muted-foreground">{member.email}</p>
                </div>
                <Badge variant={member.role === "owner" ? "default" : "secondary"} className="capitalize">
                  {member.role}
                </Badge>
              </li>
            ))}
          </ul>
        </CardContent>
      </Card>

      {team.data.invitations && team.data.invitations.length > 0 && (
        <Card>
          <CardHeader>
            <CardTitle>Pending invitations</CardTitle>
          </CardHeader>
          <CardContent>
            <ul className="divide-y">
              {team.data.invitations.map((invitation) => (
                <li key={invitation.id} className="flex items-center justify-between gap-3 py-3">
                  <div className="min-w-0">
                    <p className="truncate text-sm font-medium">{invitation.email}</p>
                    <p className="text-sm text-muted-foreground">
                      Invited by {invitation.invited_by} · expires {dateFormat.format(new Date(invitation.expires_at))}
                    </p>
                  </div>
                  <div className="flex shrink-0 items-center gap-2">
                    <Badge variant="outline" className="capitalize">
                      {invitation.role}
                    </Badge>
                    <CancelInvitationButton id={invitation.id} email={invitation.email} />
                  </div>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      )}
    </div>
  );
}
