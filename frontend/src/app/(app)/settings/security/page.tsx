import type { Metadata } from "next";
import { Suspense } from "react";
import { getCurrentUser } from "@/lib/server-api";
import { TwoFactorSettings } from "./two-factor-settings";
import { CardsSkeleton } from "@/components/loading/skeletons";

export const metadata: Metadata = { title: "Security · Alison Burgess" };

export default function SecurityPage() {
  return (
    <div className="max-w-2xl space-y-6">
      <div className="space-y-1">
        <h1 className="text-2xl font-semibold tracking-tight">Security</h1>
        <p className="text-sm text-muted-foreground">Protect your account and your clients&apos; data.</p>
      </div>
      <Suspense fallback={<CardsSkeleton label="Loading security settings…" cards={1} />}>
        <SecuritySettings />
      </Suspense>
    </div>
  );
}

async function SecuritySettings() {
  const me = await getCurrentUser();
  return <TwoFactorSettings enabled={me.user.two_factor_enabled} />;
}
