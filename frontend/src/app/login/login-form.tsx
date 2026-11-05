"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useState, type FormEvent, type ReactNode } from "react";
import { Field, FormError, SubmitButton } from "@/components/form";
import { PasswordField } from "@/components/password-field";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { send } from "@/lib/client-api";
import { safeNextPath } from "@/lib/safe-redirect";

type Step = "password" | "two-factor";

/** What to tell people when "Continue with Google" sends them back here (?google=…). */
const GOOGLE_OUTCOMES: Record<string, string> = {
  "no-account":
    "There's no account here for that Google address. Log in with your password, or ask your firm's owner to invite that address.",
  unverified: "Google hasn't verified that address yet, so we can't use it to log in.",
  denied: "Google sign-in was cancelled.",
  expired: "That Google sign-in took too long or was already used. Please try again.",
  unavailable: "Google sign-in isn't set up on this server yet.",
  error: "We couldn't reach Google just now. Please try again.",
};

export function LoginForm({ alternative }: { alternative?: ReactNode }) {
  const router = useRouter();
  const searchParams = useSearchParams();
  const next = safeNextPath(searchParams.get("next"));
  const google = searchParams.get("google");
  // Google already proved who they are; with two-factor on, only the code is left.
  const [step, setStep] = useState<Step>(google === "two-factor" ? "two-factor" : "password");
  const [useRecoveryCode, setUseRecoveryCode] = useState(false);
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(google ? (GOOGLE_OUTCOMES[google] ?? null) : null);
  const passwordWasReset = searchParams.get("reset") === "done";
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = Object.fromEntries(new FormData(event.currentTarget));
    setPending(true);
    setMessage(null);
    setErrors({});

    const result =
      step === "password"
        ? await send<{ two_factor: boolean }>("POST", "/auth/login", form)
        : await send("POST", "/auth/two-factor-challenge", form);

    setPending(false);

    if (!result.ok && result.status === 409) {
      // Already logged in (e.g. an old tab): just continue to where they were going.
      router.replace(next);
      router.refresh();
      return;
    }

    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }

    if (step === "password" && (result.data as { two_factor: boolean }).two_factor) {
      setStep("two-factor");
      return;
    }

    router.replace(next);
    router.refresh();
  }

  if (step === "two-factor") {
    return (
      <form method="post" onSubmit={submit} className="space-y-4" key={useRecoveryCode ? "recovery" : "code"}>
        <p className="text-sm text-zinc-600 dark:text-zinc-400">
          {useRecoveryCode
            ? "Enter one of your saved recovery codes."
            : "Enter the 6-digit code from your authenticator app."}
        </p>
        <FormError message={message} />
        {useRecoveryCode ? (
          <Field label="Recovery code" name="recovery_code" autoComplete="one-time-code" required error={errors.recovery_code} />
        ) : (
          <Field
            label="Authentication code"
            name="code"
            inputMode="numeric"
            autoComplete="one-time-code"
            pattern="[0-9]{6}"
            maxLength={6}
            required
            autoFocus
            error={errors.code}
          />
        )}
        <SubmitButton pending={pending}>Verify</SubmitButton>
        <button
          type="button"
          onClick={() => setUseRecoveryCode((v) => !v)}
          className="block text-sm text-zinc-600 underline underline-offset-4 dark:text-zinc-400"
        >
          {useRecoveryCode ? "Use an authenticator code instead" : "Use a recovery code instead"}
        </button>
      </form>
    );
  }

  return (
    <div className="space-y-4">
      <form method="post" onSubmit={submit} className="space-y-4">
        {passwordWasReset && !message && (
          <Alert role="status">
            <AlertDescription>Your password was changed. Log in with the new one.</AlertDescription>
          </Alert>
        )}
        <FormError message={message} />
        <Field label="Email" name="email" type="email" autoComplete="email" required autoFocus error={errors.email} />
        <PasswordField label="Password" name="password" autoComplete="current-password" required error={errors.password} />
        <SubmitButton pending={pending}>Log in</SubmitButton>
        <Link href="/forgot-password" className="block text-sm text-muted-foreground underline underline-offset-4">
          Forgot your password?
        </Link>
      </form>
      {alternative && (
        <>
          <div className="flex items-center gap-3 text-xs text-muted-foreground">
            <span className="h-px flex-1 bg-border" />
            or
            <span className="h-px flex-1 bg-border" />
          </div>
          {alternative}
        </>
      )}
    </div>
  );
}
