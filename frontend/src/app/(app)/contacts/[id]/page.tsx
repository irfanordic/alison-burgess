import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { DetailSkeleton } from "@/components/loading/skeletons";
import { Badge } from "@/components/ui/badge";
import { groupRolesByMatter } from "@/lib/matters";
import { backendGet } from "@/lib/server-api";
import type { Contact } from "@/lib/types";
import { ContactForm } from "../contact-form";
import { ArchiveButton } from "./archive-button";

export const metadata: Metadata = { title: "Contact · Alison Burgess" };

export default function ContactPage({ params }: PageProps<"/contacts/[id]">) {
  return (
    <Suspense fallback={<DetailSkeleton label="Loading the contact…" className="max-w-2xl" />}>
      <ContactDetail params={params} />
    </Suspense>
  );
}

async function ContactDetail({ params }: { params: PageProps<"/contacts/[id]">["params"] }) {
  const { id } = await params;
  if (!/^\d+$/.test(id)) notFound();

  const { status, data } = await backendGet<{ data: Contact }>(`/api/contacts/${id}`);
  // 404 covers both "doesn't exist" and "belongs to another firm" — the API doesn't say which.
  if (status === 404 || !data) notFound();

  const contact = data.data;

  return (
    <div className="max-w-2xl space-y-6">
      <div className="space-y-1">
        <Link href="/contacts" className="text-sm text-muted-foreground hover:underline">
          ← Contacts
        </Link>
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h1 className="flex items-center gap-2 text-2xl font-semibold tracking-tight">
            {contact.display_name}
            {contact.archived_at && <Badge variant="secondary">Archived</Badge>}
          </h1>
          {!contact.archived_at && <ArchiveButton id={contact.id} name={contact.display_name} />}
        </div>
        {contact.aliases.length > 0 && (
          <p className="text-sm text-muted-foreground">Also known as {contact.aliases.join(", ")}</p>
        )}
      </div>
      {contact.matters && contact.matters.length > 0 && (
        <section className="space-y-2 rounded-lg border p-4">
          <h2 className="text-sm font-medium">Matters</h2>
          <ul className="divide-y">
            {groupRolesByMatter(contact.matters, (matter) => matter.role_label ?? matter.role).map((matter) => (
              <li key={matter.reference} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                <Link href={`/matters/${matter.matter_id}`} className="hover:underline">
                  <span className="mr-2 font-mono text-xs text-muted-foreground">{matter.reference}</span>
                  {matter.title}
                </Link>
                <span className="flex items-center gap-1">
                  {matter.roles.map((role) => (
                    <Badge key={role} variant="secondary">
                      {role}
                    </Badge>
                  ))}
                  {matter.status === "closed" && <Badge variant="outline">Closed</Badge>}
                </span>
              </li>
            ))}
          </ul>
        </section>
      )}

      {/* key: remount the form with fresh defaults after a save */}
      <ContactForm key={contact.updated_at} contact={contact} />
    </div>
  );
}
