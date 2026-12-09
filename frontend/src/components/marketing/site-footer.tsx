import { ArrowUpRight, CircleHelp, Download, GitFork, Globe } from "lucide-react";
import Link from "next/link";
import { Logo } from "./section";
import { FooterReveal } from "./footer-reveal";
import { navItems } from "./site-header";
import "./site-footer.css";

const quickLinks = [
  { label: "GitHub", href: "https://github.com/irfanordic", icon: GitFork },
  { label: "Personal Website", href: "https://irfan.mekiki.tech/", icon: Globe },
  { label: "Downloads", href: "/#downloads", icon: Download },
  { label: "FAQ", href: "/#faq", icon: CircleHelp },
];

const resourceAnchors = ["#downloads", "#security", "#faq"];
const groups = [
  { title: "Product", links: navItems.filter(({ href }) => !resourceAnchors.includes(href)) },
  {
    title: "Account",
    links: [
      { label: "Log in", href: "/login" },
      { label: "Create your firm account", href: "/register" },
    ],
  },
  { title: "Resources", links: navItems.filter(({ href }) => resourceAnchors.includes(href)) },
];

export function SiteFooter() {
  return (
    <FooterReveal>
      <div className="footer-glow" aria-hidden="true" />
      <div className="footer-content">
        <nav className="footer-tiles" aria-label="Quick links" data-footer-enter>
          {quickLinks.map(({ label, href, icon: Icon }) => (
            <Link key={href} href={href} className="footer-tile">
              <Icon className="size-4 shrink-0" aria-hidden="true" />
              <span>{label}</span>
              <ArrowUpRight className="footer-arrow size-4 shrink-0" aria-hidden="true" />
            </Link>
          ))}
        </nav>

        <div className="footer-columns">
          <div className="footer-brand" data-footer-enter>
            <Link href="/" aria-label="Alison Burgess home" className="inline-flex">
              <Logo />
            </Link>
            <p className="mt-4 max-w-72 text-sm leading-relaxed text-muted-foreground">
              Practice management for solo lawyers in estate planning, probate, guardianship and mental-health defense.
            </p>
            <p className="mt-4 text-sm text-muted-foreground">© 2026 Alison Burgess</p>
          </div>

          {groups.map(({ title, links }) => (
            <nav key={title} aria-label={title} data-footer-enter>
              <h2 className="text-lg font-semibold tracking-tight">{title}</h2>
              <ul role="list" className="mt-3 space-y-2 text-sm text-muted-foreground">
                {links.map(({ label, href }) => (
                  <li key={href}>
                    <Link href={href.startsWith("#") ? `/${href}` : href} className="inline-block py-0.5">
                      {label}
                    </Link>
                  </li>
                ))}
              </ul>
            </nav>
          ))}
        </div>

        <p className="footer-notice text-xs leading-relaxed text-muted-foreground">
          Software, not a law firm. Always verify computed deadlines against the governing statute or rule.
        </p>
        <div className="footer-wordmark" aria-hidden="true">
          <span data-footer-enter>Alison Burgess</span>
        </div>
      </div>
    </FooterReveal>
  );
}
