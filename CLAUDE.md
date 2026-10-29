# Alison Burgess — project notes for Claude

- Product spec: `docs/PRD.md`. Milestones M0–M7 are in its §14; we are on **M0 (Foundation)**.
- `backend/` is a Laravel 13 JSON API and owns all data and business rules. `frontend/` is Next.js 16 and only calls the API. Never add direct database access to the frontend.
- Local Postgres runs from `compose.yaml` on port **5433** (5432 is taken by a system Postgres on this machine).
- Background jobs: Laravel queues (database driver) + the Laravel scheduler — free and built in.
- Every table except global reference data carries `firm_id` (multi-tenancy). Money is stored as integer cents. Legal dates are date-only columns.
- The user is learning: explain new concepts briefly in plain language as you go.
- Use fictional people only in seed/demo data; never real client data in development.
- Learning notes for the user live in `docs/learning/` (one lesson per milestone step). Add a new lesson when a step introduces new concepts.
- Workflow: each feature on its own branch with a PR that the user reviews and merges themselves (include a "How to review" list). Leave one small, well-tested slice per milestone for the user to build ("Your turn" in the lesson), then review their PR.
