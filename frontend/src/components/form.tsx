import type { ComponentProps, ReactNode } from "react";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Spinner } from "@/components/loading/spinner";

type FieldProps = ComponentProps<"input"> & {
  label: string;
  name: string;
  error?: string[];
  /** Something to sit inside the right edge of the input, like a show-password button. */
  trailing?: ReactNode;
};

/** Label + input + first validation error from Laravel, wired up for screen readers. */
export function Field({ label, name, error, id, trailing, ...input }: FieldProps) {
  const inputId = id ?? name;
  const errorId = error?.length ? `${inputId}-error` : undefined;

  return (
    <div className="grid gap-1.5">
      <Label htmlFor={inputId}>{label}</Label>
      <div className="relative">
        <Input
          id={inputId}
          name={name}
          aria-invalid={errorId ? true : undefined}
          aria-describedby={errorId}
          className={trailing ? "h-9 pr-9" : "h-9"}
          {...input}
        />
        {trailing && <div className="absolute inset-y-0 right-0 flex items-center pr-1">{trailing}</div>}
      </div>
      {errorId && (
        <p id={errorId} className="text-sm text-destructive">
          {error![0]}
        </p>
      )}
    </div>
  );
}

export function SubmitButton({ pending, children }: { pending: boolean; children: ReactNode }) {
  return (
    <Button type="submit" disabled={pending} className="h-9 w-full">
      {pending && <Spinner />}
      {pending ? "Please wait…" : children}
    </Button>
  );
}

export function FormError({ message }: { message: string | null }) {
  if (!message) return null;
  return (
    <Alert variant="destructive">
      <AlertDescription>{message}</AlertDescription>
    </Alert>
  );
}

export function AuthCard({ title, subtitle, children }: { title: string; subtitle?: ReactNode; children: ReactNode }) {
  return (
    <main className="flex flex-1 items-center justify-center px-4 py-12">
      <div className="w-full max-w-sm space-y-6">
        <div className="space-y-1">
          <p className="text-sm font-medium text-muted-foreground">Alison Burgess</p>
          <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
          {subtitle && <p className="text-sm text-muted-foreground">{subtitle}</p>}
        </div>
        {children}
      </div>
    </main>
  );
}
