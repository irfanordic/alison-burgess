import type { Metadata } from "next";
import Link from "next/link";
import { redirect } from "next/navigation";
import { Suspense } from "react";
import { AuthCard } from "@/components/form";
import { getOptionalUser } from "@/lib/server-api";
import { RegisterForm } from "./register-form";

export const metadata: Metadata = { title: "Create your firm account · Alison Burgess" };

export default function RegisterPage() {
  return (
    <AuthCard
      title="Create your firm account"
      subtitle={
        <>
          Already have an account?{" "}
          <Link href="/login" className="underline underline-offset-4">
            Log in
          </Link>
        </>
      }
    >
      <Suspense>
        <RedirectIfLoggedIn />
      </Suspense>
      <RegisterForm />
    </AuthCard>
  );
}

async function RedirectIfLoggedIn() {
  if (await getOptionalUser()) redirect("/dashboard");
  return null;
}
