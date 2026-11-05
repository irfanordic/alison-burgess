import type { NextConfig } from "next";

const backendUrl = process.env.BACKEND_URL ?? "http://localhost:8000";

const nextConfig: NextConfig = {
  /* config options here */
  cacheComponents: true,
  partialPrefetching: true,
  experimental: {
    // The /backend rewrite holds request bodies in memory and silently cuts them off
    // at 10 MB, so bigger uploads hang. Documents may be 50 MB (plus form overhead).
    proxyClientMaxBodySize: "55mb",
  },
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
  // The browser talks to Laravel through this app (same origin), so the
  // session and CSRF cookies are first-party and no CORS setup is needed.
  async rewrites() {
    return [{ source: "/backend/:path*", destination: `${backendUrl}/:path*` }];
  },
  // Safety headers on every page (security review, lesson 26). /backend answers carry
  // the backend's own headers (SecurityHeaders middleware), so they're left alone here.
  async headers() {
    return [
      {
        source: "/((?!backend/).*)",
        headers: [
          // Only this site may show our pages in a frame: stops "clickjacking" (an invisible
          // copy of the app over a fake page, tricking a click on "Void invoice").
          { key: "Content-Security-Policy", value: "frame-ancestors 'none'; base-uri 'self'; object-src 'none'; form-action 'self'" },
          { key: "X-Frame-Options", value: "DENY" },
          { key: "X-Content-Type-Options", value: "nosniff" },
          // Other sites see only our domain, never a URL with a matter or contact id in it.
          { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
          // We never use the camera, microphone or location; no script may ask for them.
          { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=(), payment=()" },
          // Browsers remember: this site is HTTPS only, for two years (ignored on http://localhost).
          { key: "Strict-Transport-Security", value: "max-age=63072000; includeSubDomains" },
        ],
      },
    ];
  },
};

export default nextConfig;
