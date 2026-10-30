import type { Metadata } from "next";
import { Suspense } from "react";
import { AuthCard } from "@/components/form";
import { backendGet, getOptionalUser } from "@/lib/server-api";
import type { InvitationPreview } from "@/lib/types";
import { AcceptInvitation, type AcceptMode } from "./accept-invitation";
import { PandaLoader } from "@/components/loading/panda-loader";

export const metadata: Metadata = { title: "Invitation · Alison Burgess" };

export default function InvitationPage({ params }: PageProps<"/invitations/[token]">) {
  return (
    <Suspense fallback={<PandaLoader label="Checking your invitation…" className="flex-1 justify-center" />}>
      <Invitation params={params} />
    </Suspense>
  );
}

async function Invitation({ params }: { params: PageProps<"/invitations/[token]">["params"] }) {
  const { token } = await params;
  const [invitation, viewer] = await Promise.all([
    backendGet<InvitationPreview>(`/api/invitations/${encodeURIComponent(token)}`),
    getOptionalUser(),
  ]);

  if (invitation.status !== 200 || !invitation.data) {
    return (
      <AuthCard title="This invitation can't be used">
        <p className="text-sm text-muted-foreground">
          The link is invalid, has expired, or was already used. Ask the person who invited you to send a new one.
        </p>
      </AuthCard>
    );
  }

  const { firm, email, role, invited_by: invitedBy } = invitation.data;
  const viewerEmail = viewer?.user.email.toLowerCase() ?? null;

  const mode: AcceptMode = viewerEmail
    ? viewerEmail === email
      ? "join"
      : "wrong-user"
    : invitation.data.account_exists
      ? "login"
      : "register";

  return (
    <AuthCard
      title={`Join ${firm.name}`}
      subtitle={
        <>
          {invitedBy} invited <strong>{email}</strong> to join as a <span className="capitalize">{role}</span>.
        </>
      }
    >
      <AcceptInvitation token={token} email={email} mode={mode} viewerEmail={viewerEmail} />
    </AuthCard>
  );
}
