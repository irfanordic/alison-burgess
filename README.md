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
php artisan migrate
php artisan serve

# 3. Frontend → http://localhost:3000   (in another terminal)
cd frontend
pnpm install
cp .env.example .env.local                         # first time only
pnpm dev
```

The home page shows a green "API and database connected" line when all three pieces are running.

## Checks

```bash
cd backend && php artisan test
cd frontend && pnpm exec tsc --noEmit && pnpm lint
```
