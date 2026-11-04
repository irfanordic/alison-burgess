import type { Metadata } from "next";
import Link from "next/link";
import { redirect } from "next/navigation";
import { Suspense } from "react";
import { AuthCard } from "@/components/form";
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
      {/* LoginForm reads ?next= from the URL, which is only known at request time. */}
      <Suspense>
        <RedirectIfLoggedIn searchParams={searchParams} />
        <LoginWithOptions searchParams={searchParams} />
      </Suspense>
    </AuthCard>
  );
}

/** The form, plus "Continue with Google" when the server has Google sign-in set up. */
async function LoginWithOptions({ searchParams }: { searchParams: PageProps<"/login">["searchParams"] }) {
  const [options, params] = await Promise.all([getAuthOptions(), searchParams]);
  const next = safeNextPath(typeof params.next === "string" ? params.next : null);

  return <LoginForm alternative={options.google ? <GoogleButton next={next} /> : null} />;
}

/** Already logged in (e.g. an old bookmark)? Skip the form and go where they were headed. */
async function RedirectIfLoggedIn({ searchParams }: { searchParams: PageProps<"/login">["searchParams"] }) {
  const [me, params] = await Promise.all([getOptionalUser(), searchParams]);
  if (me) redirect(safeNextPath(typeof params.next === "string" ? params.next : null));
  return null;
}
