"use client";

import { Mail, RefreshCw, Unplug } from "lucide-react";
import { useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import { confirmDialog } from "@/components/confirm-dialog";
import { FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { send } from "@/lib/client-api";
import type { GmailStatus } from "@/lib/types";

const timeFormat = new Intl.DateTimeFormat("en-US", { dateStyle: "medium", timeStyle: "short", timeZone: "America/New_York" });

/** What the backend's /gmail/callback redirect means (?gmail=…). */
const OUTCOMES: Record<string, { text: string; error?: boolean }> = {
  connected: { text: "Gmail connected. We’re checking for emails with the people on your open matters. Suggestions appear on each matter shortly." },
  denied: { text: "You cancelled on Google’s page, so nothing was connected.", error: true },
  permission: { text: "Google didn’t give us permission to read your email. Try again and leave the Gmail box ticked on Google’s page.", error: true },
  expired: { text: "That connection attempt expired or didn’t start from this page. Please try again.", error: true },
  error: { text: "Something went wrong while talking to Google. Please try again.", error: true },
};

export function GmailConnection({ initial }: { initial: GmailStatus }) {
  const router = useRouter();
  const outcome = OUTCOMES[useSearchParams().get("gmail") ?? ""];
  const [pending, setPending] = useState<"connect" | "sync" | "disconnect" | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const { account } = initial;

  async function connect() {
    setPending("connect");
    setError(null);
    const result = await send<{ url: string }>("POST", "/api/gmail/connect");
    if (!result.ok) {
      setPending(null);
      return setError(result.message);
    }
    // Off to Google's consent page; Google sends the browser back to us afterwards.
    window.location.assign(result.data.url);
  }

  async function syncNow() {
    setPending("sync");
    setError(null);
    const result = await send<{ message: string }>("POST", "/api/gmail/sync");
    setPending(null);
    if (!result.ok) return setError(result.message);
    setNotice("Checking for new emails. New suggestions appear on your matters in a minute or two.");
  }

  async function disconnect() {
    if (!(await confirmDialog({ title: "Disconnect Gmail?", description: "Emails already filed on matters stay. Suggestions you haven’t filed are deleted.", confirmLabel: "Disconnect", destructive: true }))) return;
    setPending("disconnect");
    setError(null);
    const result = await send("DELETE", "/api/gmail");
    setPending(null);
    if (!result.ok) return setError(result.message);
    setNotice(null);
    router.replace("/settings/email");
    router.refresh();
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex flex-wrap items-center gap-2 text-base">
          <Mail className="size-4" aria-hidden /> Gmail
          {initial.driver === "fake" && <Badge variant="secondary">Demo mailbox: not real Gmail</Badge>}
        </CardTitle>
        <CardDescription>Only you see your mailbox. An email becomes visible to your team only when you file it on a matter.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-4 text-sm">
        {outcome && (
          <Alert variant={outcome.error ? "destructive" : "default"} role="status">
            <AlertDescription>{outcome.text}</AlertDescription>
          </Alert>
        )}
        <FormError message={error} />
        {notice && <p role="status" className="text-muted-foreground">{notice}</p>}

        {!initial.available ? (
          <p className="text-muted-foreground">Gmail isn’t set up on this server yet. Ask whoever runs the app to add the Google sign-in keys.</p>
        ) : account ? (
          <>
            <dl className="grid gap-3 sm:grid-cols-2">
              <div>
                <dt className="text-xs text-muted-foreground">Connected mailbox</dt>
                <dd className="font-medium">{account.email}</dd>
              </div>
              <div>
                <dt className="text-xs text-muted-foreground">Last checked</dt>
                <dd>{account.last_synced_at ? timeFormat.format(new Date(account.last_synced_at)) : "Not yet"}</dd>
              </div>
            </dl>

            {account.needs_reconnect && (
              <Alert variant="destructive">
                <AlertDescription>
                  Google stopped accepting our access (it was removed in your Google account, or your password changed). Reconnect to keep emails
                  coming in.
                </AlertDescription>
              </Alert>
            )}

            <div className="flex flex-wrap gap-2">
              {account.needs_reconnect ? (
                <Button onClick={connect} disabled={pending !== null} className="h-9">
                  {pending === "connect" ? <Spinner /> : <Mail />} Reconnect Gmail
                </Button>
              ) : (
                <Button variant="outline" onClick={syncNow} disabled={pending !== null} className="h-9">
                  {pending === "sync" ? <Spinner /> : <RefreshCw />} Check now
                </Button>
              )}
              <Button variant="outline" onClick={disconnect} disabled={pending !== null} className="h-9">
                {pending === "disconnect" ? <Spinner /> : <Unplug />} Disconnect
              </Button>
            </div>
            <p className="text-xs text-muted-foreground">We check for new emails every 15 minutes.</p>
          </>
        ) : (
          <>
            <ul className="list-disc space-y-1 pl-5">
              <li>We only look for emails to or from people on your <strong>open matters</strong>. The rest of your mailbox is never downloaded.</li>
              <li>Matching emails are <strong>suggested</strong> on the matter. You decide whether to file each one.</li>
              <li>Read-only: the app can’t send, delete or change anything in your Gmail.</li>
              <li>Disconnect any time. That deletes our access straight away.</li>
            </ul>
            <Button onClick={connect} disabled={pending !== null} className="h-9">
              {pending === "connect" ? <Spinner /> : <Mail />} Connect Gmail
            </Button>
          </>
        )}
      </CardContent>
    </Card>
  );
}
