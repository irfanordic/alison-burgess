import { Building2, CheckCircle2, Circle, FileText, FolderKanban, Search, User } from "lucide-react";
import type { Metadata } from "next";
import Form from "next/form";
import Link from "next/link";
import { Suspense, type ReactNode } from "react";
import { Skeleton } from "@/components/ui/skeleton";
import { Input } from "@/components/ui/input";
import { formatDate, shortDate } from "@/lib/dates";
import { backendGet } from "@/lib/server-api";
import type { SearchResults } from "@/lib/types";

export const metadata: Metadata = { title: "Search · Alison Burgess" };

type SearchParams = PageProps<"/search">["searchParams"];

export default function SearchPage({ searchParams }: PageProps<"/search">) {
  return (
    <div className="space-y-6">
      <h1 className="text-2xl font-semibold tracking-tight">Search</h1>
      <Suspense fallback={<ResultsSkeleton />}>
        <SearchBody searchParams={searchParams} />
      </Suspense>
    </div>
  );
}

async function SearchBody({ searchParams }: { searchParams: SearchParams }) {
  const params = await searchParams;
  const q = typeof params.q === "string" ? params.q.trim() : "";

  return (
    <div className="space-y-6">
      <Form action="/search" role="search" aria-label="Search everything" className="relative max-w-lg">
        <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden />
        <Input
          name="q"
          type="search"
          defaultValue={q}
          minLength={2}
          maxLength={100}
          required
          autoFocus={!q}
          placeholder="Name, docket number, document or task"
          aria-label="Search contacts, matters, documents and tasks"
          className="h-10 pl-8"
        />
      </Form>
      {q.length >= 2 ? (
        <Results q={q} />
      ) : (
        <p className="text-sm text-muted-foreground">
          Type at least 2 letters. Searches contacts, matters (title, reference, docket number), documents and tasks.
        </p>
      )}
    </div>
  );
}

async function Results({ q }: { q: string }) {
  const { status, data } = await backendGet<SearchResults>(`/api/search?${new URLSearchParams({ q })}`);

  if (status === 429) {
    return <p className="text-sm text-destructive">That&apos;s a lot of searches in a minute. Please wait a moment and try again.</p>;
  }
  if (!data) {
    return <p className="text-sm text-destructive">Couldn&apos;t search just now. Please try again.</p>;
  }

  const total = data.contacts.length + data.matters.length + data.documents.length + data.tasks.length;
  if (total === 0) {
    return (
      <div className="rounded-lg border border-dashed p-10 text-center text-sm text-muted-foreground">
        Nothing matches &ldquo;{data.query}&rdquo;.
      </div>
    );
  }

  const all = (path: string) => `${path}?${new URLSearchParams({ q: data.query })}`;

  return (
    <div className="grid gap-6 md:grid-cols-2">
      <Group title="Matters" count={data.matters.length} seeAll={all("/matters")}>
        {data.matters.map((matter) => (
          <Row key={matter.id} href={`/matters/${matter.id}`} icon={<FolderKanban aria-hidden />}>
            <span className="font-medium">{matter.title}</span>
            <span className="text-xs text-muted-foreground">
              {matter.reference}
              {matter.docket_number && <> · Docket {matter.docket_number}</>}
              {matter.status === "closed" && <> · Closed</>}
            </span>
          </Row>
        ))}
      </Group>

      <Group title="Contacts" count={data.contacts.length} seeAll={all("/contacts")}>
        {data.contacts.map((contact) => (
          <Row
            key={contact.id}
            href={`/contacts/${contact.id}`}
            icon={contact.type === "person" ? <User aria-label="Person" /> : <Building2 aria-label="Organization" />}
          >
            <span className="font-medium">{contact.name}</span>
            {contact.email && <span className="text-xs text-muted-foreground">{contact.email}</span>}
          </Row>
        ))}
      </Group>

      <Group title="Documents" count={data.documents.length}>
        {data.documents.map((document) => (
          <Row key={document.id} href={`/matters/${document.matter.id}`} icon={<FileText aria-hidden />}>
            <span className="font-medium">{document.name}</span>
            <span className="text-xs text-muted-foreground">
              {document.matter.reference} · {document.matter.title}
              {document.folder && <> · {document.folder}</>}
            </span>
          </Row>
        ))}
      </Group>

      <Group title="Tasks" count={data.tasks.length}>
        {data.tasks.map((task) => (
          <Row
            key={task.id}
            href={`/matters/${task.matter.id}`}
            icon={task.done ? <CheckCircle2 aria-label="Done" /> : <Circle aria-label="Open" />}
          >
            <span className={task.done ? "font-medium text-muted-foreground line-through" : "font-medium"}>{task.title}</span>
            <span className="text-xs text-muted-foreground">
              {task.matter.reference} · {task.matter.title}
              {task.due_on && <> · Due {formatDate(task.due_on, shortDate)}</>}
            </span>
          </Row>
        ))}
      </Group>
    </div>
  );
}

function Group({ title, count, seeAll, children }: { title: string; count: number; seeAll?: string; children: ReactNode }) {
  if (count === 0) return null;
  const headingId = `search-${title.toLowerCase()}`;

  return (
    <section aria-labelledby={headingId} className="space-y-2">
      <div className="flex items-baseline justify-between">
        <h2 id={headingId} className="text-sm font-medium text-muted-foreground">
          {title}
        </h2>
        {seeAll && count >= 5 && (
          <Link href={seeAll} className="text-xs underline underline-offset-4">
            See all
          </Link>
        )}
      </div>
      <ul className="divide-y rounded-lg border">{children}</ul>
    </section>
  );
}

function Row({ href, icon, children }: { href: string; icon: ReactNode; children: ReactNode }) {
  return (
    <li>
      <Link href={href} className="flex items-start gap-3 px-3 py-2.5 hover:bg-muted focus-visible:bg-muted focus-visible:outline-none">
        <span className="mt-0.5 text-muted-foreground [&_svg]:size-4">{icon}</span>
        <span className="flex min-w-0 flex-col gap-0.5 text-sm [overflow-wrap:anywhere]">{children}</span>
      </Link>
    </li>
  );
}

function ResultsSkeleton() {
  return (
    <div className="space-y-6" aria-busy="true" aria-label="Searching…">
      <Skeleton className="h-10 w-full max-w-lg" />
      <div className="grid gap-6 md:grid-cols-2">
        {Array.from({ length: 2 }, (_, i) => (
          <Skeleton key={i} className="h-40 w-full" />
        ))}
      </div>
    </div>
  );
}
