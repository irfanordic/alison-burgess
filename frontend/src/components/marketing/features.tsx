import { ArrowRight, CalendarClock, ReceiptText, Workflow } from "lucide-react";
import Image from "next/image";
import { googleSans } from "./marketing-fonts";
import { RevealOnScroll } from "./reveal-on-scroll";
import "./features.css";

const features = [
  {
    icon: CalendarClock,
    title: "Court deadlines",
    description: "Count business days, skip Massachusetts legal holidays, and review the rule behind each calculated date.",
    link: "See how deadlines work",
    href: "#deadline-workflow",
  },
  {
    icon: Workflow,
    title: "Matter stages",
    description: "Move matters through stages that fit your practice, from intake to closing.",
    link: "Explore practice areas",
    href: "#practice-areas",
  },
  {
    icon: ReceiptText,
    title: "Time and billing",
    description: "Turn tracked time, flat fees, and court costs into an invoice, then see what’s been paid.",
    link: "See the billing workflow",
    href: "#billing-workflow",
  },
];

export function Features() {
  return (
    <section
      id="features"
      aria-labelledby="features-heading"
      className={`features-section scroll-mt-16 overflow-x-clip bg-white ${googleSans.className}`}
    >
      <RevealOnScroll
        className="mx-auto flex w-full max-w-7xl flex-col gap-10 px-4 py-10 sm:py-16 lg:gap-14 lg:px-8 lg:py-20 xl:px-16"
        selector="header > *, figure, li"
        enterClass="feature-enter"
      >
        <header className="flex flex-col items-start gap-4">
          <span className="rounded-full border border-border px-3 py-1 text-sm">Features</span>
          <h2 id="features-heading" className="text-3xl leading-tight font-medium xl:text-4xl">
            Everything a matter needs, in one place.
          </h2>
          <p className="max-w-xl text-base text-muted-foreground lg:text-lg">
            See what’s due, where each matter stands, and what’s ready to bill in one workspace for your practice.
          </p>
        </header>

        <div className="grid items-center gap-8 md:grid-cols-2 lg:gap-12">
          <figure className="overflow-hidden rounded-[1rem]">
            <Image
              src="/marketing/features-dashboard.webp"
              width={1128}
              height={960}
              sizes="(min-width: 1280px) 552px, (min-width: 1024px) calc((100vw - 112px) / 2), (min-width: 768px) calc((100vw - 64px) / 2), calc(100vw - 32px)"
              alt="Alison Burgess dashboard preview showing sample matters, court deadlines, and billing."
              className="block h-auto w-full"
            />
          </figure>

          <ul className="flex min-w-0 flex-col gap-8 lg:gap-12">
            {features.map(({ icon: Icon, title, description, link, href }) => (
              <li key={href} className="flex items-start gap-4">
                <span className="shrink-0 rounded-[0.75rem] border border-border p-3">
                  <Icon aria-hidden className="size-6" />
                </span>
                <div className="flex min-w-0 flex-col items-start gap-4 pt-1">
                  <div className="flex flex-col gap-1">
                    <h3 className="text-lg font-medium">{title}</h3>
                    <p className="text-base text-muted-foreground">{description}</p>
                  </div>
                  <a
                    href={href}
                    className="group inline-flex items-center gap-1.5 rounded-sm text-sm font-medium text-blue-600 hover:text-blue-700 hover:underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600"
                  >
                    {link}
                    <ArrowRight aria-hidden className="size-4 motion-safe:transition-transform motion-safe:duration-200 motion-safe:group-hover:translate-x-1" />
                  </a>
                </div>
              </li>
            ))}
          </ul>
        </div>
      </RevealOnScroll>
    </section>
  );
}
