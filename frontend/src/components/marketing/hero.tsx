import { ArrowUpRight, Globe, Laptop } from "lucide-react";
import Image from "next/image";
import Link from "next/link";
import { HeroArtwork } from "./hero-artwork";
import "./hero.css";

export function Hero() {
  return (
    <section
      aria-labelledby="marketing-title"
      className="relative isolate flex flex-col overflow-hidden bg-white lg:h-[calc(100svh_-_var(--marketing-header-height))] lg:min-h-[calc(50rem_-_var(--marketing-header-height))]"
    >
      <div aria-hidden="true" className="marketing-hero-watermark">Practice</div>

      <div className="pointer-events-none relative z-10 mx-auto flex w-full max-w-7xl flex-1 flex-col items-start justify-between gap-8 px-4 py-8 sm:px-6 lg:px-8 lg:pt-12">
        <div className="pointer-events-auto flex w-full max-w-xl flex-col items-start gap-6">
          <h1
            id="marketing-title"
            className="marketing-hero-heading marketing-hero-enter max-w-xl text-[2.625rem] leading-none font-medium tracking-tight text-balance min-[375px]:text-5xl md:text-6xl lg:text-7xl xl:w-[39rem] xl:max-w-none"
          >
            A clearer way to run your law practice.
          </h1>

          <div className="marketing-hero-enter flex w-full flex-col gap-5 border-t pt-5 [--hero-delay:75ms]">
            <div className="flex items-center gap-4">
              <div aria-hidden="true" className="flex -space-x-3">
                <span className="flex size-12 items-center justify-center rounded-full bg-navy text-white ring-2 ring-white">
                  <Laptop className="size-5" />
                </span>
                <span className="flex size-12 items-center justify-center rounded-full bg-muted text-navy ring-2 ring-white">
                  <Globe className="size-5" />
                </span>
              </div>
              <p className="text-sm text-muted-foreground">Offline desktop app<br />and web app</p>
            </div>

            <p className="max-w-md text-base text-muted-foreground">
              Manage <strong className="font-semibold text-foreground">matters, court deadlines, and billing</strong> in one workspace built for Massachusetts solo lawyers.
            </p>
          </div>

          <a
            href="#downloads"
            className="marketing-hero-enter group mt-2 inline-flex items-center gap-2 rounded-full [--hero-delay:150ms] focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
          >
            <span className="flex h-12 items-center rounded-full border border-foreground bg-foreground px-6 text-base font-medium text-white transition-colors group-hover:bg-white group-hover:text-foreground">
              Desktop downloads
            </span>
            <span aria-hidden="true" className="grid size-12 shrink-0 place-items-center rounded-full border bg-white transition-colors group-hover:border-foreground group-hover:bg-foreground group-hover:text-white">
              <ArrowUpRight className="size-5 transition-transform duration-300 motion-safe:group-hover:rotate-45" />
            </span>
          </a>
        </div>

        <Link
          href="/register"
          className="marketing-hero-enter pointer-events-auto group flex gap-4 rounded-3xl [--hero-delay:225ms] focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring sm:gap-6"
        >
          <div className="relative size-28 shrink-0 overflow-hidden rounded-3xl bg-navy sm:size-32">
            <Image src="/brand/alison-burgess-app-icon.svg" alt="" fill sizes="(min-width: 640px) 128px, 112px" />
            <span aria-hidden="true" className="absolute top-2 right-2 grid size-8 place-items-center rounded-full bg-white text-foreground shadow-xs group-hover:bg-foreground group-hover:text-white">
              <ArrowUpRight className="size-4 transition-transform duration-300 motion-safe:group-hover:rotate-45" />
            </span>
          </div>
          <div className="flex flex-col items-start justify-between gap-3 py-1">
            <span className="text-xl leading-tight tracking-tight sm:text-2xl">Start in<br />your browser</span>
            <span className="text-xs font-medium underline underline-offset-4 group-hover:text-muted-foreground">Create a web account</span>
          </div>
        </Link>
      </div>

      <div className="pointer-events-none relative z-0 h-96 sm:h-128 lg:absolute lg:inset-x-0 lg:bottom-0 lg:h-[calc((100%_+_var(--marketing-header-height))_*_0.75)] xl:h-[calc((100%_+_var(--marketing-header-height))_*_5_/_6)]">
        <div className="mx-auto flex h-full w-full max-w-7xl justify-center px-4 sm:px-6 lg:justify-end lg:px-8">
          <HeroArtwork />
        </div>
      </div>
    </section>
  );
}
