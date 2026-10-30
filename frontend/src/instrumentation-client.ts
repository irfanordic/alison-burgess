import { NAVIGATION_START_EVENT, type NavigationStartDetail } from "@/lib/navigation-events";

/**
 * Next.js runs this file in the browser before the app starts, and calls
 * onRouterTransitionStart whenever a navigation begins (link click,
 * router.push, back/forward). We pass it on so the top progress bar can start.
 */
export function onRouterTransitionStart(url: string) {
  window.dispatchEvent(new CustomEvent<NavigationStartDetail>(NAVIGATION_START_EVENT, { detail: { url } }));
}
