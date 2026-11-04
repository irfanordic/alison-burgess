import type { Metadata } from "next";
import Link from "next/link";
import { AuthCard } from "@/components/form";
import { ForgotPasswordForm } from "./forgot-password-form";

export const metadata: Metadata = { title: "Forgot your password · Alison Burgess" };

export default function ForgotPasswordPage() {
  return (
    <AuthCard
      title="Forgot your password?"
      subtitle={
        <>
          We&apos;ll email you a link to choose a new one.{" "}
          <Link href="/login" className="underline underline-offset-4">
            Back to log in
          </Link>
        </>
      }
    >
      <ForgotPasswordForm />
    </AuthCard>
  );
}
