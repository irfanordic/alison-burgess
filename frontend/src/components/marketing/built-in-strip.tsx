import {
  CalendarX2,
  Download,
  Fingerprint,
  Gavel,
  HandCoins,
  HeartHandshake,
  Mail,
  Scale,
  UserCheck,
} from "lucide-react";
import { Marquee } from "@/components/magicui/marquee";

/*
 * Where most SaaS pages put a row of customer logos. We have no customers yet,
 * and fake logos would be deceptive (see lesson 31), so the strip lists real,
 * shipped details instead. Block: Magic UI Marquee, via shoogle.dev.
 */
const details = [
  { icon: CalendarX2, label: "Massachusetts court holidays" },
  { icon: Gavel, label: "Business-day commitment clocks" },
  { icon: Scale, label: "CPCS court-appointed billing" },
  { icon: HandCoins, label: "Flat fee + hourly on one invoice" },
  { icon: UserCheck, label: "Conflict checks with near matches" },
  { icon: HeartHandshake, label: "Pro bono that can't be billed" },
  { icon: Mail, label: "Gmail filing" },
  { icon: Fingerprint, label: "Two-factor sign-in" },
  { icon: Download, label: "Full CSV + ZIP export" },
];

export function BuiltInStrip() {
  return (
    <section aria-labelledby="built-in-heading" className="border-y border-navy/10 bg-background py-8">
      <h2 id="built-in-heading" className="text-center text-xs font-semibold tracking-[0.18em] text-muted-foreground uppercase">
        The details general practice software misses, built in
      </h2>
      <div className="relative mt-5">
        <Marquee pauseOnHover className="[--duration:50s] [--gap:0.75rem]">
          <ul className="flex shrink-0 gap-(--gap)">
            {details.map(({ icon: Icon, label }) => (
              <li
                key={label}
                className="flex items-center gap-2 rounded-full border border-navy/10 bg-paper px-4 py-2 text-sm whitespace-nowrap"
              >
                <Icon className="size-4 text-brass-ink" aria-hidden />
                {label}
              </li>
            ))}
          </ul>
        </Marquee>
        {/* Fade the ends so items slide in and out instead of being cut off. */}
        <div aria-hidden className="pointer-events-none absolute inset-y-0 left-0 w-16 bg-linear-to-r from-background md:w-40" />
        <div aria-hidden className="pointer-events-none absolute inset-y-0 right-0 w-16 bg-linear-to-l from-background md:w-40" />
      </div>
    </section>
  );
}
