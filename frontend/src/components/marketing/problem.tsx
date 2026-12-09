import { Boxes, Sparkles, Zap } from "lucide-react";
import Image from "next/image";
import { googleSans } from "./marketing-fonts";
import { ProblemDisclosure } from "./problem-interactions";
import { RevealOnScroll } from "./reveal-on-scroll";
import "./problem.css";

export function Problem() {
  return (
    <section
      id="problem"
      aria-labelledby="problem-heading"
      className={`problem-section scroll-mt-20 bg-white py-12 md:py-20 lg:py-24 ${googleSans.className}`}
    >
      <RevealOnScroll
        className="mx-auto max-w-7xl px-4 md:px-8 xl:px-16"
        selector=":scope > header, :scope > ul > li"
        enterClass="problem-enter"
      >
        <header className="mx-auto mb-12 flex max-w-4xl flex-col items-center gap-4 text-center md:mb-16">
          <span className="rounded-full border border-border px-3 py-1 text-sm">Why casework gets complicated</span>
          <h2 id="problem-heading" className="text-3xl leading-tight font-medium tracking-tight text-balance sm:text-4xl lg:text-5xl">
            One case can live in too many places.
          </h2>
          <p className="max-w-2xl text-base text-muted-foreground md:text-lg">
            When case details are spread across inboxes, folders and spreadsheets, even routine work takes extra steps.
          </p>
        </header>

        <ul className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <li className="relative isolate flex min-h-56 flex-col items-end justify-between overflow-hidden rounded-[1rem] bg-neutral-950 p-6 text-white lg:row-span-2 lg:min-h-0">
            <span aria-hidden className="problem-aurora" />
            <div aria-hidden className="pointer-events-none absolute inset-0 bg-linear-to-t from-black/70 via-black/10 to-transparent" />
            <span className="relative grid size-9 place-items-center rounded-full backdrop-blur-sm">
              <Sparkles aria-hidden className="size-4" />
            </span>
            <p className="relative w-full text-lg font-medium tracking-tight">One case, scattered across tools.</p>
          </li>

          <li className="flex min-h-56 flex-col items-center justify-between gap-6 rounded-[1rem] bg-muted p-6 lg:row-span-2 lg:min-h-0">
            <div className="grid flex-1 place-items-center">
              <Boxes aria-hidden strokeWidth={1} className="size-20" />
            </div>
            <p className="text-center font-medium tracking-tight">
              Folders, spreadsheets, email, and calendars each hold part of the file.
            </p>
          </li>

          <li className="flex min-h-36 flex-col justify-between gap-6 rounded-[1rem] border border-border p-6 lg:min-h-[154px]">
            <p className="text-4xl font-medium tracking-tight">4–6</p>
            <p className="text-sm text-muted-foreground">Tools a single case can span.</p>
          </li>

          <li className="flex min-h-36 rounded-[1rem] bg-muted">
            <ProblemDisclosure
              variant="layers"
              title="The same facts, typed again."
              description="Names, dates, and docket numbers get retyped into each document."
            />
          </li>

          <li className="flex min-h-36 flex-col justify-between gap-6 rounded-[1rem] bg-muted p-6 sm:col-span-2">
            <div className="flex flex-col gap-1">
              <p className="text-4xl font-medium tracking-tight">One matter file</p>
              <p className="text-sm text-muted-foreground">Keep people, documents, deadlines, and time together.</p>
            </div>
            <a
              href="#features"
              className="inline-flex h-7 w-fit items-center rounded-md bg-foreground px-2.5 text-[0.8rem] font-medium text-white transition-colors hover:bg-foreground/80 focus-visible:outline-2 focus-visible:outline-offset-4"
            >
              Explore features
            </a>
          </li>

          <li className="flex min-h-36 flex-col justify-between gap-6 rounded-[1rem] border border-border p-6">
            <div className="flex flex-col gap-1">
              <p className="text-4xl font-medium tracking-tight">1 case</p>
              <p className="text-sm text-muted-foreground">Several people and roles to keep track of.</p>
            </div>
            <div aria-hidden className="flex -space-x-2">
              {[1, 2, 3, 4].map((number) => (
                <Image
                  key={number}
                  src={`/marketing/problem/avatar-${number}.webp`}
                  alt=""
                  width={32}
                  height={32}
                  unoptimized
                  className="size-8 rounded-full border-2 border-muted object-cover"
                />
              ))}
            </div>
          </li>

          <li className="flex min-h-36 rounded-[1rem] bg-muted lg:col-span-2">
            <ProblemDisclosure
              variant="component"
              title="Deadlines counted by hand."
              description="A holiday can change which business day a hearing falls on."
            />
          </li>

          <li className="relative isolate flex min-h-36 flex-col justify-between gap-8 overflow-hidden rounded-[1rem] bg-neutral-950 p-6 text-white sm:col-span-2 lg:col-span-1">
            <Image
              src="/marketing/problem/accent.webp"
              alt=""
              fill
              sizes="(min-width: 1280px) 276px, (min-width: 1024px) 25vw, 100vw"
              className="object-cover"
            />
            <div aria-hidden className="absolute inset-0 bg-linear-to-t from-black/80 via-black/20 to-transparent" />
            <span className="relative grid size-9 place-items-center rounded-full bg-white/15 backdrop-blur-sm">
              <Zap aria-hidden className="size-4" />
            </span>
            <div className="relative flex flex-col gap-1">
              <p className="text-lg font-medium tracking-tight">Hours that never reach an invoice.</p>
              <p className="text-sm text-white/80">Time recorded in notes and calendars takes work to piece together.</p>
            </div>
          </li>
        </ul>
      </RevealOnScroll>
    </section>
  );
}
