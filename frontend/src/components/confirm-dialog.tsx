"use client";

import { AlertDialog } from "@base-ui/react/alert-dialog";
import { useRef, useState } from "react";
import { createRoot } from "react-dom/client";
import { Button } from "@/components/ui/button";

export type ConfirmOptions = {
  /** The question: "Delete this time entry?" */
  title: string;
  /** What happens next, in plain words. */
  description?: string;
  /** Say what the button does ("Delete", "Issue invoice"), never just "OK". */
  confirmLabel: string;
  cancelLabel?: string;
  /** Red confirm button, for deleting or undoable-only-by-hand actions. */
  destructive?: boolean;
};

/**
 * The app's "Are you sure?", in place of the browser's window.confirm():
 * styled like the app, with buttons that say what they do. Resolves true on confirm,
 * false on Cancel, Escape or a click outside.
 *
 *   if (!(await confirmDialog({ title: "Delete this payment?", confirmLabel: "Delete", destructive: true }))) return;
 *
 * Opens its own small React root, so no provider is needed in the layouts.
 * Focus starts on Cancel: pressing Enter by habit never deletes anything.
 */
export function confirmDialog(options: ConfirmOptions): Promise<boolean> {
  return new Promise((resolve) => {
    const host = document.createElement("div");
    document.body.appendChild(host);
    const root = createRoot(host);
    const finish = (answer: boolean) => {
      resolve(answer);
      // Let the closing animation play, then clean up.
      setTimeout(() => {
        root.unmount();
        host.remove();
      }, 200);
    };
    root.render(<ConfirmDialog {...options} onAnswer={finish} />);
  });
}

function ConfirmDialog({ title, description, confirmLabel, cancelLabel = "Cancel", destructive = false, onAnswer }: ConfirmOptions & { onAnswer: (answer: boolean) => void }) {
  const [open, setOpen] = useState(true);
  const answered = useRef(false);

  function answer(value: boolean) {
    if (answered.current) return;
    answered.current = true;
    setOpen(false);
    onAnswer(value);
  }

  return (
    <AlertDialog.Root open={open} onOpenChange={(next) => !next && answer(false)}>
      <AlertDialog.Portal>
        <AlertDialog.Backdrop className="fixed inset-0 z-50 bg-black/30 transition-opacity duration-150 data-ending-style:opacity-0 data-starting-style:opacity-0 supports-backdrop-filter:backdrop-blur-xs" />
        <AlertDialog.Popup className="fixed top-1/2 left-1/2 z-50 w-[min(26rem,calc(100vw-2rem))] -translate-x-1/2 -translate-y-1/2 space-y-4 rounded-xl border bg-popover p-5 text-sm text-popover-foreground shadow-lg transition duration-150 data-ending-style:scale-95 data-ending-style:opacity-0 data-starting-style:scale-95 data-starting-style:opacity-0">
          <div className="space-y-1.5">
            <AlertDialog.Title className="text-base font-semibold">{title}</AlertDialog.Title>
            {description && <AlertDialog.Description className="text-muted-foreground">{description}</AlertDialog.Description>}
          </div>
          <div className="flex flex-wrap justify-end gap-2">
            <Button variant="outline" className="h-9" onClick={() => answer(false)}>
              {cancelLabel}
            </Button>
            <Button variant={destructive ? "destructive" : "default"} className="h-9" onClick={() => answer(true)}>
              {confirmLabel}
            </Button>
          </div>
        </AlertDialog.Popup>
      </AlertDialog.Portal>
    </AlertDialog.Root>
  );
}
