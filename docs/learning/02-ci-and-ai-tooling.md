# Lesson 02 — Continuous integration (CI) and AI tooling

## What CI is

**Continuous integration** = a robot that runs your checks on every push and pull request, on a clean machine, and shows a ✅ or ❌ on GitHub. Our robot is **GitHub Actions**, configured in `.github/workflows/ci.yml`.

Why teams insist on it:
- **"Works on my machine" stops being an excuse.** CI starts from nothing — fresh Linux, fresh database, `composer install`, `pnpm install` — so a missing dependency or forgotten file fails loudly.
- **Nobody has to remember to run the tests.** Mistakes are caught minutes after they're pushed, while the change is still fresh in your head.
- **Merge rule:** a red check means don't merge. (Later we can make GitHub *enforce* this with branch protection.)

## Reading our workflow

```yaml
on:
  push: { branches: [main] }   # every push to main…
  pull_request:                # …and every PR
permissions:
  contents: read               # least privilege: CI can read code, nothing else
concurrency:
  cancel-in-progress: true     # a newer push cancels the older run
```

Two **jobs** run in parallel on separate machines:

| Job | Steps |
|---|---|
| **Backend** | start a throwaway Postgres (a *service container*) → install PHP 8.5 → `composer install` → `.env` + app key → **Pint** (style) → **PHPUnit** (22 tests) |
| **Frontend** | install pnpm + Node 24 → `pnpm install --frozen-lockfile` → **typecheck** → **lint** → **production build** |

Vocabulary:
- **Runner** — the virtual machine GitHub lends you (`ubuntu-latest`).
- **Action** — a reusable step someone published, e.g. `actions/checkout@v5` (download the repo) or `shivammathur/setup-php@v2` (install PHP). The `@v5` pins a version so an upstream change can't silently break you.
- **Cache** — Composer/pnpm downloads are saved between runs keyed by the lockfile hash, so runs get faster.
- **`--frozen-lockfile`** — fail if `pnpm-lock.yaml` doesn't match `package.json`. CI installs *exactly* what you tested locally.
- **Environment variables beat `.env`** — the workflow sets `DB_HOST`, `DB_PORT`… and Laravel prefers real env vars over the file. That's also how production config works.

## The checks, and what each one catches

| Check | Catches |
|---|---|
| Pint (`--test` = check only, don't fix) | inconsistent formatting → noisy diffs and review arguments |
| PHPUnit | broken behaviour: auth, tenancy, permissions, audit log |
| `tsc --noEmit` | type errors (wrong field names, missing props) |
| ESLint | common React/JS mistakes |
| `next build` | anything that only breaks in production mode (e.g. a page reading cookies outside `<Suspense>`) |

## Laravel Boost (AI tooling)

Installed with `composer require laravel/boost --dev` + `php artisan boost:install`:
- **Guidelines** (`backend/CLAUDE.md`, `backend/AGENTS.md`) — version-specific Laravel rules for AI assistants.
- **Skills** (`backend/.claude/skills/`) — deeper notes on Fortify, testing, best practices, Tailwind, deployment.
- **MCP server** (`.mcp.json`) — a local tool server (`php artisan boost:mcp`) an AI assistant can query for routes, DB schema and docs for your exact package versions. **MCP** = Model Context Protocol, a standard way to give AI tools access to live project information.

It's a `--dev` dependency: installed locally and in CI, never needed in production.

## Interview questions this lesson prepares you for

- *What's the difference between CI and CD?* — CI runs checks on every change; **CD** (continuous delivery/deployment) automatically ships passing changes to staging or production. We have CI; CD comes when we deploy.
- *Why run tests against Postgres in CI rather than SQLite?* — Test what you ship: our trigger and `jsonb` only exist in Postgres.
- *What's a lockfile for?* — It pins the exact version of every dependency (including dependencies of dependencies) so every machine installs the same code.
- *Why `permissions: contents: read`?* — If a compromised action runs in CI, it can't push code or change settings.
