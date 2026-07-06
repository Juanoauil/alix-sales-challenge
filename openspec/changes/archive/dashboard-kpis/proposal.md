# Proposal — dashboard-kpis

## Why

`apps/web/package.json` lists `ag-charts-vue3@^14.0.0` as a production dependency, yet `rg "ag-charts" apps/web/src` returns zero hits — the library is installed but never imported. At the same time `DashboardView.vue` is a 22-line placeholder ("Welcome… use the sidebar"). For a live interview that is a double liability: an unused dependency on one side, an empty deliverable on the other. `dashboard-kpis` closes both gaps in a single change by replacing the placeholder with three KPI cards and three AG Charts views, fed by one new read-only backend endpoint that aggregates the sales data already shipped by `sales-engine`.

## What changes

### IN SCOPE

**Backend (`apps/api/`)**
- One new route: `GET /api/dashboard?period=7d|30d|90d` inside the existing `auth:sanctum` group in `routes/api.php`.
- One new controller: `app/Http/Controllers/Api/DashboardController.php` with a single thin `index()` method running plain Eloquent + query-builder aggregations against `sales` and `sale_items`. No Service class.
- No new tables, no new migrations, no new models, no new factories, no new seeders. All aggregations run over the existing schema.
- No `JsonResource` class — the controller returns a single ad-hoc envelope (see ADR-7). The Resource pattern is for per-row mapping consistency; this is a one-shot aggregate response.
- New feature tests: `tests/Feature/DashboardControllerTest.php` covering auth, empty-state, KPI math, period windowing, soft-deleted client surfacing, snapshot-name surfacing for top products.

**Frontend (`apps/web/`)**
- `views/DashboardView.vue` — REPLACED. Period selector (segmented buttons) + 3 KPI cards + 3 `<AgCharts>` views. Uses the existing `default` AG Charts theme.
- `components/entities/KpiCard.vue` — CREATED. Reusable presentational card (label + formatted value).
- `stores/dashboard.ts` — CREATED. `useDashboardStore` with `current`, `loading`, `error`, `period`, `fetch(period)`.
- `types/dashboard.ts` — CREATED. TypeScript interface mirroring the backend envelope.
- `views/DashboardView.spec.ts` — CREATED. Vitest component test.
- No router changes — `/dashboard` route already exists from `entity-crud`.
- No sidebar changes — `Dashboard` is already the first nav item from `setup-monorepo-docker` / `entity-crud`.
- No new dependencies. `ag-charts-vue3@^14.0.0` is already installed; this change is its first import.

**Docs**
- `README.md` — short Dashboard section after the existing Sales section.

### OUT OF SCOPE (DEFERRED — each with a WHY)

- **Real-time updates (WebSocket / polling)** — overkill for a demo dashboard; would force a broadcasting layer and a Reverb / Pusher service that has nothing to do with the four PDF business rules under interview review.
- **Drill-down (click a bar → filter the sales grid)** — interesting UX but introduces cross-view state coupling and a new query-param contract on `/sales`. Scope creep with no architectural payoff here.
- **Export to CSV / PDF** — not in the brief; adds a library dependency (jspdf, papaparse) for cosmetic value.
- **Comparison vs prior period (delta % on KPI cards)** — doubles the query workload and triggers the "which prior period?" UX debate. Easy follow-up change if asked; not in MVP scope.
- **Multi-currency / locale switching** — seeded data is USD-only and `sales.total` has no currency column. Hardcoded `en-US` + `USD` is honest and defensible (ADR-11).
- **Caching / precomputation (Redis, materialized views, summary tables)** — premature optimization at MVP scale (~8 seeded sales, ceiling ~10k). Plain `SUM`/`COUNT`/`GROUP BY` with the existing `sale_date` index is sub-100ms (ADR-3).
- **Custom date range picker** — three preset windows (7d / 30d / 90d) cover the obvious cases; a date picker is a UX polish step, not an architectural one.
- **Role-based authorisation beyond Sanctum** — every `/api/*` route is already authenticated via the SPA cookie. Per-role permissions are out of scope for the entire project (no `users.role` column, no Spatie permissions).
- **AG Charts theming with Alix M3 design tokens** — theming AG Charts requires mapping a separate option tree and is pure visual polish (ADR-10). Default theme demonstrates the library is wired correctly without the theming tax.
- **Loading skeletons (per-card / per-chart placeholders)** — a single "Loading dashboard…" indicator is enough to demonstrate the loading state. Full skeleton-loading is the responsibility of a separate `ui-polish` change (ADR-12).
- **Pagination on top-products / top-clients** — the spec is fixed top-5; pagination adds complexity for no gain.

## Architectural decisions (ADR-lite)

### ADR-1 — Single `/api/dashboard?period=...` endpoint — NOT N endpoints

- **Considered**: (a) one endpoint per widget (`/api/dashboard/kpis`, `/api/dashboard/sales-per-day`, `/api/dashboard/top-products`, `/api/dashboard/top-clients`), (b) one endpoint returning everything.
- **Chose**: (b) single endpoint.
- **Why**: the three series are always requested together (the period selector applies to all of them). N endpoints would mean N round-trips on mount, N loading states to coordinate, and N places to sync the `period` filter. One endpoint → one HTTP call, one loading state, one error state, one cache key if we ever add caching. The independent-cache-granularity argument that justifies N endpoints in some apps is irrelevant at this scale.
- **Tradeoff accepted**: the four sections are coupled (a change to one widget may force re-serialising the whole envelope). Negligible — they all share the same `period` filter and the same data source.

### ADR-2 — Thin controller — NOT a `DashboardService`

- **Considered**: (a) a `DashboardService` class injected into the controller, (b) a thin `DashboardController::index()` that calls Eloquent / the query builder directly.
- **Chose**: (b) thin controller.
- **Why**: the project's read-write dichotomy (established in `entity-crud` ADR-B1 and reinforced in `sales-engine` ADR-3) is: **writes-with-business-rules and a transactional boundary → Service class; reads → thin controller**. Dashboard aggregations are pure `SELECT` queries with zero business rules, zero rollback semantics, zero multi-step coordination. A `DashboardService` would be empty ceremony. This is THE interview question for this change — "you have a `SaleService`, why no `DashboardService`?" — and the answer is the rule above, with `SaleService` as the concrete counter-example for what justifies a Service. Keeping the rule consistent across the codebase IS the architectural argument.
- **Tradeoff accepted**: the controller method is ~80 lines including type-hinted query-builder calls. Acceptable — it remains linear, top-to-bottom, no branching beyond one `match` for the period mapping.

### ADR-3 — Request-time Eloquent aggregates — NOT cached / NOT precomputed

- **Considered**: (a) Redis cache with TTL, (b) materialized view / summary table refreshed on every `POST /api/sales`, (c) plain Eloquent aggregates at request time.
- **Chose**: (c) request-time aggregates.
- **Why**: simplicity floor. The seeded dataset is 8 sales; even at 10,000 rows a `SUM + COUNT + GROUP BY` over a date range with the existing index on `sales.sale_date` is sub-100ms. Caching would require a Redis service, a cache key contract, and invalidation logic inside `SaleService::create()` — a new failure mode for stale dashboards. Materialized views would require a refresh schedule or trigger. Both are premature optimization for a demo. The defensible answer to "what would you do at scale?" is "materialized view refreshed by a queued job after every sale, with the dashboard tolerating a few seconds of staleness" — but we do NOT implement that here.
- **Tradeoff accepted**: every dashboard render is a fresh database round trip with 5 aggregate queries. At MVP scale this is fine; under heavy load it would not be.

### ADR-4 — Aggregate revenue from `sales.total` — NOT `SUM(sale_items.subtotal)`

- **Considered**: (a) sum `sale_items.subtotal` joined to `sales` for the date filter, (b) sum `sales.total` directly.
- **Chose**: (b) `sales.total`.
- **Why**: `sales.total` is the canonical per-sale figure, computed and frozen by `SaleService::create()` (`sales-engine` ADR-5). It is the single source of truth for "how much money did this sale represent". Summing `sale_items.subtotal` gives the same number but requires a JOIN for KPIs and for `sales_per_day` (both of which have no other reason to touch `sale_items`). One column, one table, one index — the obvious choice. `sale_items.subtotal` is reserved for `top_products` where we MUST aggregate per `product_id` (that's the whole purpose of the line-level breakdown).
- **Tradeoff accepted**: two different revenue sources in the same controller (`sales.total` for KPIs + per-day, `sale_items.subtotal` for top products). Documented inline in the controller; the reasons are different (per-sale roll-up vs per-product breakdown).

### ADR-5 — `top_products` groups by `product_id` with `item_name` snapshot for display

- **Considered**: (a) JOIN to `products.name` for display, (b) group by `product_id` and use `MAX(sale_items.item_name)` as the display name.
- **Chose**: (b) snapshot via `MAX(item_name)`.
- **Why**: `sales-engine` ADR-5 exists precisely for this — the snapshot column is the historical truth. If "Widget A" was renamed to "Widget B" after the sale, the dashboard MUST show what was actually sold. A JOIN to `products.name` would silently rewrite history. The snapshot is always populated (the `SaleService` writes it at sale time and never updates it). The `whereNotNull('sale_items.product_id')` filter excludes service lines (services have their own line type) and excludes lines whose product was hard-deleted with `ON DELETE SET NULL` (rare in this app — products with sales can only be soft-deleted, but the FK contract permits hard-delete via `php artisan tinker`). `MAX(item_name)` is a valid aggregate for a GROUP BY on `product_id` because at MVP scale a product's snapshot name doesn't vary across sales within a 90-day window.
- **Tradeoff accepted**: `MAX(item_name)` is not perfectly deterministic if the same product was sold under two different names in the window (e.g. renamed mid-period). At MVP scale this does not happen; documented as a known limitation.

### ADR-6 — `top_clients` JOIN includes soft-deleted clients via raw join — uses `withTrashed()` semantics

- **Considered**: (a) Eloquent `withTrashed()` on `Sale::with('client')`, (b) raw query-builder JOIN on `clients.id = sales.client_id` (which does not filter by `deleted_at`), (c) inner JOIN that excludes soft-deleted clients.
- **Chose**: (b) raw join — semantically equivalent to `withTrashed()` because the query builder does not auto-apply the soft-delete global scope.
- **Why**: a client with sales can never be hard-deleted (`sales.client_id` FK is `ON DELETE RESTRICT`). A client can be soft-deleted — `clients.deleted_at` is set, the row remains. Excluding soft-deleted clients from `top_clients` would hide historical revenue: "Acme Corp" was a top client, they were archived last month, but their historical buying still belongs on the chart. This mirrors `sales-engine` ADR-8 (`SaleResource` eager-loads `withTrashed()`). The query builder route (vs Eloquent `withTrashed()`) is chosen because the whole query is already query-builder-based (we need `SUM`, `COUNT`, `GROUP BY` with a JOIN — Eloquent adds no clarity here).
- **Tradeoff accepted**: a code reviewer who doesn't know the soft-delete rule might be surprised. Mitigated by an explicit inline comment in the controller: "client JOIN includes trashed clients by design — historical revenue must show who bought".

### ADR-7 — Flat response object — NOT a `JsonResource`

- **Considered**: (a) `DashboardResource` (Resource class) wrapping the envelope, (b) controller returns a plain associative array; Laravel serialises it.
- **Chose**: (b) plain array.
- **Why**: `JsonResource` is the right tool for **per-row mapping consistency** (e.g. `SaleResource` is reused everywhere a single sale is returned and guarantees the same shape across `index`, `show`, `store`). The dashboard endpoint returns **one ad-hoc envelope** that exists nowhere else and is shaped specifically for this one route. Wrapping it in a Resource would be ceremony — there is no second consumer to keep in sync, and the envelope mixes scalars (KPIs) with nested arrays (charts) that don't map onto Eloquent rows. The flat object is honest about its purpose. `AppServiceProvider` already sets `JsonResource::withoutWrapping()` (per `entity-crud`), so even if a Resource were used the wire shape would be identical.
- **Tradeoff accepted**: no centralised shape declaration — the controller is the shape. Acceptable for a one-off envelope; the TypeScript interface in `types/dashboard.ts` is the consumer-side contract that pins the shape.

### ADR-8 — Period selector: segmented buttons (3 inline) — NOT a `<Select>`

- **Considered**: (a) shadcn-vue `<Select>` with three options, (b) three inline `<Button>` components with the active period styled differently.
- **Chose**: (b) segmented buttons.
- **Why**: only three options exist (7d / 30d / 90d) and they are always visible. A `<Select>` requires a click to open, a click to select, and a focus trap — three clicks for what should be one. Segmented buttons are the canonical dashboard UX pattern (GitHub, Stripe, every analytics tool). They communicate "these are the options" at a glance and they fit a horizontal toolbar above the KPI cards. shadcn-vue `<Button>` is already used everywhere in the app — no new component to import.
- **Tradeoff accepted**: if we ever add a 4th period (e.g. 365d) the segmented row gets crowded. Trivial refactor to `<Select>` if/when that happens.

### ADR-9 — Empty-state policy: render structure + zero values + contextual message — NOT hide the dashboard

- **Considered**: (a) hide KPI cards + charts when there are 0 sales in the period, show a single empty-state component, (b) render KPI cards with `$0.00` / `0` values + render charts with empty data + show a small contextual message ("No sales in this period — try a different range or create a sale").
- **Chose**: (b) render the structure with zero data + contextual message.
- **Why**: a dashboard that disappears when empty confuses the user — they don't know if it's broken, loading, or empty. Keeping the KPI cards and chart frames visible with explicit zero values communicates "the dashboard is working; this period has no data". It also keeps the period selector visible so the user can pick a different window without re-discovering the UI. AG Charts handles empty `data: []` gracefully (renders the axes with no bars). The contextual message acts as both an explanation and a CTA toward `/sales`.
- **Tradeoff accepted**: marginally more rendering work (the charts render their axes even with no data). Acceptable.

### ADR-10 — AG Charts default theme — NOT custom M3 theming

- **Considered**: (a) custom theme mapping AG Charts options to the project's M3 design tokens (`DESIGN.md`), (b) the package's default theme.
- **Chose**: (b) default theme.
- **Why**: theming AG Charts means learning the v14 theming API surface (axis colours, series palette, tooltip colours, font stack), then mapping it to the M3 tokens — a non-trivial chunk of code that delivers pure visual polish. The motivation for this change is closing the "unused dependency" gap; default-themed charts close that gap completely. If asked "why didn't you theme the charts?", the answer is the same as ADR-12 in `sales-engine`'s relationship with theming: "scope discipline — visual polish is a separate change". This is consistent with the simplicity floor (engram `sdd-preferences/alix-sales-challenge`).
- **Tradeoff accepted**: the charts will not visually match the rest of the app. Acceptable — they will still look professional (AG Charts default is clean).

### ADR-11 — Currency formatting: `Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' })`

- **Considered**: (a) raw `.toFixed(2)` with hardcoded `$` prefix, (b) `Intl.NumberFormat` with explicit locale + currency.
- **Chose**: (b) `Intl.NumberFormat`.
- **Why**: `Intl.NumberFormat` is the standard browser API for currency, handles thousand separators, decimal-comma vs decimal-dot, and currency-symbol placement correctly. The output (`$12,345.67`) is what a senior reviewer expects to see — `.toFixed(2)` produces `$12345.67` which immediately signals "amateur shortcut". Locale + currency are hardcoded to `en-US` + `USD` because the seeded data is USD-only and `sales.total` has no currency column. The honest answer is "this is what the data is; multi-currency is out of scope".
- **Tradeoff accepted**: no runtime locale switching. Documented as out of scope.

### ADR-12 — Loading state: minimal "Loading dashboard…" indicator — full skeletons deferred

- **Considered**: (a) per-card skeleton placeholders + per-chart skeleton placeholders, (b) a single "Loading dashboard…" text indicator (or a small spinner) replacing the whole content area while `loading === true`.
- **Chose**: (b) minimal indicator for THIS change.
- **Why**: scope discipline. The change's purpose is "render real charts from real data" — that gates on a working `loading` state but does not gate on visual polish. Full skeleton-loading (matching the KPI card layout, chart axes) is a UX concern that lives in a future `ui-polish` change. Bundling it here would (1) increase the surface area of THIS change, (2) couple the dashboard's loading-state to a polish pass that hasn't started, and (3) split the interview discussion between "dashboard architecture" and "frontend polish patterns". Defer means "I made an explicit decision, not "I forgot".
- **Tradeoff accepted**: the loading state is visually unimpressive. Acceptable — it is functionally correct and short-lived (sub-100ms at MVP scale).

## Capabilities

### New Capabilities

- **`dashboard`**: aggregated KPI surface for the Sales bounded context. Backend: `GET /api/dashboard?period=7d|30d|90d` returns a flat envelope with three KPIs (`total_revenue`, `total_sales`, `avg_ticket`) plus three series (`sales_per_day`, `top_products`, `top_clients`). Frontend: `/dashboard` renders three KPI cards + three AG Charts (one bar vertical, two bar horizontal) + a segmented period selector. Uses existing `sales` + `sale_items` tables (no schema changes). Authenticated via existing Sanctum SPA cookie.

### Modified Capabilities

- **None.** `app-shell` is untouched — `Dashboard` is already the first nav item (added in `setup-monorepo-docker` / `entity-crud`) and the `/dashboard` route already exists. This change replaces the placeholder body of the route without touching navigation.

## Affected Areas

| Area | Files | Type of change |
|------|-------|----------------|
| Backend routes | `apps/api/routes/api.php` | modified (one line — `Route::get('dashboard', …)`) |
| Backend controller | `apps/api/app/Http/Controllers/Api/DashboardController.php` | created (thin, single `index()` method) |
| Backend feature tests | `apps/api/tests/Feature/DashboardControllerTest.php` | created |
| Frontend view | `apps/web/src/views/DashboardView.vue` | replaced (placeholder → real implementation) |
| Frontend component | `apps/web/src/components/entities/KpiCard.vue` | created |
| Frontend store | `apps/web/src/stores/dashboard.ts` | created |
| Frontend types | `apps/web/src/types/dashboard.ts` | created |
| Frontend component test | `apps/web/src/views/DashboardView.spec.ts` | created |
| Docs | `README.md` | modified (add Dashboard section) |

No migrations. No new dependencies. No router or sidebar changes.

## Risks

| Risk | Severity | Mitigation |
|------|----------|------------|
| AG Charts v14 API surface differs from the assistant's training cutoff (`<AgCharts>` component name, `options` prop shape, series `type` strings) | MEDIUM | Verify at apply time by reading `node_modules/ag-charts-vue3/dist/types/*` and the official v14 docs before writing chart configs. Encode the verified shapes in `types/dashboard.ts` + the chart `computed` refs. |
| Query performance ceiling assumed at <10k sales rows | LOW | Documented; index on `sales.sale_date` already exists (from `sales-engine`). Documented future answer: "materialized view refreshed by a queued job after every sale". |
| `MAX(item_name)` non-determinism if a product was renamed mid-period (ADR-5) | LOW | At MVP scale products do not rename between sales in a 90-day window. Documented inline. |
| `top_clients` returns soft-deleted clients — surprises code reviewers (ADR-6) | LOW | Explicit inline comment in the controller. |
| Empty-state with `total_sales: 0` could produce `avg_ticket = NaN` on the frontend | LOW | Backend returns `"0.00"` (string) when `sales.count() === 0`; frontend never divides client-side. |
| Period boundary off-by-one (inclusive vs exclusive) | LOW | `whereBetween` is inclusive on both ends; both bounds are server-computed from the `period` param (no raw client dates accepted, prevents SQL injection AND off-by-one ambiguity). |

## Migration / Data Impact

- **No new tables, no new columns, no new indexes, no data backfill.**
- The dashboard reads only from `sales` (header) and `sale_items` (detail) plus a JOIN to `clients` for `top_clients`. All three tables already exist from `sales-engine` + `entity-crud`.
- Existing seeders are sufficient — the `SaleSeeder` produces 8 sales across 3 dates which is enough to exercise the period filter, the per-day chart (multiple dates), and the top-N aggregations (multiple clients, multiple products).

## Rollback Plan

- Delete `DashboardController.php` and the route line in `routes/api.php`.
- Restore the placeholder `DashboardView.vue` (one-liner welcome message).
- Delete `KpiCard.vue`, `stores/dashboard.ts`, `types/dashboard.ts`, `DashboardView.spec.ts`, `DashboardControllerTest.php`.
- No data to revert (read-only change).

## Dependencies

**Upstream (must be complete)**:
- `setup-monorepo-docker` ✅ — provides the AG Charts dependency, the `/dashboard` route, the `Dashboard` sidebar item.
- `auth-sanctum` ✅ — provides the `auth:sanctum` middleware group the new route lives in.
- `entity-crud` ✅ — provides `AppLayout`, the shadcn-vue `<Button>`, `AppServiceProvider::withoutWrapping()`.
- `sales-engine` ✅ — provides `sales` + `sale_items` tables, the `SaleSeeder`, the canonical `sales.total` figure, the `item_name` snapshot column.

**Downstream (this change unblocks)**:
- `ui-polish` (future) — KPI card skeletons + AG Charts custom theming layered on top of this MVP shape.

## Success Criteria

- [ ] `docker compose exec api php artisan test --filter=DashboardControllerTest` passes — auth, KPI math, empty state, period windowing, snapshot surfacing, soft-deleted client surfacing.
- [ ] `GET /api/dashboard` (no `period`) returns 200 with `period: "30d"` and the full envelope shape.
- [ ] `GET /api/dashboard?period=7d` shrinks the window to the last 7 days; `90d` extends to 90.
- [ ] `GET /api/dashboard` with no sales in the period returns 200 with `total_revenue: "0.00"`, `total_sales: 0`, `avg_ticket: "0.00"`, empty arrays for the three series.
- [ ] `GET /api/dashboard` without a valid Sanctum cookie returns 401.
- [ ] Browser: navigate to `/dashboard` after seeding → three KPI cards render with USD-formatted values, three charts render with AG Charts default theme.
- [ ] Browser: clicking 7d / 30d / 90d updates all three KPIs and all three charts; the active button is visually highlighted.
- [ ] Browser: `ag-charts-vue3` appears in the bundle (`pnpm build && ls dist/assets/` shows an AG Charts chunk).
- [ ] No edit/delete actions or write controls anywhere on the dashboard (read-only by construction).
- [ ] `top_products` renders the snapshot `item_name` even when the referenced product has been soft-deleted (verified by a feature test scenario).
- [ ] `top_clients` includes a soft-deleted client when that client has historical revenue in the period (verified by a feature test scenario).
