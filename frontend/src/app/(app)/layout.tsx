import { Scale } from "lucide-react";
import Link from "next/link";
import { Suspense, type ReactNode } from "react";
import { GlobalSearch } from "@/components/app-shell/global-search";
import { MobileNav } from "@/components/app-shell/mobile-nav";
import { NavLinks } from "@/components/app-shell/nav-links";
import { ReminderBell } from "@/components/app-shell/reminder-bell";
import { UserMenu } from "@/components/app-shell/user-menu";
import { TimerWidget } from "@/components/time/timer-widget";
import { Skeleton } from "@/components/ui/skeleton";
import { backendGet, getCurrentUser } from "@/lib/server-api";
import type { ReminderFeed, RunningTimer } from "@/lib/types";

/**
 * The shell around every logged-in page: sidebar (desktop), slide-over menu
 * (mobile) and a top bar with the account menu. The static frame renders
 * instantly; the parts that depend on who's logged in stream in.
 *
 * getCurrentUser() also redirects visitors to /login — a convenience for the
 * whole group. The real protection is still the backend checking every request.
 */
export default function AppLayout({ children }: { children: ReactNode }) {
  return (
    <div className="flex min-h-svh w-full">
      {/* The first thing Tab reaches: jump past the sidebar's links straight to the page (WCAG 2.4.1). */}
      <a
        href="#main-content"
        className="sr-only z-50 rounded-md bg-background px-3 py-2 text-sm font-medium shadow ring-2 ring-ring focus:not-sr-only focus:fixed focus:top-2 focus:left-2"
      >
        Skip to main content
      </a>
      <aside className="hidden w-60 shrink-0 flex-col gap-6 border-r bg-sidebar p-4 md:flex">
        <Link href="/dashboard" className="flex items-center gap-2 px-2 font-semibold">
          <Scale className="size-5" aria-hidden />
          Alison Burgess
        </Link>
        <Suspense fallback={<NavSkeleton />}>
          <SidebarNav />
        </Suspense>
      </aside>

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex h-14 items-center justify-between gap-2 border-b px-4 md:px-8">
          <Suspense fallback={<Skeleton className="h-5 w-40" />}>
            <TopBar />
          </Suspense>
        </header>
        <main id="main-content" tabIndex={-1} className="mx-auto w-full max-w-5xl flex-1 px-4 py-8 outline-none md:px-8">
          {children}
        </main>
      </div>
    </div>
  );
}

async function SidebarNav() {
  const me = await getCurrentUser();
  return <NavLinks abilities={me.abilities} />;
}

async function TopBar() {
  const [me, reminders, timer] = await Promise.all([
    getCurrentUser(),
    backendGet<ReminderFeed>("/api/reminders"),
    backendGet<{ data: RunningTimer | null }>("/api/timer"),
  ]);
  const firmName = me.firm?.name ?? "No firm";

  return (
    <>
      <div className="flex min-w-0 items-center gap-1">
        <MobileNav firmName={firmName} abilities={me.abilities} />
        <p className="truncate text-sm font-medium">{firmName}</p>
      </div>
      <div className="flex min-w-0 flex-1 items-center justify-end gap-1">
        <GlobalSearch />
        <TimerWidget initial={timer.data?.data ?? null} />
        <ReminderBell initial={reminders.data ?? { unread_count: 0, data: [] }} />
        <UserMenu name={me.user.name} email={me.user.email} role={me.role} />
      </div>
    </>
  );
}

function NavSkeleton() {
  return (
    <div className="flex flex-col gap-2">
      {Array.from({ length: 6 }, (_, i) => (
        <Skeleton key={i} className="h-7 w-full" />
      ))}
    </div>
  );
}
