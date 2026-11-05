import Link from "next/link";
import { buttonVariants } from "@/components/ui/button";
import { pageHref, pageSummary } from "@/lib/pagination";

type Props = {
  /** The list page's path, e.g. "/matters". */
  path: string;
  /** The filters in the current URL, kept on every page link. */
  filters?: Record<string, string | null | undefined>;
  page: number;
  lastPage: number;
  perPage: number;
  total: number;
  /** Plural, lower case: "matters". */
  noun: string;
};

/** "Showing 26–50 of 112 matters" with Previous / Next. Hidden when everything fits on one page. */
export function Pagination({ path, filters = {}, page, lastPage, perPage, total, noun }: Props) {
  const pastEnd = page > lastPage && total > 0;
  if (lastPage <= 1 && !pastEnd) return null;

  return (
    <nav aria-label="Pagination" className="flex flex-wrap items-center justify-between gap-2 text-sm">
      <span className="text-muted-foreground">{pageSummary(page, perPage, total, noun)}</span>
      <div className="flex gap-2">
        {pastEnd ? (
          <Link href={pageHref(path, filters, 1)} className={buttonVariants({ variant: "outline", size: "sm" })}>
            Back to the first page
          </Link>
        ) : (
          <>
            {page > 1 && (
              <Link href={pageHref(path, filters, page - 1)} rel="prev" className={buttonVariants({ variant: "outline", size: "sm" })}>
                Previous
              </Link>
            )}
            {page < lastPage && (
              <Link href={pageHref(path, filters, page + 1)} rel="next" className={buttonVariants({ variant: "outline", size: "sm" })}>
                Next
              </Link>
            )}
          </>
        )}
      </div>
    </nav>
  );
}
