import "server-only";
import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import { cache } from "react";
import type { HealthResponse, Me } from "./types";

const BACKEND_URL = process.env.BACKEND_URL ?? "http://localhost:8000";
const FRONTEND_URL = process.env.FRONTEND_URL ?? "http://localhost:3000";

/**
 * Calls Laravel from the Next.js server on behalf of the current visitor:
 * forwards their cookies, and sends our own URL as Referer so Sanctum
 * recognises the request as coming from our first-party frontend.
 */
async function backendFetch(path: string, init: RequestInit = {}): Promise<Response> {
  const cookieHeader = (await cookies()).toString();

  return fetch(`${BACKEND_URL}${path}`, {
    ...init,
    headers: {
      Accept: "application/json",
      Referer: FRONTEND_URL,
      ...(cookieHeader ? { Cookie: cookieHeader } : {}),
      ...init.headers,
    },
  });
}

/** GET a backend path as the current visitor. Doesn't throw on 4xx — callers decide. */
export async function backendGet<T>(path: string): Promise<{ status: number; data: T | null }> {
  const res = await backendFetch(path);
  const data = res.headers.get("content-type")?.includes("json") ? ((await res.json()) as T) : null;
  return { status: res.status, data };
}

/** The logged-in user, or null for visitors (no redirect). */
export async function getOptionalUser(): Promise<Me | null> {
  const { status, data } = await backendGet<Me>("/api/me");
  return status === 200 ? data : null;
}

/**
 * The logged-in user, or a redirect to /login.
 * cache() = runs once per request even if the layout, sidebar and page all call it.
 */
export const getCurrentUser = cache(async (): Promise<Me> => {
  const res = await backendFetch("/api/me");

  if (res.status === 401) {
    redirect("/login");
  }
  if (!res.ok) {
    throw new Error(`GET /api/me failed with ${res.status}`);
  }
  return (await res.json()) as Me;
});

/** Which ways to log in this server offers (public). Falls back to password only. */
export async function getAuthOptions(): Promise<{ google: boolean }> {
  try {
    const res = await fetch(`${BACKEND_URL}/api/auth/options`, { headers: { Accept: "application/json" } });
    if (!res.ok) return { google: false };
    return (await res.json()) as { google: boolean };
  } catch {
    return { google: false };
  }
}

export async function getHealth(): Promise<HealthResponse | null> {
  try {
    const res = await fetch(`${BACKEND_URL}/api/health`, { headers: { Accept: "application/json" } });
    return (await res.json()) as HealthResponse;
  } catch {
    // Network error: the API isn't running or isn't reachable.
    return null;
  }
}
