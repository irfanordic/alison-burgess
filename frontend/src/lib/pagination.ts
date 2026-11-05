// Page links for the API's paginated lists. Laravel sends 25 (or 50) rows at a time;
// without these links, everything after the first page is unreachable.

/** A `?page=` value from the URL → a safe page number (1 when missing or junk). */
export function pageParam(value: string | string[] | undefined): number {
  const page = typeof value === "string" && /^\d+$/.test(value) ? Number(value) : 1;
  return page >= 1 ? page : 1;
}

/**
 * `/matters?status=open&q=rivera` + page 3 → `/matters?status=open&q=rivera&page=3`.
 * Keeps the list's filters, drops empty ones, and leaves `page` off for page 1 (the clean URL).
 */
export function pageHref(path: string, filters: Record<string, string | null | undefined>, page: number): string {
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(filters)) {
    if (value && key !== "page") params.set(key, value);
  }
  if (page > 1) params.set("page", String(page));
  const query = params.toString();
  return query ? `${path}?${query}` : path;
}

/** "Showing 26–50 of 112 matters", or "No matters on page 9" past the end. */
export function pageSummary(page: number, perPage: number, total: number, noun: string): string {
  const first = (page - 1) * perPage + 1;
  if (first > total) return `No ${noun} on page ${page}`;
  return `Showing ${first}–${Math.min(page * perPage, total)} of ${total} ${noun}`;
}
