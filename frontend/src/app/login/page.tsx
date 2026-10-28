import type { Metadata } from "next";
import Link from "next/link";
import { AuthCard } from "@/components/form";
import { LoginForm } from "./login-form";

export const metadata: Metadata = { title: "Log in · Alison Burgess" };

export default function LoginPage() {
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
      <LoginForm />
    </AuthCard>
  );
}
