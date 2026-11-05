import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { AuthCard } from "@/components/form";
import { ResetPasswordForm } from "./reset-password-form";

export const metadata: Metadata = { title: "Choose a new password · Alison Burgess" };

export default function ResetPasswordPage() {
  return (
    <AuthCard
      title="Choose a new password"
      subtitle={
        <>
          At least 12 characters.{" "}
          <Link href="/forgot-password" className="underline underline-offset-4">
            Need a new link?
          </Link>
        </>
      }
    >
      {/* The token and email come from the link in the email (?token=…&email=…). */}
      <Suspense>
        <ResetPasswordForm />
      </Suspense>
    </AuthCard>
  );
}
