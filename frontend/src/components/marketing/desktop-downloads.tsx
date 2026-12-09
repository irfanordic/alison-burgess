import { AppWindow, Download, Package } from "lucide-react";
import { Container, CtaLink } from "./section";

function installerUrl(value: string | undefined) {
  try {
    const url = new URL(value ?? "");
    if (url.protocol === "https:" && !url.username && !url.password) {
      return url.href;
    }
  } catch {
    // An absent or malformed setting leaves this installer unavailable.
  }

  return undefined;
}

export function DesktopDownloads() {
  const installers = [
    {
      name: "Windows",
      requirements: "Windows 11 25H2 · x64 · .exe",
      icon: AppWindow,
      href: installerUrl(process.env.ALISON_DESKTOP_WINDOWS_URL),
    },
    {
      name: "Fedora",
      requirements: "Fedora Workstation 44 · x64 · .rpm",
      icon: Package,
      href: installerUrl(process.env.ALISON_DESKTOP_FEDORA_URL),
    },
  ];

  return (
    <section id="downloads" aria-labelledby="downloads-title" className="scroll-mt-20 border-b bg-background py-12 sm:py-16">
      <Container className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.7fr)] lg:items-center lg:gap-12">
        <div>
          <h2 id="downloads-title" className="font-serif text-4xl leading-none font-medium tracking-tight text-balance sm:text-5xl">
            Your practice, offline.
          </h2>
          <p className="mt-3 max-w-md text-muted-foreground text-pretty">
            Install Alison Burgess on your computer to manage matters, deadlines, and billing without an internet connection.
          </p>
        </div>
        <ul className="grid gap-4 sm:grid-cols-2">
          {installers.map(({ name, requirements, icon: Icon, href }) => (
            <li key={name} className="flex min-w-0 flex-col items-start rounded-2xl border bg-card p-5 sm:p-6">
              <Icon className="size-5 text-navy" aria-hidden="true" />
              <h3 className="mt-3 text-lg font-semibold">{name}</h3>
              <p className="mt-1 grow text-sm text-muted-foreground">{requirements}</p>
              <div className="mt-5 flex min-h-11 items-center">
                {href ? (
                  <CtaLink href={href} variant="secondary">
                    <Download className="size-4" aria-hidden="true" /> Download for {name}
                  </CtaLink>
                ) : (
                  <p className="text-sm font-medium text-muted-foreground">Coming soon</p>
                )}
              </div>
            </li>
          ))}
        </ul>
      </Container>
    </section>
  );
}
