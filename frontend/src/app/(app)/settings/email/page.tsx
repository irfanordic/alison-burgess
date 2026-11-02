import type { Metadata } from "next";
import { Suspense } from "react";
import { CardsSkeleton } from "@/components/loading/skeletons";
import { backendGet } from "@/lib/server-api";
import type { GmailStatus } from "@/lib/types";
import { GmailConnection } from "./gmail-connection";

export const metadata: Metadata = { title: "Email · Alison Burgess" };

export default function EmailSettingsPage() {
  return (
    <div className="max-w-2xl space-y-6">
      <div className="space-y-1">
        <h1 className="text-2xl font-semibold tracking-tight">Email</h1>
        <p className="text-sm text-muted-foreground">
          Connect your Gmail, and emails with the people on your matters show up on those matters for you to file.
        </p>
      </div>
      <Suspense fallback={<CardsSkeleton label="Loading your email connection…" cards={1} lines={4} />}>
        <Connection />
      </Suspense>
    </div>
  );
}

async function Connection() {
  const { data } = await backendGet<GmailStatus>("/api/gmail");

  return <GmailConnection initial={data ?? { available: false, driver: "google", account: null }} />;
}
