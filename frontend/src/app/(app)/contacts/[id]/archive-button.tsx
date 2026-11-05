"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { confirmDialog } from "@/components/confirm-dialog";
import { Button } from "@/components/ui/button";
import { send } from "@/lib/client-api";
import { Spinner } from "@/components/loading/spinner";

export function ArchiveButton({ id, name }: { id: number; name: string }) {
  const router = useRouter();
  const [pending, setPending] = useState(false);

  async function archive() {
    if (!(await confirmDialog({ title: `Archive ${name}?`, description: "They'll be hidden from lists but kept on record.", confirmLabel: "Archive" }))) return;
    setPending(true);
    await send("DELETE", `/api/contacts/${id}`);
    router.push("/contacts");
    router.refresh();
  }

  return (
    <Button variant="outline" className="h-9" onClick={archive} disabled={pending}>
      {pending && <Spinner />}
      {pending ? "Archiving…" : "Archive"}
    </Button>
  );
}
