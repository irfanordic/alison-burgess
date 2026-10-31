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
};

export default nextConfig;
