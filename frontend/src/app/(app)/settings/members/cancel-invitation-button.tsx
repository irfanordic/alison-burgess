"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { confirmDialog } from "@/components/confirm-dialog";
import { Spinner } from "@/components/loading/spinner";
import { Button } from "@/components/ui/button";
import { send } from "@/lib/client-api";

export function CancelInvitationButton({ id, email }: { id: number; email: string }) {
  const router = useRouter();
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function cancel() {
    if (!(await confirmDialog({ title: `Cancel the invitation to ${email}?`, description: "Their link stops working. You can invite them again later.", confirmLabel: "Cancel invitation", cancelLabel: "Keep it", destructive: true }))) return;
    setPending(true);
    setError(null);
    const result = await send("DELETE", `/api/invitations/${id}`);
    setPending(false);
    if (!result.ok) return setError(result.message);
    router.refresh(); // re-fetch the pending invitations list on the server
  }

  return (
    <div className="flex flex-col items-end gap-1">
      <Button variant="outline" size="sm" onClick={cancel} disabled={pending}>
        {pending && <Spinner />}
        {pending ? "Cancelling…" : "Cancel"}
      </Button>
      {error && <p className="text-xs text-destructive">{error}</p>}
    </div>
  );
}
