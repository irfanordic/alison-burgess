"use client";

import { RotateCcw } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { confirmDialog } from "@/components/confirm-dialog";
import { FormError } from "@/components/form";
import { Spinner } from "@/components/loading/spinner";
import { Button } from "@/components/ui/button";
import { send } from "@/lib/client-api";

/** Cases come back (an appeal, a post-decree motion). The old closing reason stays in the audit log. */
export function ReopenMatterButton({ matterId }: { matterId: number }) {
  const router = useRouter();
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);

  async function reopen() {
    if (!(await confirmDialog({ title: "Reopen this matter?", description: "Its deadlines and tasks come back to the dashboard and can be changed again.", confirmLabel: "Reopen matter" }))) return;
    setPending(true);
    setMessage(null);
    const result = await send("POST", `/api/matters/${matterId}/reopen`);
    setPending(false);
    if (!result.ok) {
      setMessage(result.message);
      return;
    }
    router.refresh();
  }

  return (
    <div className="space-y-2">
      <FormError message={message} />
      <Button variant="outline" className="h-9" disabled={pending} onClick={() => void reopen()}>
        {pending ? <Spinner /> : <RotateCcw />}
        Reopen matter
      </Button>
    </div>
  );
}
