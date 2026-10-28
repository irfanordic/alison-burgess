import type { Metadata } from "next";
import Link from "next/link";
import { AuthCard } from "@/components/form";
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
      <RegisterForm />
    </AuthCard>
  );
}
