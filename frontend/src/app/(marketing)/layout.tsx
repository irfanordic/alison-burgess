import { Hanken_Grotesk, Newsreader } from "next/font/google";
import type { ReactNode } from "react";
import { SiteFooter } from "@/components/marketing/site-footer";
import { SiteHeader } from "@/components/marketing/site-header";

// The wordmark serif from docs/brand.md. Loaded here, not in the root layout,
// so logged-in app pages don't download a font they never use.
const newsreader = Newsreader({
  variable: "--font-newsreader",
  subsets: ["latin"],
});

const hankenGrotesk = Hanken_Grotesk({
  variable: "--font-hanken-grotesk",
  subsets: ["latin"],
  display: "swap",
});

/**
 * The public site: header, footer and the serif font around the marketing
 * pages. "(marketing)" is a route group — the parentheses keep the folder
 * name out of the URL, so (marketing)/page.tsx is still "/".
 */
export default function MarketingLayout({ children }: { children: ReactNode }) {
  return (
    <div className={`${newsreader.variable} ${hankenGrotesk.variable} flex min-h-svh flex-col bg-background text-foreground [--background:#fbf9f4] [--border:#dedbd3] [--card:#fffdfa] [--foreground:#171f2a] [--marketing-header-height:88px] [--muted:#eeeae1] [--muted-foreground:#505b68] [--ring:#22406e] md:[--marketing-header-height:92px]`}>
      <a
        href="#main-content"
        className="sr-only z-50 rounded-md bg-background px-3 py-2 text-sm font-medium shadow ring-2 ring-ring focus:not-sr-only focus:fixed focus:top-2 focus:left-2"
      >
        Skip to main content
      </a>
      <SiteHeader />
      <main id="main-content" tabIndex={-1} className="flex-1 outline-none">
        {children}
      </main>
      <SiteFooter />
    </div>
  );
}
