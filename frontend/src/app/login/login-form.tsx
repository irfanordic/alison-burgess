"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useState, type FormEvent } from "react";
import { Field, FormError, SubmitButton } from "@/components/form";
import { send } from "@/lib/client-api";
import { safeNextPath } from "@/lib/safe-redirect";

type Step = "password" | "two-factor";

export function LoginForm() {
  const router = useRouter();
  const next = safeNextPath(useSearchParams().get("next"));
  const [step, setStep] = useState<Step>("password");
  const [useRecoveryCode, setUseRecoveryCode] = useState(false);
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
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
    <form method="post" onSubmit={submit} className="space-y-4">
      <FormError message={message} />
      <Field label="Email" name="email" type="email" autoComplete="email" required autoFocus error={errors.email} />
      <Field label="Password" name="password" type="password" autoComplete="current-password" required error={errors.password} />
      <SubmitButton pending={pending}>Log in</SubmitButton>
    </form>
  );
}
