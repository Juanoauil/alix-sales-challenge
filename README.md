# Alix Sales Challenge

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
