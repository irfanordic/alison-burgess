# Alison Burgess

Practice management for solo lawyers in estate planning, probate, guardianship and mental-health defense (Massachusetts first). See [docs/PRD.md](docs/PRD.md) for what we're building and why.

## Structure

```
alison-burgess/
├── backend/    Laravel 13 API (PHP 8.5) — data, business rules, auth, background jobs
├── frontend/   Next.js 16 app (TypeScript, Tailwind) — everything the user sees
├── docs/       Product and design documents
└── compose.yaml  Local Postgres database (podman or docker)
```

The frontend never talks to the database directly. It calls the backend's JSON API, and the backend owns the data.

## Run it locally

Prerequisites: PHP 8.5 + Composer, Node 24 + pnpm, and podman (or docker) with compose.

```bash
# 1. Database (Postgres 17 on localhost:5433)
podman compose up -d

# 2. Backend → http://localhost:8000
cd backend
composer install
cp .env.example .env && php artisan key:generate   # first time only
php artisan migrate --seed                         # tables + fictional demo firm
composer serve                                     # = php artisan serve, with 50 MB uploads allowed

# 3. Frontend → http://localhost:3000   (in another terminal)
cd frontend
pnpm install
cp .env.example .env.local                         # first time only
pnpm dev
```

The home page shows a green "API and database connected" line when all three pieces are running (local development only; visitors to the real site don't see it).

**Demo logins:** the seeder creates a fictional firm with an owner, a lawyer and a paralegal. Emails and the shared demo password are listed at the top of `backend/database/seeders/DatabaseSeeder.php`. Reset everything with `php artisan migrate:fresh --seed`.

## How the pieces talk

- The browser only ever talks to `localhost:3000`. Requests to `/backend/*` are forwarded by Next.js to Laravel (a *rewrite*), so Laravel's session cookie is first-party and no CORS setup is needed.
- Server-rendered pages call Laravel directly from the Next.js server, forwarding the visitor's cookies (`frontend/src/lib/server-api.ts`).
- Laravel decides everything: who is logged in (Fortify + Sanctum), which firm's data they see (`BelongsToFirm` scope), and what they may do (gates from `App\Enums\Role`).

## Checks

The same checks run in CI on every push and pull request (`.github/workflows/ci.yml`):

```bash
cd backend && vendor/bin/pint --test && php artisan test
cd frontend && pnpm typecheck && pnpm lint && pnpm build
```
