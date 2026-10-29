import type { Metadata } from "next";
import { ContactForm } from "../contact-form";

export const metadata: Metadata = { title: "New contact · Alison Burgess" };

export default function NewContactPage() {
  return (
    <div className="max-w-2xl space-y-6">
      <h1 className="text-2xl font-semibold tracking-tight">New contact</h1>
      <ContactForm />
    </div>
  );
}
