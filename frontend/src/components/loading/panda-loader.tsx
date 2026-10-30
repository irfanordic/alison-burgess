import { cn } from "@/lib/utils";

/**
 * Full-area loader for screens that have nothing to show yet. The five black
 * markings of the logo light up in turn, clockwise (animation in globals.css).
 * Shapes match public/brand/alison-burgess-mark-mono.svg.
 *
 * Prefer a skeleton when you know the shape of what's coming; this is for the
 * rare case where you don't.
 */
export function PandaLoader({ label, size = 56, className }: { label: string; size?: number; className?: string }) {
  return (
    <div role="status" className={cn("loading-appear flex flex-col items-center gap-4 py-10", className)}>
      <svg viewBox="14 15 92 92" width={size} height={size} fill="currentColor" aria-hidden className="panda-markings">
        {/* Order matters: it's the order they light up. */}
        <circle cx="30" cy="31" r="13.5" />
        <circle cx="90" cy="31" r="13.5" />
        {/* Eye patches, each with its eye cut out as a hole (evenodd). */}
        <path
          fillRule="evenodd"
          transform="rotate(-30 77 63)"
          d="M66 63a11 15.5 0 1 0 22 0a11 15.5 0 1 0-22 0ZM73.37 57.79a2.6 2.6 0 1 0 5.2 0a2.6 2.6 0 1 0-5.2 0Z"
        />
        <path d="M52 80Q60 77.5 68 80Q65.5 87.5 60 88.5Q54.5 87.5 52 80Z" />
        <path
          fillRule="evenodd"
          transform="rotate(30 43 63)"
          d="M32 63a11 15.5 0 1 0 22 0a11 15.5 0 1 0-22 0ZM41.43 57.79a2.6 2.6 0 1 0 5.2 0a2.6 2.6 0 1 0-5.2 0Z"
        />
      </svg>
      <p className="text-sm text-muted-foreground">{label}</p>
    </div>
  );
}
