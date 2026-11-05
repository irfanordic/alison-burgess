"use client";

import { useState, type FormEvent } from "react";
import { Field, FormError, SubmitButton } from "@/components/form";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { send } from "@/lib/client-api";

export function ForgotPasswordForm() {
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [sent, setSent] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending(true);
    setMessage(null);
    setErrors({});
    const result = await send<{ message: string }>("POST", "/auth/forgot-password", Object.fromEntries(new FormData(event.currentTarget)));
    setPending(false);

    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }
    // The same words whether or not the address has an account, so this page can't be
    // used to find out who has one.
    setSent(result.data.message);
  }

  if (sent) {
    return (
      <Alert role="status">
        <AlertDescription>{sent}</AlertDescription>
      </Alert>
    );
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-4">
      <FormError message={message} />
      <Field label="Email" name="email" type="email" autoComplete="email" required autoFocus error={errors.email} />
      <SubmitButton pending={pending}>Email me a link</SubmitButton>
    </form>
  );
}
