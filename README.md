# Alix Sales Challenge

> Sales management application — Vue 3 SPA + Laravel API + Postgres, fully dockerized.

A take-home coding challenge built for the AlixPartners Elevation Frontend Engineer (Vue) position. The repo is engineered as a complete dev environment: clone, copy the env file, run one command, and the full stack is up.

## Tech Stack

| Layer | Technology |
|-------|------------|
| Frontend | Vue 3 (Composition API + `<script setup lang="ts">`), Vite 8, TypeScript strict, Pinia, Vue Router, Tailwind v4 (CSS-first), shadcn-vue, AG Grid, AG Charts |
| Fonts | `@fontsource/inter` (400/500/600/700) + `@fontsource/jetbrains-mono` (500) — bundled, no CDN |
| Backend | Laravel 11, PHP 8.4, Sanctum |
| Database | PostgreSQL 16 |
| Container runtime | Docker Compose (hand-rolled, not Sail) |
| Package manager (JS) | pnpm (via corepack) |
| Package manager (PHP) | Composer 2 |

## Prerequisites

- **Docker Desktop** or **OrbStack** running. Nothing else — no local PHP, no local Node, no local Postgres.
- **Ports free on the host**: `5173` (web), `8000` (api), `5433` (db). If any are taken, see Troubleshooting.

## Quick Start

```bash
git clone <repo-url> alix-sales-challenge
cd alix-sales-challenge
cp .env.example .env
docker compose up --build
```

That's it. The first build pulls the base images and installs dependencies (~3–7 minutes depending on bandwidth). Subsequent boots are seconds.

When the stack is up you'll see:
- `db` becomes healthy first (`pg_isready` passes).
- `api` waits for the db, generates `APP_KEY`, runs `php artisan migrate --force`, then `php artisan serve` on `:8000`.
- `web` starts the Vite dev server on `:5173`.

Open `http://localhost:5173` in your browser. You'll see the design-system smoke page (typography samples + color swatch grid) — a throw-away page that proves the design tokens are wired and is removed in the next change (`auth-sanctum`).

## Port Map

| Service | Host port | Container port | URL |
|---------|-----------|----------------|-----|
| `web` (Vite dev server) | 5173 | 5173 | http://localhost:5173 |
| `api` (Laravel) | 8000 | 8000 | http://localhost:8000 |
| `db` (Postgres) | 5433 | 5432 | `psql -h localhost -p 5433 -U alix -d alix` |

Database creds are dev-only — see `.env.example`.

## Demo Credentials

| Email | Password |
|-------|----------|
| `admin@alix.com` | `password` |

> Credentials are hardcoded in `apps/api/database/seeders/DatabaseSeeder.php` for the challenge demo. Do NOT use in production.

## Health Check

```bash
curl http://localhost:8000/api/health
# → {"status":"ok"}
```

## Design Tokens

The design system is **foundational**, not bolted on. From day one, the Vue app is wired to a Material Design 3-aligned token system.

**Source of truth**: [`DESIGN.md`](./DESIGN.md) at the repo root contains the canonical YAML frontmatter (47 color tokens + 8 typography styles + rounded + spacing scales) plus the brand/layout/elevation/component guidance.

**Runtime values**: [`apps/web/src/app.css`](./apps/web/src/app.css) carries the tokens as CSS variables inside a single Tailwind v4 `@theme { ... }` block. Utility classes like `bg-primary`, `text-on-surface`, `rounded-md`, and the semantic `.text-display-lg` / `.text-body-md` / `.text-data-mono` are generated from those tokens.

**Manual translation contract**: values in `DESIGN.md` are **manually transcribed** into `app.css`. There is no build script that parses the YAML. This is a deliberate decision — see "Tradeoffs & Decisions" below. **When you change a token, update both files.** A code review catches drift.

Fonts (Inter + JetBrains Mono) load from `@fontsource` npm packages — never from Google Fonts CDN. The Network tab during local dev should show zero requests to `fonts.googleapis.com` or `fonts.gstatic.com`.

## Project Structure

```
alix-sales-challenge/
├── apps/
│   ├── api/                 # Laravel 11 application
│   │   ├── app/             # Domain code (controllers, services, models)
│   │   ├── bootstrap/       # Laravel 11 minimal bootstrap (app.php with withRouting)
│   │   ├── config/
│   │   ├── database/
│   │   │   └── migrations/  # Schema (users-table from skeleton)
│   │   ├── routes/
│   │   │   └── api.php      # API routes (currently: /api/health)
│   │   └── .env.example     # Laravel-convention env file (also consumed by Docker)
│   └── web/                 # Vue 3 SPA
│       ├── src/
│       │   ├── components/
│       │   │   └── ui/      # shadcn-vue components (added per-feature)
│       │   ├── lib/
│       │   │   └── utils.ts # shadcn cn() helper
│       │   ├── App.vue      # Smoke landing page (throw-away)
│       │   ├── app.css      # Tailwind v4 entry + @theme block (design tokens)
│       │   └── main.ts      # Mounts app, imports @fontsource weights
│       ├── components.json  # shadcn-vue config (created manually — see note below)
│       ├── vite.config.ts   # Vite + Tailwind v4 plugin + Docker HMR config
│       └── package.json
├── docker/
│   ├── api.Dockerfile       # php:8.4-cli-alpine + extensions + composer + entrypoint
│   ├── web.Dockerfile       # node:22-alpine + corepack pnpm + vite dev
│   └── api-entrypoint.sh    # wait-for-db + key:generate + migrate --force + serve
├── docker-compose.yml       # api + web + db services on alix_net bridge
├── .env.example             # Root env file (Compose auto-discovery target)
├── .gitignore               # Blocks AI/SDD tooling, deps, build outputs, .env
├── DESIGN.md                # Canonical design tokens + brand/layout/component guidance
└── README.md                # You are here
```

### Note on `components.json` (shadcn-vue)

`shadcn-vue@2.7.4` CLI does not yet support Tailwind v4 — it validates for a `tailwind.config.{ts,js}` file that doesn't exist in our setup. To unblock the scaffold, `components.json`, `src/components/ui/`, and `src/lib/utils.ts` were created manually with the equivalent output of `pnpm dlx shadcn-vue@latest init`. When the shadcn-vue CLI catches up with Tailwind v4, we'll switch back to running it.

## Troubleshooting

### `Bind for 0.0.0.0:5433 failed: port is already allocated`
Another Postgres is running on `5433` (or another service). Change the host-side port in `docker-compose.yml` under `db.ports`: e.g. `"5434:5432"`. The container port stays `5432`; only the host mapping changes. Reach the db on the new port from your host tools.

### HMR not refreshing on macOS
Docker on macOS does not propagate inotify events through bind-mounts. The web service already sets `CHOKIDAR_USEPOLLING=true` and Vite's `server.watch.usePolling`. If HMR still misbehaves, restart the `web` service: `docker compose restart web`.

### `pg_isready` loop never exits in the api logs
The api entrypoint waits up to 30 seconds for `db` to accept connections. If it times out:
1. Check db logs: `docker compose logs db`.
2. Confirm `DB_USERNAME`/`DB_PASSWORD`/`DB_DATABASE` in `.env` match what the db container expects (`POSTGRES_*` mapping in `docker-compose.yml`).
3. If you renamed the db service, the entrypoint hard-codes `DB_HOST=db` — keep the service name or update the entrypoint.

### Builds are slow / file watching feels sluggish on macOS
The default bind-mount on macOS is consistency `consistent`. For source dirs you can add `:delegated` to relax the consistency model:
```yaml
volumes:
  - ./apps/web:/app:delegated
```
This is documented but not enabled by default — applies to most use cases without trade-offs for dev.

### `npm install` instead of `pnpm install`
Don't — pnpm is enforced via the `packageManager` field in `apps/web/package.json` and corepack. Use `docker compose exec web pnpm install`. The repo intentionally has no `package-lock.json` or `yarn.lock`.

### After a `composer require` or `pnpm add` on the host, the container doesn't see the new dep
Vendor and node_modules live in NAMED volumes (`api_vendor`, `web_node_modules`) so host changes don't reach them. Always install deps from inside the container:
```bash
docker compose exec api composer require <package>
docker compose exec web pnpm add <package>
```

## Teardown

```bash
docker compose down -v
```

The `-v` flag removes named volumes (`db_data`, `api_vendor`, `web_node_modules`) — fully resets the environment. Omit `-v` to preserve the database between boots.

## Tradeoffs & Decisions

Every technical decision below was deliberate and is defensible in an architecture review. Full rationale lives in the planning docs (local, not committed).

### Infrastructure (confirmed 2026-06-26)

- **Hand-rolled `docker-compose.yml`, not Laravel Sail.** Sail wraps Compose behind `./vendor/bin/sail` and hides the technical choices. For a sales challenge the compose file IS the evidence; Sail removes the evidence. Hand-rolled is also more reliable on Apple Silicon and decouples the repo from a Laravel-only workflow.
- **`php artisan serve`, not PHP-FPM + Nginx, not Octane.** Single-process Laravel dev server — analogous to `node server.js` with Express, which matches the candidate's Node background. FPM+Nginx is the prod-grade pattern but adds two processes, a unix socket, and fastcgi config that buy nothing in dev. The README note above documents the prod-swap path.
- **pnpm, not npm or yarn.** Content-addressable global store → fastest installs, lowest disk usage. Strict node_modules layout catches phantom-dependency bugs. Excellent for monorepos. Via corepack so we don't `npm install -g pnpm` in the Dockerfile.
- **Postgres 16-alpine, not 17.** Driver maturity across pdo_pgsql + Laravel + ecosystem tooling. No feature in this project needs 17. Alpine for size + multi-arch.

### Design Tokens (confirmed 2026-06-29)

- **Tailwind v4 CSS-first with `@theme`, not v3 JS config.** v4 moves theme configuration to native CSS via the `@theme` directive — no `tailwind.config.ts` file. Benefits: tokens live in CSS (the language they apply to), runtime-inspectable as CSS variables, smaller config surface, integrates natively with runtime theme switching. v3's JS config is legacy.
- **`@fontsource/*` (npm), not Google Fonts CDN.** Predictable bundle (each weight ~20–30 KB), offline-first, version pinned by `package.json`, tree-shakeable per weight. CDN introduces DNS+TLS round-trips on first paint, fails offline, depends on Google's uptime. Only the weights we use are imported (Inter 400/500/600/700, JetBrains Mono 500).
- **Separate `design-system` spec, not extending `repo-structure`.** Two distinct capabilities = two specs. `repo-structure` answers "where do files live"; `design-system` answers "how do design decisions materialize in the Vue runtime". Cleaner evolution for future changes.
- **Manual translation of `DESIGN.md` YAML → `app.css`, not a build script.** 47 colors + 8 typography styles + 6 rounded + 7 spacing = ~68 stable values. Automation would add a parser + script + npm script + CI check + pre-commit hook + docs — cost outweighs benefit. The drift risk is acknowledged and mitigated by code review. If the system grows to 500+ tokens or multi-theme, a script becomes justified — not today (YAGNI).

## Auth

The app uses **Laravel Sanctum SPA cookies** (stateful, not tokens).

### How the SPA cookie flow works

1. `GET /sanctum/csrf-cookie` — Sanctum sets the `XSRF-TOKEN` cookie (JS-readable).
2. `POST /api/login` — axios sends `X-XSRF-TOKEN` header (auto-read from cookie by axios when `withCredentials: true`). Server sets `laravel_session` cookie (HttpOnly).
3. Subsequent `/api/*` requests carry both cookies; Sanctum recognizes the session.
4. `POST /api/logout` — invalidates the session.

### Vite proxy

In dev, the Vue app at `localhost:5173` calls the API via relative URLs (`/api/*`, `/sanctum/*`). Vite proxies them to `http://api:8000` (Docker DNS). This avoids cross-origin cookie issues that would otherwise cause silent 419 CSRF mismatches.

### Running auth tests

```sh
# Backend (7 PHPUnit feature tests)
docker compose exec api php artisan test --filter=AuthTest

# Frontend (LoginView component test via Vitest)
docker compose exec web pnpm vitest run
```

### Troubleshooting auth

- **419 CSRF mismatch on login** — confirm `GET /sanctum/csrf-cookie` was called before the POST. Check axios `withCredentials: true` is set on the client instance.
- **401 on every `/api/user` after a successful login** — `EnsureFrontendRequestsAreStateful` is not registered. Check `apps/api/bootstrap/app.php` has `$middleware->statefulApi()`.
- **Cookies appear in DevTools but axios doesn't send `X-XSRF-TOKEN` header** — cookies are scoped to `localhost:8000` instead of `localhost:5173`. Use the Vite proxy (already configured) — axios baseURL must be `''` (relative), not `http://localhost:8000`.
- **`SANCTUM_STATEFUL_DOMAINS` not matching** — `.env` must include `localhost:5173` (and ideally `localhost` for tools like Postman).
- **422 on login right after running `php artisan test`** — the test suite shares the dev Postgres connection and `RefreshDatabase` leaves the DB empty when the run ends. With no `users` row, `Auth::attempt` fails and `AuthController::login` throws `ValidationException` mapped to `errors.email = "These credentials do not match our records."` (Laravel obscures whether the email exists, hence 422 instead of 401). Re-seed the demo data:
  ```sh
  docker compose exec -T api php artisan migrate:fresh --seed --force
  ```

---

## Entities (CRUD)

Three entities are fully implemented end-to-end: Clients, Products, and Services. Each has a REST API backed by Laravel and a Vue 3 data-grid UI.

### Live URLs (stack running)

| Entity | URL |
|--------|-----|
| Clients | http://localhost:5173/clients |
| Products | http://localhost:5173/products |
| Services | http://localhost:5173/services |

Login first at http://localhost:5173/login using the demo credentials above.

### REST API

All endpoints are under the `auth:sanctum` middleware group. Login (`POST /api/login`) first to establish a session.

| Method | Path | Description |
|--------|------|-------------|
| `GET` | `/api/clients` | Paginated list (15 per page) |
| `POST` | `/api/clients` | Create a client |
| `GET` | `/api/clients/{id}` | Get a single client |
| `PATCH` | `/api/clients/{id}` | Partial update |
| `DELETE` | `/api/clients/{id}` | Soft-delete |
| `GET` | `/api/products` | Paginated list (15 per page) |
| `POST` | `/api/products` | Create a product |
| `GET` | `/api/products/{id}` | Get a single product |
| `PATCH` | `/api/products/{id}` | Partial update |
| `DELETE` | `/api/products/{id}` | Soft-delete |
| `GET` | `/api/services` | Paginated list, eager-loads `required_product` |
| `POST` | `/api/services` | Create a service |
| `GET` | `/api/services/{id}` | Get a single service |
| `PATCH` | `/api/services/{id}` | Partial update |
| `DELETE` | `/api/services/{id}` | Soft-delete |

Response shape for paginated endpoints: `{ data: [...], links: {...}, meta: { current_page, total, ... } }`. Individual resources are unwrapped (`JsonResource::withoutWrapping()`).

### Seed data

| Entity | Count | Notes |
|--------|-------|-------|
| Clients | 12 | email + phone nullable (~50% each) |
| Products | 10 | description nullable |
| Services | 10 | 5 with `required_product_id`, 5 with `null` |

To reseed from scratch:

```bash
docker compose exec api php artisan migrate:fresh --seed
```

### UI features

Each entity view (`/clients`, `/products`, `/services`) provides:

- **AG Grid** data table with native column sort and filter.
- **Sheet** (slide-over panel) for Create and Edit forms with Zod + Vee-Validate inline validation. 422 errors from the API are mapped to field-level messages.
- **Dialog** confirmation for soft-deletes.
- **AppSidebar** persists collapse state in `localStorage` (`alix:sidebar-collapsed`) — survives page reloads.

Services show the linked product name in the grid (`required_product.name`). Deleted products display as "—". The product dropdown in the Service form only lists non-soft-deleted products.

### Architecture note

Controllers are intentionally thin (Eloquent direct, no repository layer) — see `DESIGN.md` ADR-B1. A `Service` layer is reserved for the upcoming `sales-engine` capability where business logic requires orchestration beyond simple CRUD.

### Running the test suite

```bash
# Backend — 41 feature tests (12 Client + 13 Product + 16 Service)
docker compose exec api php artisan test --filter="ClientControllerTest|ProductControllerTest|ServiceControllerTest"

# Frontend — 13 component tests (ClientsView + ProductsView + ServicesView)
docker compose exec web pnpm vitest run
```

---

## Sales

The Sales module is the first place in the app where a Service layer with `DB::transaction` + `lockForUpdate()` is justified. Entity CRUD stayed thin-controller because there was nothing to coordinate; Sales enforces four transactional business rules and is architecturally distinct.

### Live URLs (stack running)

| Entity | URL |
|--------|-----|
| Sales | http://localhost:5173/sales |

Login first at http://localhost:5173/login using the demo credentials above.

### REST API

All endpoints are under the `auth:sanctum` middleware group. Login (`POST /api/login`) first to establish a session.

| Method | Path | Description |
|--------|------|-------------|
| `GET` | `/api/sales` | Paginated list (15 per page), server-side filtering by `client_id`, `date_from`, `date_to` |
| `POST` | `/api/sales` | Create a sale (transactional: applies all 4 business rules in one DB transaction) |
| `GET` | `/api/sales/{id}` | Get a single sale with line items, eager-loaded with `withTrashed()` on all relations |

No `PATCH`, `PUT`, or `DELETE` — sales are immutable append-only records (ADR-9).

### Business Rules

Every `POST /api/sales` enforces four rules inside a single `DB::transaction`:

1. **Daily Sequence** (`daily_sequence`) — each client's sales on a given day receive sequential numbers starting at 1. Computed via `MAX(daily_sequence) + 1` inside a row lock (`lockForUpdate`).
2. **3 Clients Per Day Cap** — any product can be sold to a maximum of 3 distinct clients per calendar day. Enforced via a JOIN query on `sale_items` + `sales` grouped by `client_id`.
3. **Service Stock Availability** — if a service has a `required_product_id`, that product must have sufficient stock to cover all line items (both direct Product lines AND indirect Service-required-product lines) in the sale. Checked before any write.
4. **Atomic Stock Decrement** — product stock is decremented by the sale's total quantity for each product, INSIDE the transaction, AFTER all validations pass. On any validation failure, the entire transaction rolls back — no partial state, no leaked decrements.

Rule violations return HTTP 422 with field-targeted error messages.

### Seed data

| Entity | Count | Notes |
|--------|-------|-------|
| Sales | 8 | Distributed across 3 recent dates, mix of product + service lines, exercises all business rules |
| Sale Items | 10+ | Snapshots of `item_name` and `unit_price` frozen at sale time |

To reseed from scratch:

```bash
docker compose exec api php artisan migrate:fresh --seed
```

### Architecture note

**`SaleService` owns the transaction, the locks, and all four business rules.** The controller is a one-liner: `return new SaleResource($this->saleService->create($r->validated()));`. The Service is unit-testable with plain arrays and reusable from artisan commands or queue jobs. This is the architectural contrast with `entity-crud` (ADR-B1 there explicitly reserved Service-layer for sales-engine) — simple things stay simple, complex things get the structure they require.

### Running the test suite

```bash
# Backend — 24 feature tests (SaleControllerTest)
docker compose exec api php artisan test --filter=SaleControllerTest

# Frontend — 4 component tests (SalesView.spec.ts)
docker compose exec web pnpm vitest run
```

---

## Dashboard

The Dashboard module aggregates sales data into three KPI cards and three AG Charts views, fed by a single read-only endpoint. It is architecturally significant because it is the **inverse of `sales-engine`**: pure reads, zero business rules, no DashboardService — the thin-controller rule in action.

### Live URL (stack running)

| Page | URL |
|------|-----|
| Dashboard | http://localhost:5173/dashboard |

Login first at http://localhost:5173/login using the demo credentials above.

### REST API

| Method | Path | Description |
|--------|------|-------------|
| `GET` | `/api/dashboard?period=7d\|30d\|90d` | Flat aggregate envelope — KPIs + three chart series |

Period values:

| Value | Window |
|-------|--------|
| `7d`  | Last 7 days |
| `30d` | Last 30 days (default when param is absent) |
| `90d` | Last 90 days |

### KPIs returned

| Field | Type | Description |
|-------|------|-------------|
| `total_revenue` | `string` (decimal) | `SUM(sales.total)` in the window |
| `total_sales` | `integer` | `COUNT(*)` of sales rows |
| `avg_ticket` | `string` (decimal) | `total_revenue / total_sales`, `"0.00"` when no sales |

### Charts

| Chart | Type | Data source |
|-------|------|-------------|
| Revenue per Day | Vertical bar | `SUM(sales.total)` grouped by `sale_date`, sorted ascending |
| Top 5 Products | Horizontal bar | `SUM(sale_items.subtotal)` grouped by `product_id`, top 5 by revenue |
| Top 5 Clients | Horizontal bar | `SUM(sales.total)` grouped by `client_id`, top 5 by revenue |

Charts use **AG Charts v14** (`ag-charts-vue3@^14.0.0`, `ag-charts-community@^14.0.0`).

### Architecture note

**NO `DashboardService`** — read-only aggregations live directly in `DashboardController::index()`. This is the principled contrast with `SaleService`: the project rule is "Service class iff (transactional boundary) AND (business rules)". Dashboard has neither — it reads, doesn't write. `SaleService` is the existence-proof of when a Service IS justified; `DashboardController` is the counterexample of when it is not. Adding a Service for symmetry would be empty ceremony.

### Running the test suite

```bash
# Backend — 23 feature tests (DashboardControllerTest)
docker compose exec api php artisan test --filter=DashboardControllerTest

# Frontend — 6 component tests (DashboardView.spec.ts)
docker compose exec web pnpm vitest run src/views/DashboardView.spec.ts
```

---

## License

Project-only. Code for evaluation by AlixPartners.
