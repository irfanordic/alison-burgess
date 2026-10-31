/**
 * Browser-side calls to Laravel, through the /backend rewrite (same origin).
 *
 * Laravel protects state-changing requests against CSRF: it sets an
 * XSRF-TOKEN cookie, and we echo it back in the X-XSRF-TOKEN header.
 * Another website can make your browser send cookies, but it can't read
 * them — so it can't produce this header.
 */

/** Read-only request (no CSRF token needed, but harmless to send). */
export function get<T = unknown>(path: string): Promise<ApiResult<T>> {
  return send<T>("GET", path);
}

export type ApiResult<T = unknown> =
  | { ok: true; status: number; data: T }
  | { ok: false; status: number; message: string; errors: Record<string, string[]> };

function readCookie(name: string): string | null {
  const match = document.cookie.split("; ").find((c) => c.startsWith(`${name}=`));
  return match ? decodeURIComponent(match.slice(name.length + 1)) : null;
}

async function ensureCsrfCookie(): Promise<void> {
  if (!readCookie("XSRF-TOKEN")) {
    await fetch("/backend/sanctum/csrf-cookie", { credentials: "same-origin" });
  }
}

export async function send<T = unknown>(
  method: "GET" | "POST" | "PUT" | "DELETE",
  path: string,
  body?: Record<string, unknown>,
): Promise<ApiResult<T>> {
  await ensureCsrfCookie();

  let res: Response;
  try {
    res = await fetch(`/backend${path}`, {
      method,
      credentials: "same-origin",
      // Never silently follow a redirect: an API answer should be JSON, and a redirect
      // to another origin would be blocked by CORS anyway. Treat it as an error instead.
      redirect: "error",
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
        "X-XSRF-TOKEN": readCookie("XSRF-TOKEN") ?? "",
      },
      body: body ? JSON.stringify(body) : undefined,
    });
  } catch {
    return NETWORK_ERROR;
  }

  return toResult<T>(res.status, res.status === 204 ? null : await res.json().catch(() => null));
}

/**
 * Uploads files as a multipart form (POST), reporting progress from 0 to 1.
 *
 * fetch() can't tell you how much of a request body has been sent, so a 50 MB
 * upload would just sit there. The older XMLHttpRequest can, so we use it here.
 * Don't set Content-Type: the browser adds it, with the boundary between parts.
 */
export async function upload<T = unknown>(path: string, form: FormData, onProgress?: (fraction: number) => void): Promise<ApiResult<T>> {
  await ensureCsrfCookie();

  return new Promise((resolve) => {
    const xhr = new XMLHttpRequest();
    xhr.open("POST", `/backend${path}`);
    xhr.responseType = "json";
    xhr.setRequestHeader("Accept", "application/json");
    xhr.setRequestHeader("X-XSRF-TOKEN", readCookie("XSRF-TOKEN") ?? "");
    xhr.upload.onprogress = (e) => {
      if (e.lengthComputable) onProgress?.(e.loaded / e.total);
    };
    xhr.onerror = () => resolve(NETWORK_ERROR);
    xhr.onload = () => resolve(toResult<T>(xhr.status, xhr.response));
    xhr.send(form);
  });
}

// Network down, server stopped, or an unexpected redirect.
const NETWORK_ERROR: ApiResult<never> = { ok: false, status: 0, message: "Couldn't reach the server. Check your connection and try again.", errors: {} };

type ErrorBody = { message?: string; errors?: Record<string, string[]> } | null;

function toResult<T>(status: number, data: unknown): ApiResult<T> {
  if (status >= 200 && status < 300) {
    return { ok: true, status, data: data as T };
  }

  const fallback: Record<number, string> = {
    403: "You don't have permission to do that.",
    413: "That file is too big to upload.",
    419: "Your session expired. Please refresh the page and try again.",
    429: "Too many attempts. Please wait a minute and try again.",
  };

  return {
    ok: false,
    status,
    message: fallback[status] ?? (data as ErrorBody)?.message ?? "Something went wrong. Please try again.",
    errors: (data as ErrorBody)?.errors ?? {},
  };
}
