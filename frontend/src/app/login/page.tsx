import type { Metadata } from "next";
import Link from "next/link";
import { redirect } from "next/navigation";
import { Suspense } from "react";
import { AuthCard } from "@/components/form";
import { Skeleton } from "@/components/ui/skeleton";
import { safeNextPath } from "@/lib/safe-redirect";
import { getAuthOptions, getOptionalUser } from "@/lib/server-api";
import { GoogleButton } from "./google-button";
import { LoginForm } from "./login-form";

export const metadata: Metadata = { title: "Log in · Alison Burgess" };

export default function LoginPage({ searchParams }: PageProps<"/login">) {
  return (
    <AuthCard
      title="Log in"
      subtitle={
        <>
          New here?{" "}
          <Link href="/register" className="underline underline-offset-4">
            Create your firm account
          </Link>
        </>
      }
    >
      <Suspense>
        <RedirectIfLoggedIn searchParams={searchParams} />
      </Suspense>
      <Suspense fallback={<LoginFormPlaceholder />}>
        <LoginFromUrl searchParams={searchParams} />
      </Suspense>
    </AuthCard>
  );
}

function LoginFormPlaceholder() {
  return (
    <div aria-hidden="true" className="space-y-4">
      <div className="grid gap-1.5">
        <Skeleton className="h-3.5 w-10" />
        <Skeleton className="h-9 w-full" />
      </div>
      <div className="grid gap-1.5">
        <Skeleton className="h-3.5 w-16" />
        <Skeleton className="h-9 w-full" />
      </div>
      <Skeleton className="h-9 w-full" />
      <Skeleton className="h-5 w-36" />
    </div>
  );
}

async function LoginFromUrl({ searchParams }: { searchParams: PageProps<"/login">["searchParams"] }) {
  const params = await searchParams;
  const next = safeNextPath(typeof params.next === "string" ? params.next : null);
  const google = Array.isArray(params.google) ? params.google[0] : params.google;
  const reset = Array.isArray(params.reset) ? params.reset[0] : params.reset;

  return (
    <LoginForm
      key={google}
      next={next}
      google={google}
      passwordWasReset={reset === "done"}
      alternative={google !== "two-factor" && (
        <Suspense>
          <GoogleSignIn next={next} />
        </Suspense>
      )}
    />
  );
}

async function GoogleSignIn({ next }: { next: string }) {
  const options = await getAuthOptions();
  if (!options.google) return null;

  return (
    <>
      <div className="flex items-center gap-3 text-xs text-muted-foreground">
        <span className="h-px flex-1 bg-border" />
        or
        <span className="h-px flex-1 bg-border" />
      </div>
      <GoogleButton next={next} />
    </>
  );
}

/** Already logged in (e.g. an old bookmark)? Skip the form and go where they were headed. */
async function RedirectIfLoggedIn({ searchParams }: { searchParams: PageProps<"/login">["searchParams"] }) {
  const me = await getOptionalUser().catch(() => null);
  if (!me) return null;

  const params = await searchParams;
  redirect(safeNextPath(typeof params.next === "string" ? params.next : null));
}
