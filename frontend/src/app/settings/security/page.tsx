import type { Metadata } from "next";
import { Suspense } from "react";
import { getCurrentUser } from "@/lib/server-api";
import { TwoFactorSettings } from "./two-factor-settings";

export const metadata: Metadata = { title: "Security · Alison Burgess" };

export default function SecurityPage() {
  return (
    <main className="mx-auto w-full max-w-2xl flex-1 space-y-6 px-4 py-10">
      <div className="space-y-1">
        <h1 className="text-2xl font-semibold tracking-tight">Security</h1>
        <p className="text-sm text-muted-foreground">Protect your account and your clients&apos; data.</p>
      </div>
      <Suspense fallback={<p className="text-sm text-muted-foreground">Loading…</p>}>
        <SecuritySettings />
      </Suspense>
    </main>
  );
}

async function SecuritySettings() {
  const me = await getCurrentUser();
  return <TwoFactorSettings enabled={me.user.two_factor_enabled} />;
}
