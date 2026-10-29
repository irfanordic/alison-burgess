import type { Metadata } from "next";
import { NewCheckForm } from "./new-check-form";

export const metadata: Metadata = { title: "New conflict check · Alison Burgess" };

export default function NewConflictCheckPage() {
  return (
    <div className="max-w-2xl space-y-6">
      <h1 className="text-2xl font-semibold tracking-tight">New conflict check</h1>
      <NewCheckForm />
    </div>
  );
}
