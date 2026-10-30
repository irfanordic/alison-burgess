/**
 * Browser event fired when a client-side navigation starts. Sent by
 * src/instrumentation-client.ts, received by <NavigationProgress>.
 */
export const NAVIGATION_START_EVENT = "ab:navigation-start";

export type NavigationStartDetail = { url: string };
