# Alix Sales Challenge

![Vue 3](https://img.shields.io/badge/Vue_3-35495E?logo=vuedotjs&logoColor=4FC08D)
![TypeScript](https://img.shields.io/badge/TypeScript-3178C6?logo=typescript&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel_11-FF2D20?logo=laravel&logoColor=white)
![Postgres](https://img.shields.io/badge/Postgres_16-4169E1?logo=postgresql&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-2496ED?logo=docker&logoColor=white)

Sales management SPA — Vue 3 + Laravel + Postgres, dockerized.

Take-home for the AlixPartners Elevation Frontend Engineer (Vue) position.

## Run it

Requires Docker Desktop or OrbStack running.

```bash
git clone <repo-url> alix-sales-challenge
cd alix-sales-challenge
cp .env.example .env
docker compose up --build
```

First build takes a few minutes. When ready, open http://localhost:5173

## Log in

| Email            | Password   |
|------------------|------------|
| `admin@alix.com` | `password` |

## What's inside

| Module     | URL                              |
|------------|----------------------------------|
| Dashboard  | http://localhost:5173/dashboard  |
| Sales      | http://localhost:5173/sales      |
| Clients    | http://localhost:5173/clients    |
| Products   | http://localhost:5173/products   |
| Services   | http://localhost:5173/services   |

- **Dashboard** — KPIs (revenue, count, avg ticket) + three charts over a 7 / 30 / 90 day window.
- **Sales** — append-only records. Each sale enforces atomically: per-client daily sequence, max 3 distinct clients per product per day, service stock availability, and stock decrement on success.
- **Clients / Products / Services** — full CRUD with sortable, filterable data grids.

## Stop it

```bash
docker compose down -v
```

## Development setup (contributors)

Optional but recommended if you're going to push commits:

```bash
# Frontend deps (ESLint + Prettier + Vitest + build tools)
cd apps/web && pnpm install && cd ../..

# Git hooks — runs Pint / ESLint / Prettier on staged files before commit
brew install lefthook   # macOS/Linux; for Windows use `npm i -g @evilmartians/lefthook`
lefthook install
```

Manual commands (from each app):

```bash
# apps/web
pnpm lint          # ESLint --fix
pnpm format        # Prettier --write
pnpm type-check    # vue-tsc --noEmit
pnpm test          # Vitest

# apps/api
php artisan pint   # Laravel Pint (PHP formatting)
php artisan test   # PHPUnit
```

## Author

Juan Diego Auil — [GitHub](https://github.com/Juanoauil) · [juan.auil@radiumrocket.com](mailto:juan.auil@radiumrocket.com)
