import { Building2, Plus, Search, User } from "lucide-react";
import type { Metadata } from "next";
import Form from "next/form";
import Link from "next/link";
import { Suspense } from "react";
import { TableSkeleton } from "@/components/loading/skeletons";
import { buttonVariants } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { backendGet } from "@/lib/server-api";
import type { Contact, Paginated } from "@/lib/types";

export const metadata: Metadata = { title: "Contacts · Alison Burgess" };

type SearchParams = PageProps<"/contacts">["searchParams"];

export default function ContactsPage({ searchParams }: PageProps<"/contacts">) {
  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div className="space-y-1">
          <h1 className="text-2xl font-semibold tracking-tight">Contacts</h1>
          <p className="text-sm text-muted-foreground">Clients, family members, doctors, courts — everyone your firm deals with.</p>
        </div>
        <Link href="/contacts/new" className={buttonVariants({ className: "h-9" })}>
          <Plus /> New contact
        </Link>
      </div>
      <Suspense fallback={<TableSkeleton label="Loading contacts…" toolbar columns={[{ label: "Name" }, { label: "Email", className: "hidden sm:table-cell" }, { label: "Phone", className: "hidden md:table-cell" }, { label: "City", className: "hidden md:table-cell" }]} />}>
        <ContactList searchParams={searchParams} />
      </Suspense>
    </div>
  );
}

async function ContactList({ searchParams }: { searchParams: SearchParams }) {
  const params = await searchParams;
  const q = typeof params.q === "string" ? params.q : "";
  const page = typeof params.page === "string" ? params.page : "1";

  const query = new URLSearchParams({ page, ...(q ? { q } : {}) });
  const { data } = await backendGet<Paginated<Contact>>(`/api/contacts?${query}`);

  if (!data) {
    return <p className="text-sm text-destructive">Couldn&apos;t load contacts. Please refresh.</p>;
  }

  const pageLink = (target: number) => `/contacts?${new URLSearchParams({ page: String(target), ...(q ? { q } : {}) })}`;

  return (
    <div className="space-y-4">
      {/* A plain GET form: works without JavaScript, and <Form> adds client-side navigation. */}
      <Form action="/contacts" className="relative max-w-sm">
        <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden />
        <Input name="q" type="search" defaultValue={q} placeholder="Search by name or email" aria-label="Search contacts" className="h-9 pl-8" />
      </Form>

      {data.data.length === 0 ? (
        <div className="rounded-lg border border-dashed p-10 text-center text-sm text-muted-foreground">
          {q ? <>No contacts match &ldquo;{q}&rdquo;.</> : "No contacts yet. Add your first client, court or doctor."}
        </div>
      ) : (
        <div className="overflow-x-auto rounded-lg border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Name</TableHead>
                <TableHead className="hidden sm:table-cell">Email</TableHead>
                <TableHead className="hidden md:table-cell">Phone</TableHead>
                <TableHead className="hidden md:table-cell">City</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {data.data.map((contact) => (
                <TableRow key={contact.id}>
                  <TableCell>
                    <Link href={`/contacts/${contact.id}`} className="flex items-center gap-2 font-medium hover:underline">
                      {contact.type === "person" ? (
                        <User className="size-4 text-muted-foreground" aria-label="Person" />
                      ) : (
                        <Building2 className="size-4 text-muted-foreground" aria-label="Organization" />
                      )}
                      {contact.display_name}
                    </Link>
                  </TableCell>
                  <TableCell className="hidden text-muted-foreground sm:table-cell">{contact.email ?? "—"}</TableCell>
                  <TableCell className="hidden text-muted-foreground md:table-cell">{contact.phone ?? "—"}</TableCell>
                  <TableCell className="hidden text-muted-foreground md:table-cell">
                    {[contact.city, contact.state].filter(Boolean).join(", ") || "—"}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}

      {data.meta.last_page > 1 && (
        <nav aria-label="Pagination" className="flex items-center justify-between text-sm">
          <span className="text-muted-foreground">
            Page {data.meta.current_page} of {data.meta.last_page} · {data.meta.total} contacts
          </span>
          <div className="flex gap-2">
            {data.meta.current_page > 1 && (
              <Link href={pageLink(data.meta.current_page - 1)} className={buttonVariants({ variant: "outline", size: "sm" })}>
                Previous
              </Link>
            )}
            {data.meta.current_page < data.meta.last_page && (
              <Link href={pageLink(data.meta.current_page + 1)} className={buttonVariants({ variant: "outline", size: "sm" })}>
                Next
              </Link>
            )}
          </div>
        </nav>
      )}
    </div>
  );
}
