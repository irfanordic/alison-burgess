// Base URL of the Laravel API. Read on the server only; set in .env.local.
export const API_URL = process.env.API_URL ?? "http://localhost:8000/api";

export type HealthResponse = {
  status: "ok" | "degraded";
  database: "ok" | "unreachable";
};

export async function getHealth(): Promise<HealthResponse | null> {
  try {
    const res = await fetch(`${API_URL}/health`, {
      headers: { Accept: "application/json" },
    });
    return (await res.json()) as HealthResponse;
  } catch {
    // Network error: the API isn't running or isn't reachable.
    return null;
  }
}
