import Link from "next/link";
import { Container, Logo } from "./section";
import { navItems } from "./site-header";

export function SiteFooter() {
  return (
    <footer className="border-t bg-muted/40">
      <Container className="grid gap-10 py-14 md:grid-cols-[1.5fr_1fr_1fr]">
        <div className="space-y-4">
          <Logo />
          <p className="max-w-sm text-sm text-muted-foreground">
            Practice management for solo lawyers in estate planning, probate, guardianship and mental-health defense.
          </p>
        </div>

        <nav aria-label="Product">
          <h2 className="text-sm font-medium">Product</h2>
          <ul className="mt-4 space-y-2.5 text-sm text-muted-foreground">
            {navItems.map((item) => (
              <li key={item.href}>
                <a href={item.href} className="hover:text-foreground">
                  {item.label}
                </a>
              </li>
            ))}
          </ul>
        </nav>

        <nav aria-label="Account">
          <h2 className="text-sm font-medium">Account</h2>
          <ul className="mt-4 space-y-2.5 text-sm text-muted-foreground">
            <li>
              <Link href="/login" className="hover:text-foreground">
                Log in
              </Link>
            </li>
            <li>
              <Link href="/register" className="hover:text-foreground">
                Create your firm account
              </Link>
            </li>
          </ul>
        </nav>
      </Container>

      <Container className="flex flex-col gap-2 border-t py-6 text-xs text-muted-foreground md:flex-row md:justify-between">
        <p>© 2026 Alison Burgess</p>
        <p>Software, not a law firm. Always verify computed deadlines against the governing statute or rule.</p>
      </Container>
    </footer>
  );
}
