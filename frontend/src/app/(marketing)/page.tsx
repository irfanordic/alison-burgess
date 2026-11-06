import type { Metadata } from "next";
import { BuiltInStrip } from "@/components/marketing/built-in-strip";
import { DesignGoals } from "@/components/marketing/design-goals";
import { DevApiStatus } from "@/components/marketing/dev-api-status";
import { Faq } from "@/components/marketing/faq";
import { Features } from "@/components/marketing/features";
import { FinalCta } from "@/components/marketing/final-cta";
import { Hero } from "@/components/marketing/hero";
import { HowItWorks } from "@/components/marketing/how-it-works";
import { PracticeAreas } from "@/components/marketing/practice-areas";
import { Pricing } from "@/components/marketing/pricing";
import { Problem } from "@/components/marketing/problem";
import { Security } from "@/components/marketing/security";

export const metadata: Metadata = {
  title: "Alison Burgess · Practice management for Massachusetts solo lawyers",
  description:
    "Matters, court deadlines, conflict checks, time and billing in one place, for solo lawyers in estate planning, probate, guardianship and mental-health defense.",
};

/**
 * The public home page. Each section is its own component in
 * src/components/marketing/, so you can redesign, reorder or remove one
 * without touching the others. Nothing here calls the API, so Next.js can
 * build the whole page once, ahead of time, and serve it instantly
 * (DevApiStatus only renders under `next dev`). The animated pieces live in
 * src/components/magicui/ (blocks found on shoogle.dev; see lesson 32).
 */
export default function Home() {
  return (
    <>
      <Hero />
      <BuiltInStrip />
      <Problem />
      <Features />
      <HowItWorks />
      <PracticeAreas />
      <Security />
      <DesignGoals />
      <Pricing />
      <Faq />
      <FinalCta />
      <DevApiStatus />
    </>
  );
}
