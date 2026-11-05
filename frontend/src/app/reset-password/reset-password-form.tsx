"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useState, type FormEvent } from "react";
import { FormError, SubmitButton } from "@/components/form";
import { PasswordField } from "@/components/password-field";
import { send } from "@/lib/client-api";

export function ResetPasswordForm() {
  const router = useRouter();
  const params = useSearchParams();
  const token = params.get("token") ?? "";
  const email = params.get("email") ?? "";
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending(true);
    setMessage(null);
    setErrors({});
    const form = Object.fromEntries(new FormData(event.currentTarget));
    const result = await send("POST", "/auth/reset-password", { ...form, token, email });
    setPending(false);

    if (!result.ok) {
      setErrors(result.errors);
      // An old or already-used link comes back as an error on "email".
      if (result.errors.email) setMessage("This link has expired or was already used. Ask for a new one.");
      else if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }
    router.replace("/login?reset=done");
  }

  if (!token || !email) {
    return <FormError message="This link is incomplete. Open the link from the email again, or ask for a new one." />;
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-4">
      <FormError message={message} />
      <p className="text-sm text-muted-foreground">
        For <strong className="text-foreground">{email}</strong>
      </p>
      <PasswordField label="New password" name="password" autoComplete="new-password" minLength={12} required autoFocus error={errors.password} />
      <PasswordField label="Type it again" name="password_confirmation" autoComplete="new-password" minLength={12} required />
      <SubmitButton pending={pending}>Save new password</SubmitButton>
    </form>
  );
}
