"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { Field, FormError, SubmitButton } from "@/components/form";
import { buttonVariants } from "@/components/ui/button";
import { send } from "@/lib/client-api";

export type AcceptMode = "register" | "join" | "login" | "wrong-user";

type Props = { token: string; email: string; mode: AcceptMode; viewerEmail: string | null };

export function AcceptInvitation({ token, email, mode, viewerEmail }: Props) {
  const router = useRouter();
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  async function accept(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending(true);
    setMessage(null);
    setErrors({});

    const body = mode === "register" ? Object.fromEntries(new FormData(event.currentTarget)) : undefined;
    const result = await send("POST", `/api/invitations/${token}/accept`, body);
    setPending(false);

    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }

    router.replace("/dashboard");
    router.refresh();
  }

  if (mode === "wrong-user") {
    return (
      <p className="text-sm">
        You&apos;re logged in as <strong>{viewerEmail}</strong>, but this invitation is for <strong>{email}</strong>. Log
        out from your dashboard, then open the link again.
      </p>
    );
  }

  if (mode === "login") {
    const next = encodeURIComponent(`/invitations/${token}`);
    return (
      <div className="space-y-3">
        <p className="text-sm">
          You already have an account for <strong>{email}</strong>. Log in to accept.
        </p>
        <Link href={`/login?next=${next}`} className={buttonVariants({ className: "h-9 w-full" })}>
          Log in to accept
        </Link>
      </div>
    );
  }

  return (
    <form method="post" onSubmit={accept} className="space-y-4">
      <FormError message={message} />
      {mode === "register" ? (
        <>
          <Field label="Email" name="email_display" value={email} readOnly disabled />
          <Field label="Your full name" name="name" autoComplete="name" required autoFocus error={errors.name} />
          <Field
            label="Choose a password (at least 12 characters)"
            name="password"
            type="password"
            autoComplete="new-password"
            minLength={12}
            required
            error={errors.password}
          />
          <Field label="Confirm password" name="password_confirmation" type="password" autoComplete="new-password" minLength={12} required />
          <SubmitButton pending={pending}>Create account and join</SubmitButton>
        </>
      ) : (
        <SubmitButton pending={pending}>Join firm</SubmitButton>
      )}
    </form>
  );
}
