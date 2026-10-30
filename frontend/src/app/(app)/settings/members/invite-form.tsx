"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { Field, FormError } from "@/components/form";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { send } from "@/lib/client-api";
import { Spinner } from "@/components/loading/spinner";

type Created = { data: { email: string }; accept_url: string };

export function InviteForm() {
  const router = useRouter();
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [created, setCreated] = useState<Created | null>(null);
  const [copied, setCopied] = useState(false);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    setPending(true);
    setMessage(null);
    setErrors({});
    setCopied(false);

    const result = await send<Created>("POST", "/api/invitations", Object.fromEntries(new FormData(form)));
    setPending(false);

    if (!result.ok) {
      setErrors(result.errors);
      if (!Object.keys(result.errors).length) setMessage(result.message);
      return;
    }

    setCreated(result.data);
    form.reset();
    router.refresh(); // re-fetch the pending invitations list on the server
  }

  async function copyLink() {
    if (!created) return;
    await navigator.clipboard.writeText(created.accept_url);
    setCopied(true);
  }

  return (
    <div className="space-y-4">
      <form method="post" onSubmit={submit} className="grid gap-3 sm:grid-cols-[1fr_10rem_auto] sm:items-end">
        <Field label="Email" name="email" type="email" autoComplete="off" required error={errors.email} />
        <div className="grid gap-1.5">
          <Label htmlFor="role">Role</Label>
          <select
            id="role"
            name="role"
            defaultValue="paralegal"
            aria-invalid={errors.role ? true : undefined}
            className="h-9 rounded-lg border border-input bg-transparent px-2.5 text-sm outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 dark:bg-input/30"
          >
            <option value="paralegal">Paralegal</option>
            <option value="lawyer">Lawyer</option>
          </select>
        </div>
        <Button type="submit" disabled={pending} className="h-9">
          {pending && <Spinner />}
          {pending ? "Sending…" : "Send invitation"}
        </Button>
        {errors.role && <p className="text-sm text-destructive sm:col-span-3">{errors.role[0]}</p>}
      </form>

      <FormError message={message} />

      {created && (
        <Alert>
          <AlertTitle>Invitation sent to {created.data.email}</AlertTitle>
          <AlertDescription className="space-y-2">
            <p>We emailed them a link. You can also copy it now — it won&apos;t be shown again.</p>
            <div className="flex gap-2">
              <Input readOnly value={created.accept_url} aria-label="Invitation link" className="h-9 font-mono text-xs" onFocus={(e) => e.currentTarget.select()} />
              <Button type="button" variant="outline" className="h-9" onClick={copyLink}>
                {copied ? "Copied" : "Copy"}
              </Button>
            </div>
          </AlertDescription>
        </Alert>
      )}
    </div>
  );
}
