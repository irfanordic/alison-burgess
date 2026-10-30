"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { Field, FormError } from "@/components/form";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { get, send, type ApiResult } from "@/lib/client-api";

/**
 * The screen moves through these steps. Fortify only treats 2FA as "on"
 * after the user proves their app works by entering a code (confirm step).
 */
type Step =
  | { name: "off" }
  | { name: "scan"; qrSvg: string; secret: string }
  | { name: "recovery-codes"; codes: string[]; justEnabled: boolean }
  | { name: "on" };

type Success = Extract<ApiResult, { ok: true }>;

/**
 * Each button maps to one Fortify endpoint. Defined once, outside the component,
 * and referred to by name: a function created inside a component is a brand-new
 * object on every render, so comparing or storing it across renders breaks.
 */
const ACTIONS = {
  enable: () => send("POST", "/auth/user/two-factor-authentication"),
  disable: () => send("DELETE", "/auth/user/two-factor-authentication"),
  showCodes: () => get<string[]>("/auth/user/two-factor-recovery-codes"),
  regenerate: () => send("POST", "/auth/user/two-factor-recovery-codes"),
} satisfies Record<string, () => Promise<ApiResult>>;

type ActionName = keyof typeof ACTIONS;

export function TwoFactorSettings({ enabled }: { enabled: boolean }) {
  const router = useRouter();
  const [step, setStep] = useState<Step>(enabled ? { name: "on" } : { name: "off" });
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  // Sensitive actions need a password typed in the last few hours (HTTP 423 otherwise).
  const [awaitingPassword, setAwaitingPassword] = useState<ActionName | null>(null);

  function reset() {
    setMessage(null);
    setErrors({});
  }

  function fail(result: Extract<ApiResult, { ok: false }>) {
    setErrors(result.errors);
    if (!Object.keys(result.errors).length) setMessage(result.message);
  }

  /** Sends a request; if Laravel says "confirm your password first" (423), asks and then retries. */
  async function run(request: () => Promise<ApiResult>, retryAs?: ActionName): Promise<Success | null> {
    reset();
    setPending(true);
    const result = await request();
    setPending(false);

    if (!result.ok && result.status === 423 && retryAs) {
      setAwaitingPassword(retryAs);
      return null;
    }
    if (!result.ok) {
      fail(result);
      return null;
    }
    return result;
  }

  async function confirmPassword(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const { password } = Object.fromEntries(new FormData(event.currentTarget));
    reset();
    setPending(true);
    const result = await send("POST", "/auth/user/confirm-password", { password });
    setPending(false);

    if (!result.ok) return fail(result);

    const retry = awaitingPassword;
    setAwaitingPassword(null);
    if (retry) await continueWith(retry);
  }

  /** Runs a named action, then moves the screen to the right next step. */
  async function continueWith(action: ActionName) {
    const result = await run(ACTIONS[action], action);
    if (!result) return;

    if (action === "enable") {
      const [qr, secret] = await Promise.all([
        get<{ svg: string }>("/auth/user/two-factor-qr-code"),
        get<{ secretKey: string }>("/auth/user/two-factor-secret-key"),
      ]);
      if (!qr.ok) return fail(qr);
      if (!secret.ok) return fail(secret);
      setStep({ name: "scan", qrSvg: qr.data.svg, secret: secret.data.secretKey });
    } else if (action === "disable") {
      setStep({ name: "off" });
      router.refresh();
    } else if (action === "regenerate") {
      await continueWith("showCodes");
    } else if (action === "showCodes") {
      setStep({ name: "recovery-codes", codes: result.data as string[], justEnabled: false });
    }
  }

  async function confirmCode(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const { code } = Object.fromEntries(new FormData(event.currentTarget));
    const result = await run(() => send("POST", "/auth/user/confirmed-two-factor-authentication", { code }));
    if (!result) return;

    const codes = await get<string[]>("/auth/user/two-factor-recovery-codes");
    if (!codes.ok) return fail(codes);
    setStep({ name: "recovery-codes", codes: codes.data, justEnabled: true });
  }

  async function cancelSetup() {
    // Setup was started but never confirmed: remove the unused secret.
    await run(ACTIONS.disable, "disable");
    setStep({ name: "off" });
  }

  // Recovery codes only exist once 2FA is confirmed, so that step counts as "on" too.
  const isOn = step.name === "on" || step.name === "recovery-codes";

  return (
    <Card>
      <CardHeader>
        <div className="flex items-center justify-between gap-2">
          <CardTitle>Two-factor login</CardTitle>
          <Badge variant={isOn ? "default" : "secondary"}>{isOn ? "On" : "Off"}</Badge>
        </div>
        <CardDescription>
          After your password, you&apos;ll also enter a 6-digit code from an authenticator app (Google Authenticator,
          1Password, Authy…). Someone who steals your password still can&apos;t get in.
        </CardDescription>
      </CardHeader>

      <CardContent className="space-y-4">
        <FormError message={message} />

        {awaitingPassword ? (
          <form method="post" onSubmit={confirmPassword} className="space-y-3">
            <p className="text-sm text-muted-foreground">For your security, please confirm your password to continue.</p>
            <Field label="Password" name="password" type="password" autoComplete="current-password" required autoFocus error={errors.password} />
            <div className="flex gap-2">
              <Button type="submit" disabled={pending}>Confirm password</Button>
              <Button type="button" variant="ghost" onClick={() => setAwaitingPassword(null)}>Cancel</Button>
            </div>
          </form>
        ) : step.name === "off" ? (
          <Button onClick={() => continueWith("enable")} disabled={pending}>
            Turn on two-factor login
          </Button>
        ) : step.name === "scan" ? (
          <form method="post" onSubmit={confirmCode} className="space-y-4">
            <ol className="list-decimal space-y-1 pl-5 text-sm">
              <li>Open your authenticator app and scan this QR code.</li>
              <li>Enter the 6-digit code the app shows.</li>
            </ol>
            {/* Rendered as an <img>, so even a malicious SVG couldn't run scripts. */}
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img
              src={`data:image/svg+xml;utf8,${encodeURIComponent(step.qrSvg)}`}
              alt="QR code for your authenticator app"
              className="size-48 rounded-md bg-white p-2"
            />
            <p className="text-sm text-muted-foreground">
              Can&apos;t scan? Enter this key manually: <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-foreground">{step.secret}</code>
            </p>
            <Field label="6-digit code" name="code" inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}" maxLength={6} required autoFocus error={errors.code} />
            <div className="flex gap-2">
              <Button type="submit" disabled={pending}>Confirm and turn on</Button>
              <Button type="button" variant="ghost" onClick={cancelSetup} disabled={pending}>Cancel</Button>
            </div>
          </form>
        ) : step.name === "recovery-codes" ? (
          <div className="space-y-4">
            <p className="text-sm">
              {step.justEnabled && <strong>Two-factor login is on. </strong>}
              Save these recovery codes somewhere safe (a password manager is ideal). Each one works <strong>once</strong> if
              you lose your phone.
            </p>
            <ul className="grid grid-cols-2 gap-2 rounded-md bg-muted p-3 font-mono text-sm">
              {step.codes.map((code) => (
                <li key={code}>{code}</li>
              ))}
            </ul>
            <Button
              onClick={() => {
                setStep({ name: "on" });
                router.refresh();
              }}
            >
              I&apos;ve saved my codes
            </Button>
          </div>
        ) : (
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" onClick={() => continueWith("showCodes")} disabled={pending}>
              Show recovery codes
            </Button>
            <Button variant="outline" onClick={() => continueWith("regenerate")} disabled={pending}>
              Generate new recovery codes
            </Button>
            <Button variant="destructive" onClick={() => continueWith("disable")} disabled={pending}>
              Turn off
            </Button>
          </div>
        )}
      </CardContent>
    </Card>
  );
}
