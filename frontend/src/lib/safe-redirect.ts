/**
 * Where to go after login, from a ?next= value — but only inside this app.
 *
 * Without this check, a phishing link like /login?next=https://evil.example
 * would send people to an attacker's site right after they log in (an
 * "open redirect"). "//evil.example" and "/\evil.example" are also treated by
 * browsers as other sites, so they're rejected too.
 */
export function safeNextPath(next: string | null | undefined, fallback = "/dashboard"): string {
  if (!next || !next.startsWith("/") || next.startsWith("//") || next.startsWith("/\\")) {
    return fallback;
  }
  return next;
}
