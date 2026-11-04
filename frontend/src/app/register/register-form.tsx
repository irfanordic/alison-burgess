"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { Field, FormError, SubmitButton } from "@/components/form";
import { PasswordField } from "@/components/password-field";
import { send } from "@/lib/client-api";

export function RegisterForm() {
  const router = useRouter();
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending(true);
    setMessage(null);
    setErrors({});

    const result = await send("POST", "/auth/register", Object.fromEntries(new FormData(event.currentTarget)));

    setPending(false);

    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }

    router.replace("/dashboard");
    router.refresh();
  }

  return (
    <form method="post" onSubmit={submit} className="space-y-4">
      <FormError message={message} />
      <Field label="Firm name" name="firm_name" autoComplete="organization" required autoFocus error={errors.firm_name} />
      <Field label="Your full name" name="name" autoComplete="name" required error={errors.name} />
      <Field label="Email" name="email" type="email" autoComplete="email" required error={errors.email} />
      <PasswordField
        label="Password (at least 12 characters)"
        name="password"
        autoComplete="new-password"
        minLength={12}
        required
        error={errors.password}
      />
      <PasswordField
        label="Confirm password"
        name="password_confirmation"
        autoComplete="new-password"
        minLength={12}
        required
      />
      <SubmitButton pending={pending}>Create account</SubmitButton>
    </form>
  );
}
