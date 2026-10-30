import { cn } from "@/lib/utils";

/**
 * A small ring for "working on it" inside buttons and other tight spots.
 * It takes the color of the text around it. It's decorative: the button's own
 * label ("Saving…") is what screen readers announce.
 */
export function Spinner({ className }: { className?: string }) {
  return (
    <svg
      viewBox="0 0 20 20"
      fill="none"
      aria-hidden
      className={cn("size-4 animate-spin motion-reduce:animate-pulse", className)}
    >
      <circle cx="10" cy="10" r="7.5" stroke="currentColor" strokeOpacity={0.25} strokeWidth={2.4} />
      <path d="M10 2.5a7.5 7.5 0 0 1 7.5 7.5" stroke="currentColor" strokeWidth={2.4} strokeLinecap="round" />
    </svg>
  );
}
