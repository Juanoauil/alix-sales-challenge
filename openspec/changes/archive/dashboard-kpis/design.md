# Design — dashboard-kpis

## 1. Context

This change replaces the 22-line `DashboardView.vue` placeholder with three KPI cards and three AG Charts views, fed by ONE new read-only backend endpoint that aggregates the sales data already shipped by `sales-engine`. The motivation is twofold and architecturally significant for the interview: `ag-charts-vue3@^14.0.0` is listed as a production dependency yet `rg "ag-charts" apps/web/src` returns zero hits — installed but never imported — and the `/dashboard` route renders a welcome placeholder. `dashboard-kpis` closes both gaps in a single change.

The architectural posture is the **inverse of `sales-engine`**, and that contrast IS the interview script for ADR-2. Where `sales-engine` justified a `SaleService` because it owns a transactional boundary, three row locks, four business rules, and a multi-step read-modify-write under concurrency, this change is a pure READ surface: five aggregate `SELECT` queries with zero business rules, zero rollback semantics, zero multi-step coordination. The rule of this codebase, established in `entity-crud` ADR-B1 and reinforced in `sales-engine` ADR-3, is:

> **Service class iff (transactional boundary) AND (business rules). Reads → thin controller.**

Dashboard is neither — it reads, doesn't write. The defense for "why no `DashboardService` when you have a `SaleService`?" is the rule above, with `SaleService` as the concrete existence-proof of when a Service IS justified. Keeping the rule consistent across the codebase IS the architectural argument.

Three architectural splits recur through the ADRs:

1. **Single endpoint, flat envelope.** One round-trip, one loading state, one error state. `JsonResource` is the wrong tool for a one-shot aggregate response (ADR-1, ADR-7).
2. **Aggregate from the canonical source.** Revenue comes from `sales.total` (frozen by `SaleService::create()` per `sales-engine` ADR-5), product breakdown comes from `sale_items.subtotal`. Different sources, different reasons (ADR-4, ADR-5).
3. **Read-side respects soft-delete the same way the write side does.** `top_clients` includes soft-deleted clients because historical revenue must show who bought — same `withTrashed()` semantics as `SaleResource` (ADR-6, mirrors `sales-engine` ADR-8).

The frontend follows the patterns `entity-crud` and `sales-engine` established (Pinia store per surface, types file, Vitest component test mirroring `SalesView.spec.ts` structure) with one deliberate divergence: NO `JsonResource` and NO Sheet/Dialog UI (dashboard is render-only — no forms, no detail drilldown — ADR-7 + Out of Scope).

---

## 2. Architecture Decisions

### ADR-1 — Single `GET /api/dashboard?period=...` endpoint — NOT N endpoints

- **Decision**: One endpoint returns the full envelope (3 KPIs + 3 series). Period is a query param; default `30d`.
- **Context**: The three series (`sales_per_day`, `top_products`, `top_clients`) are always requested together — the period selector applies to all of them.
- **Alternatives considered**:
  - **(a) One endpoint per widget**: `/api/dashboard/kpis`, `/api/dashboard/sales-per-day`, `/api/dashboard/top-products`, `/api/dashboard/top-clients`. N=4 routes.
  - **(b) Single endpoint returning everything.**
- **Chosen because**:
  - **One HTTP call, one loading state, one error state.** N endpoints means N round-trips on mount, N loading flags to coordinate, and N places to keep the `period` filter in sync.
  - **Independent-cache-granularity does not apply at this scale.** The argument for N endpoints in some apps is "cache `top_products` longer than `sales_per_day`". We don't cache (ADR-3), so the argument is vacuous.
  - **Frontend simplicity.** `useDashboardStore.fetch(period)` is one action; the store has one `current` ref instead of four. Component is one `<Suspense>`-shaped loading state instead of four.
- **Consequences**:
  - **Positive**: minimum HTTP surface; minimum frontend state; minimum loading-state coordination.
  - **Negative**: the four sections are coupled — a change to one widget re-serializes the whole envelope. Negligible: they all share the same `period` filter and the same data source.

---

### ADR-2 — Thin controller — NOT a `DashboardService` — THE interview question

- **Decision**: `DashboardController::index(DashboardIndexRequest $request)` runs Eloquent + query-builder aggregations directly and returns a plain associative array. NO `app/Services/DashboardService.php` class.
- **Context**: The project has a `SaleService` (sales-engine ADR-3) that owns `DB::transaction`, `lockForUpdate()`, four business rules, snapshot persistence, and stock decrement. A naive reading of "always use Services" would suggest a `DashboardService` for symmetry. The interview question this change MUST answer is "you have a `SaleService`, why no `DashboardService`?" — and the answer must be principled, not ad-hoc.
- **Alternatives considered**:
  - **(a) `DashboardService` class** injected into the controller, with `index(string $period): array` running the queries.
  - **(b) Thin controller** with queries inline in `DashboardController::index()`.
  - **(c) Query objects** (one class per query — `TotalRevenueQuery`, `TopProductsQuery`, etc.) — maximum decomposition.
- **Chosen because**:
  - **The project rule is: Service class iff `(transactional boundary) AND (business rules)`.** This was established explicitly in `entity-crud` ADR-B1 ("Clients/Products/Services have no business rules, no transactional boundary — thin controllers") and reinforced in `sales-engine` ADR-3 ("`SaleService` owns the transaction, the locks, the four rules — earned its keep"). Dashboard has NEITHER condition. It's pure `SELECT`. A Service layer would be empty ceremony.
  - **`SaleService` is the existence-proof of when a Service IS justified.** "Why no Dashboard Service?" → "Because the dashboard reads, doesn't write. `SaleService` owns a transaction and four rules. Dashboard owns zero of either. The rule is the same; the conditions differ." Defensible, principled, consistent.
  - **Query objects are over-decomposed for five queries called from one method.** Five extra class files (`TotalRevenueQuery`, `SalesPerDayQuery`, `TopProductsQuery`, `TopClientsQuery`, `AvgTicketQuery`) for code that fits in 80 controller lines and never needs to be reused outside `DashboardController::index()`. Wrong cost/benefit.
  - **Read-only controllers stay top-to-bottom linear.** No branching beyond a single `match` for period mapping; the controller IS the algorithm. Adding indirection (Service or query objects) makes the algorithm harder to follow, not easier.
- **Consequences**:
  - **Positive**: pattern consistency with `entity-crud` (which also rejected Services); the contrast with `sales-engine` is sharp and defensible; no extra files; the algorithm is one method.
  - **Negative**: the `index()` method is ~80 lines including 5 query calls. Acceptable — it remains linear top-to-bottom and is unit-testable as a Feature test (no HTTP-vs-Service-boundary mocking distinction; the test posts a request and asserts the envelope).

---

### ADR-3 — Request-time Eloquent aggregates — NOT cached, NOT precomputed

- **Decision**: Every `GET /api/dashboard` request runs 5 aggregate queries fresh against the live tables. NO Redis cache, NO materialized view, NO summary table refreshed on `POST /api/sales`.
- **Context**: Aggregation endpoints are textbook caching candidates. The senior interview question is "what about scale?"
- **Alternatives considered**:
  - **(a) Redis cache** with TTL per `(period)` key, invalidated by `SaleService::create()`.
  - **(b) Materialized view** / summary table refreshed by a queued job.
  - **(c) Request-time aggregates** with plain Eloquent.
- **Chosen because**:
  - **Simplicity floor.** The seeded dataset is ~8 sales; even at 10,000 rows a `SUM + COUNT + GROUP BY` over a 90-day window with the existing `sales.sale_date` index is sub-100ms.
  - **Caching introduces failure modes.** New service (Redis), new key contract, new invalidation logic inside `SaleService::create()`, new risk of stale dashboards. Premature for MVP.
  - **Materialized views need a refresh schedule.** Either trigger-on-write (entangles `SaleService` with dashboard concerns) or cron (stale window). Neither is justifiable at this data scale.
  - **The defensible "at scale" answer is documented, not built.** "What if you had 10M sales?" → "Materialized view refreshed by a queued job after every sale; dashboard tolerates a few seconds of staleness". We say this in the interview; we don't ship it.
- **Consequences**:
  - **Positive**: zero new infrastructure; queries are obvious; no invalidation bugs.
  - **Negative**: every render is a fresh DB round-trip with 5 aggregates. At MVP scale it's fine; under heavy load it would not be. Documented in Risks.

---

### ADR-4 — Aggregate revenue from `sales.total` — NOT `SUM(sale_items.subtotal)`

- **Decision**: `total_revenue` and the per-day series both `SUM(sales.total)`. `sale_items.subtotal` is reserved for `top_products` where per-product breakdown REQUIRES line-level data.
- **Context**: Both columns sum to the same number — `sales.total` is the snapshot of `SUM(sale_items.subtotal)` per sale, computed inside `SaleService::create()` and persisted in the same transaction as the items (sales-engine ADR-5 + section 5 step 6). They're guaranteed consistent.
- **Alternatives considered**:
  - **(a) `SUM(sale_items.subtotal)` with a JOIN** to `sales` for the date filter — same number, different path.
  - **(b) `SUM(sales.total)` directly** on the `sales` table.
  - **(c) Defense-in-depth: SUM both and assert equality** — catches snapshot drift bugs.
- **Chosen because**:
  - **`sales.total` is the canonical figure.** It's the single column representing "how much money did this sale represent", frozen at creation. One table, one column, one index — the obvious choice.
  - **No JOIN needed for KPIs or per-day chart.** Both KPIs (`total_revenue`, `total_sales`, `avg_ticket`) and the `sales_per_day` series only touch the `sales` table. A JOIN to `sale_items` would be redundant work and an extra index to think about.
  - **The integrity check is theoretically interesting but practically unnecessary.** `sales.total` is set in the SAME transaction as the items, by the SAME Service method, and is never updated after creation (ADR-9 of sales-engine: append-only). The only way drift could occur is direct SQL — explicitly out of scope.
  - **`top_products` MUST use `sale_items.subtotal`.** That query groups by `product_id` — header-level `sales.total` doesn't carry the breakdown. Two different revenue sources in the same controller because two different aggregation grains; documented inline.
- **Consequences**:
  - **Positive**: simplest possible query for KPIs + per-day; no JOIN; index on `sale_date` is sufficient.
  - **Negative**: two revenue sources in the same controller. Documented in the controller doc-block ("KPIs and per-day use `sales.total` — canonical roll-up. `top_products` uses `sale_items.subtotal` — per-product breakdown requires line-level grain.").

---

### ADR-5 — `top_products` GROUP BY `product_id` with `MAX(item_name)` snapshot — NOT JOIN to `products.name`

- **Decision**: `SaleItem::query()->whereNotNull('product_id')->select('product_id')->selectRaw('MAX(item_name) as name, SUM(subtotal) as revenue, SUM(quantity) as units_sold')->groupBy('product_id')->orderByDesc('revenue')->limit(5)->get()`. The `name` field is read from the snapshot column `sale_items.item_name`, NOT from a JOIN to `products`.
- **Context**: `sales-engine` ADR-5 establishes that `sale_items.item_name` is a snapshot frozen at sale time. The dashboard's `top_products` widget is its first read consumer outside the sale detail view.
- **Alternatives considered**:
  - **(a) LEFT JOIN to `products` for the live `products.name`** — current name, current state.
  - **(b) GROUP BY `product_id` + `MAX(item_name)` snapshot** — historical name as it appeared on the sale.
  - **(c) GROUP BY `item_name`** — group on the snapshot string itself.
- **Chosen because**:
  - **Snapshot is the historical truth — same rule as `SaleResource`.** If "Widget A" was renamed to "Widget B" after the sale, the dashboard MUST show what was actually sold. A LEFT JOIN to `products.name` would silently rewrite history, violating `sales-engine` ADR-5. The product detail page can show the current name; the historical dashboard must not.
  - **GROUP BY `item_name`** would split the same product into two rows if it was renamed mid-period (sold as "Widget A" once, sold as "Widget B" twice — `top_products` would show both). GROUP BY `product_id` correctly aggregates the product across both names.
  - **`MAX(item_name)` is a valid aggregate.** SQL requires every non-grouped column to be aggregated. At MVP scale a product's snapshot name is stable within a 90-day window — `MAX` returns a determinate value. If the same product was sold under two snapshot names in the window, `MAX` picks one (lexicographically later). Documented as a known limitation; in practice products don't get renamed between sales in a 90-day demo window.
  - **`whereNotNull('product_id')` excludes service lines.** Per `sales-engine` ADR-2, a line is product XOR service; service lines (`product_id IS NULL, service_id IS NOT NULL`) are not products and don't belong on this widget. The filter also excludes lines whose product was hard-deleted (rare — products with sales can only be soft-deleted via the API; hard-delete is only possible via direct DB and sets `product_id` to NULL).
- **Consequences**:
  - **Positive**: historical fidelity; soft-delete-safe; one table, no JOIN to `products`.
  - **Negative**: `MAX(item_name)` is non-deterministic if a product was sold under multiple snapshot names within the period. Acceptable at MVP scale.

---

### ADR-6 — `top_clients`: TWO queries (aggregate + `Client::withTrashed()` lookup) — NOT one mega-JOIN

- **Decision**: Step 1: aggregate by `client_id` in the `sales` table — `Sale::whereBetween('sale_date', [...])->select('client_id')->selectRaw('SUM(total) as revenue, COUNT(*) as sales')->groupBy('client_id')->orderByDesc('revenue')->limit(5)->get()`. Step 2: collect the 5 `client_id`s and resolve names via `Client::withTrashed()->whereIn('id', $ids)->get()->keyBy('id')`. Merge in PHP.
- **Context**: The same architectural concern as `SaleResource` (sales-engine ADR-8): historical client attribution must survive soft-delete. The implementation question is whether to express it as one query with a JOIN or two queries with a PHP merge.
- **Alternatives considered**:
  - **(a) One mega-JOIN** with `query()->join('clients', ...)` and a raw join to bypass the soft-delete global scope.
  - **(b) Two queries**: aggregate first, then look up the 5 client names with `Client::withTrashed()`.
  - **(c) Eloquent `withTrashed()` + `withSum`** — Eloquent-idiomatic but more magical.
- **Chosen because**:
  - **Two queries beat one in clarity for this case.** The aggregate query is a clean `GROUP BY client_id` on a single table (`sales`); the lookup query is a clean `whereIn('id', $ids)` on `clients` with explicit `withTrashed()`. Each step expresses ONE thing. A mega-JOIN tangles the soft-delete bypass (raw join because the query builder doesn't apply the global scope) with the aggregation — code reviewer has to think about both at once.
  - **`withTrashed()` semantics are explicit at the lookup.** Same pattern as the proposed `SaleResource` (sales-engine ADR-8) — when we want to include trashed clients, we say so where we resolve them. Future readers see `Client::withTrashed()` and know exactly what it means. A raw join with no `withTrashed()` keyword is a footgun (reviewer assumes soft-deleted clients are filtered; they're not).
  - **Performance is identical at this scale.** Two queries on indexed columns (`sales.client_id` and `clients.id` PK), max 5 rows on the second — sub-millisecond combined. Not a concern.
  - **Consistency with the codebase's soft-delete pattern.** `SaleController::show` uses `->load(['client' => fn ($q) => $q->withTrashed()])`. `SaleResource` reads from the eager-loaded relation. The dashboard's `top_clients` follows the same convention: explicit `withTrashed()` at the read site.
- **Consequences**:
  - **Positive**: each query is one concern; soft-delete semantics are explicit; mirrors the established `SaleResource` pattern; trivial to test (the feature test seeds a soft-deleted client with sales and asserts it appears).
  - **Negative**: two queries instead of one. Negligible at this scale.

---

### ADR-7 — Flat response array — NOT a `JsonResource`

- **Decision**: `DashboardController::index()` returns a plain associative array (Laravel serialises it). NO `DashboardResource` class.
- **Context**: Every other endpoint in the app uses `JsonResource` (`ClientResource`, `ProductResource`, `ServiceResource`, `SaleResource`). The `AppServiceProvider` already configures `JsonResource::withoutWrapping()` (entity-crud ADR-B7).
- **Alternatives considered**:
  - **(a) `DashboardResource`** wrapping the envelope.
  - **(b) Plain associative array** — controller IS the shape.
- **Chosen because**:
  - **`JsonResource` is for per-row mapping consistency.** `SaleResource` is reused across `index`, `show`, `store` — the Resource guarantees the wire shape stays identical at all three callsites. The dashboard endpoint returns ONE ad-hoc envelope at ONE callsite — there is no second consumer to keep in sync.
  - **The envelope mixes scalars and arrays.** KPIs are flat scalars (`total_revenue`, `total_sales`, `avg_ticket`); series are arrays of objects (`sales_per_day[]`, `top_products[]`, `top_clients[]`). `JsonResource` is shaped for row-to-object mapping — the envelope doesn't map onto a single Eloquent row.
  - **Wire shape is identical either way.** `withoutWrapping()` is already set, so a Resource would also emit a bare object — no `data` key wrapper. No semantic difference.
  - **The TypeScript interface is the consumer-side contract.** `types/dashboard.ts` (`DashboardData` interface) pins the shape end-to-end; no PHP Resource needed for symmetry.
- **Consequences**:
  - **Positive**: no extra file; no ceremony; the controller IS the shape contract; the TypeScript interface mirrors it directly.
  - **Negative**: no centralized PHP shape declaration. Acceptable for a one-off envelope.

---

### ADR-8 — Period selector: 3 inline segmented buttons — NOT a `<Select>`

- **Decision**: Three `<Button>` components inline (`7d`, `30d`, `90d`) in `DashboardView.vue`, with the active period styled via `variant="default"` and the others `variant="outline"`. Inline in `DashboardView.vue` — NO separate `PeriodSelector.vue` component.
- **Alternatives considered**:
  - **(a) shadcn-vue `<Select>`** with three options.
  - **(b) Three inline `<Button>` components** (segmented control pattern).
  - **(c) Extract a `PeriodSelector.vue` component** for the segmented row.
- **Chosen because**:
  - **3 options are always visible — a Select hides them.** A `<Select>` requires a click to open, a click to select, focus-trap management — three clicks for what should be one. Segmented buttons are the canonical dashboard UX (GitHub, Stripe, every analytics tool).
  - **Inline keeps it local.** Three Buttons + a `period` ref + a `setPeriod(p)` function inside `<script setup>` is ~10 lines. Extracting `PeriodSelector.vue` would add a new file, a `defineProps<{modelValue: Period}>`, a `defineEmits<{'update:modelValue'}>`, and a re-import — pure ceremony for code used in exactly one view.
  - **`<Button>` is already imported everywhere.** No new shadcn-vue component to wire up.
- **Consequences**:
  - **Positive**: minimum surface area; canonical UX; no new component.
  - **Negative**: if we ever add a 4th period (365d) the segmented row gets crowded. Trivial refactor — extract to `PeriodSelector.vue` or switch to `<Select>` at that time. YAGNI today.

---

### ADR-9 — Empty-state policy: render structure + zero values + contextual message — NOT hide the dashboard

- **Decision**: When `total_sales === 0` for the period, render the KPI cards with `$0.00 / 0 / $0.00` values and the charts with empty `data: []` (AG Charts renders the axes with no bars). Show a small contextual message above the grid: "No sales in this period — try a different range or create a sale".
- **Alternatives considered**:
  - **(a) Hide the KPI cards + charts**, show a single empty-state component.
  - **(b) Render the structure with zero data + contextual message.**
- **Chosen because**:
  - **A dashboard that disappears when empty confuses the user.** They can't tell if it's broken, loading, or empty. Keeping the cards + chart frames visible with explicit zero values communicates "the dashboard is working; this period has no data."
  - **Keeps the period selector visible.** User can pick a different window without re-discovering the UI.
  - **AG Charts handles empty data gracefully.** Empty `data: []` renders the axes with no bars; no special-casing required.
  - **Contextual message is both explanation and CTA.** Points the user toward `/sales` to create one.
- **Consequences**:
  - **Positive**: clear UX; no hidden states; one render path.
  - **Negative**: marginally more rendering work (axes draw with no data). Negligible.

---

### ADR-10 — AG Charts default theme — NOT custom M3 theming

- **Decision**: All three `<AgCharts>` instances use the default theme. No `theme` option set in `AgChartOptions`. No CSS import.
- **Alternatives considered**:
  - **(a) Custom theme** mapping the M3 design tokens (`DESIGN.md`) to AG Charts options.
  - **(b) Default theme.**
- **Chosen because**:
  - **Theming AG Charts means learning the v14 theming API surface.** Axis colours, series palette, tooltip colours, font stack — non-trivial code that delivers pure visual polish.
  - **The motivation is "library is wired up correctly".** Default-themed charts close the "unused dependency" gap fully. The interview question "does it work?" gets a yes; "does it match the brand?" is the follow-up that lives in `ui-polish`.
  - **Scope discipline.** Visual polish is a separate change. Same logic as ADR-12 of sales-engine (no skeletons in MVP).
  - **v14 self-contained.** No CSS import required (Theming API is JS-driven, unlike older versions). One less footgun.
- **Consequences**:
  - **Positive**: zero theming code; charts look professional out of the box.
  - **Negative**: charts won't match the M3 palette. Deferred to `ui-polish`.

---

### ADR-11 — Currency: `Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' })`

- **Decision**: `KpiCard.vue` formats numeric values with `Intl.NumberFormat`. Locale `en-US`, currency `USD`, both hardcoded.
- **Alternatives considered**:
  - **(a) Raw `.toFixed(2)` with hardcoded `$` prefix**.
  - **(b) `Intl.NumberFormat` with explicit locale + currency.**
  - **(c) Runtime locale detection** from `navigator.language`.
- **Chosen because**:
  - **`Intl.NumberFormat` is the standard browser API.** Handles thousand separators, decimal placement, currency-symbol placement correctly across locales.
  - **`.toFixed(2)` is an amateur shortcut.** Produces `$12345.67` (no thousand separator). Senior reviewer recognises the difference instantly.
  - **`en-US` + `USD` is honest.** Seeded data is USD; `sales.total` has no currency column. Multi-currency is out of scope. Hardcoding is the truthful representation.
  - **Runtime locale detection adds complexity for zero gain at MVP.** All seed data is USD; the user's locale doesn't change the underlying amount.
- **Consequences**:
  - **Positive**: standard API; correct formatting; defensible "why hardcoded".
  - **Negative**: no runtime locale switching. Documented out of scope.

---

### ADR-12 — Loading state: minimal "Loading dashboard…" text — full skeletons deferred

- **Decision**: While `loading === true`, replace the whole content area with a single `<div>Loading dashboard…</div>` (or equivalent shadcn-vue minimal indicator). NO per-card skeleton placeholders, NO per-chart skeleton placeholders.
- **Alternatives considered**:
  - **(a) Per-card + per-chart skeleton placeholders** matching the final layout.
  - **(b) Single text indicator** for the whole loading state.
- **Chosen because**:
  - **Scope discipline.** The change's purpose is "render real charts from real data" — gates on a working `loading` state, doesn't gate on visual polish.
  - **Full skeletons are a UX-polish change.** Matching the KPI card height + chart axes layout is its own design effort and belongs in `ui-polish`.
  - **Bundling polish here couples concerns.** The dashboard's loading state would be locked to a polish pass that hasn't started; the interview discussion splits between "dashboard architecture" and "frontend polish patterns".
- **Consequences**:
  - **Positive**: minimum surface; explicit defer (not "forgot").
  - **Negative**: loading state is visually unimpressive. Acceptable — short-lived (sub-100ms at MVP scale).

---

## 3. Data Model

**NO schema changes.** No migrations, no new tables, no new columns, no new indexes, no new factories, no new seeders. The dashboard READS from tables already shipped by `sales-engine` and `entity-crud`.

### Tables consumed (read-only)

| Table          | Columns read                                       | Used by                                              |
|----------------|----------------------------------------------------|------------------------------------------------------|
| `sales`        | `id`, `client_id`, `sale_date`, `total`            | KPIs (total_revenue, total_sales, avg_ticket), `sales_per_day`, `top_clients` (aggregate step) |
| `sale_items`   | `product_id`, `item_name`, `quantity`, `subtotal` (+ `sale_id` for the JOIN/whereHas)  | `top_products`                                       |
| `clients`      | `id`, `name`, `deleted_at`                         | `top_clients` (name resolution step — `withTrashed()`) |
| `products`     | **NOT joined**                                     | Snapshot (`sale_items.item_name`) is the source of truth (ADR-5) |

### Index dependencies (already exist)

- `sales.sale_date` index — created in `2026_06_29_230000_create_sales_table.php` line 35 (sales-engine ADR-11). Required for `whereBetween('sale_date', [...])` to be O(log N + range).
- `sales.client_id` index — created in the same migration. Required for the `top_clients` aggregate to be efficient.
- `sale_items.product_id` index — created in `2026_06_29_240000_create_sale_items_table.php` line 50 (for sales-engine Rule b). Required for the `top_products` GROUP BY.
- `clients.id` PRIMARY KEY — trivially indexed. Required for the `top_clients` name lookup.

**No new indexes required.** Every aggregation hits an existing index.

### FK behaviour relevant to the dashboard

- `sales.client_id ON DELETE RESTRICT` — a client with sales can only be soft-deleted (`deleted_at` set, row remains). `Client::withTrashed()->whereIn('id', ...)` always finds the row. ADR-6.
- `sale_items.product_id ON DELETE SET NULL` — a hard-deleted product (only possible via direct DB) nulls the FK; the snapshot `item_name` keeps the line readable. `whereNotNull('product_id')` excludes nulled lines from `top_products`. ADR-5.

---

## 4. API Surface

All routes are inside the existing `auth:sanctum` middleware group in `routes/api.php`. CORS, session, and CSRF inherit from `auth-sanctum`.

| Method | Path                            | Auth    | Request                  | Response                                           | Notes |
|--------|---------------------------------|---------|--------------------------|----------------------------------------------------|-------|
| GET    | `/api/dashboard`                | sanctum | `?period=7d\|30d\|90d`   | 200 — flat envelope (see below)                    | `period` defaults to `30d`. ADR-1. |

### Request validation

`StoreDashboardRequest` does not exist — this is GET, not POST. Validation lives in `DashboardIndexRequest extends FormRequest`:

```php
public function rules(): array
{
    return [
        'period' => ['nullable', Rule::in(['7d', '30d', '90d'])],
    ];
}

public function validated($key = null, $default = null): array
{
    // Default to 30d if not provided
    return array_merge(['period' => '30d'], parent::validated($key, $default));
}
```

**Validation status codes**: 422 if `period` is provided but not one of the three values. In practice the segmented buttons can only emit valid values; 422 is reserved for direct API callers.

### Response shape (flat envelope, no JsonResource — ADR-7)

```json
{
  "period": "30d",
  "starts_at": "2026-05-31",
  "ends_at": "2026-06-29",
  "total_revenue": "12345.67",
  "total_sales": 42,
  "avg_ticket": "293.94",
  "sales_per_day": [
    { "date": "2026-06-15", "revenue": "523.10", "sales": 3 },
    { "date": "2026-06-16", "revenue": "1200.00", "sales": 5 }
  ],
  "top_products": [
    { "product_id": 5, "name": "Widget Pro", "revenue": "3200.00", "units_sold": 16 },
    { "product_id": 3, "name": "Gizmo Lite", "revenue": "1800.00", "units_sold": 24 }
  ],
  "top_clients": [
    { "client_id": 7, "name": "Acme Corp", "revenue": "4100.00", "sales": 12 },
    { "client_id": 11, "name": "Foo Industries (archived)", "revenue": "900.00", "sales": 3 }
  ]
}
```

**Notes**:
- `total_revenue`, `avg_ticket`, `revenue` are decimal strings (Laravel's `decimal:2` cast serialises as string).
- `total_sales`, `sales`, `units_sold` are integers.
- `starts_at` / `ends_at` are inclusive ISO date strings — server-computed from `period`, never accepted from the client.
- `avg_ticket` is `"0.00"` (string) when `total_sales === 0` — backend guards division (see Section 5).
- `top_clients[].name` reflects the snapshot of the live client name; the suffix `(archived)` is a frontend rendering decision (NOT a backend concern), shown only when `deleted_at !== null` on the resolved client.

---

## 5. Backend — Aggregation Query Catalog

`DashboardController::index(DashboardIndexRequest $request)` runs five queries in this order. Pseudocode below; every query labeled with the ADR it implements.

```php
public function index(DashboardIndexRequest $request): array
{
    $period   = $request->validated()['period'];
    $endsAt   = now()->toDateString();
    $startsAt = now()->subDays(match ($period) {
        '7d'  => 7,
        '30d' => 30,
        '90d' => 90,
    })->toDateString();

    // ── 1. KPIs: total_revenue + total_sales — ONE query (ADR-4) ─────────────
    $kpi = Sale::whereBetween('sale_date', [$startsAt, $endsAt])
        ->selectRaw('COALESCE(SUM(total), 0) as total_revenue, COUNT(*) as total_sales')
        ->first();
    $totalRevenue = (string) number_format((float) $kpi->total_revenue, 2, '.', '');
    $totalSales   = (int) $kpi->total_sales;
    // Guard division — backend NEVER returns NaN (proposal Risks row 5)
    $avgTicket    = $totalSales > 0
        ? (string) number_format($kpi->total_revenue / $totalSales, 2, '.', '')
        : '0.00';

    // ── 2. sales_per_day — vertical bar chart series (ADR-4) ─────────────────
    $salesPerDay = Sale::whereBetween('sale_date', [$startsAt, $endsAt])
        ->select('sale_date as date')
        ->selectRaw('SUM(total) as revenue, COUNT(*) as sales')
        ->groupBy('sale_date')
        ->orderBy('sale_date')
        ->get();

    // ── 3. top_products — line-level breakdown (ADR-5) ───────────────────────
    $topProducts = SaleItem::query()
        ->whereHas('sale', fn ($q) => $q->whereBetween('sale_date', [$startsAt, $endsAt]))
        ->whereNotNull('product_id')
        ->select('product_id')
        ->selectRaw('MAX(item_name) as name, SUM(subtotal) as revenue, SUM(quantity) as units_sold')
        ->groupBy('product_id')
        ->orderByDesc('revenue')
        ->limit(5)
        ->get();

    // ── 4. top_clients — TWO queries: aggregate + withTrashed lookup (ADR-6) ─
    $clientAgg = Sale::whereBetween('sale_date', [$startsAt, $endsAt])
        ->select('client_id')
        ->selectRaw('SUM(total) as revenue, COUNT(*) as sales')
        ->groupBy('client_id')
        ->orderByDesc('revenue')
        ->limit(5)
        ->get();
    $clients = Client::withTrashed()
        ->whereIn('id', $clientAgg->pluck('client_id'))
        ->get()
        ->keyBy('id');
    $topClients = $clientAgg->map(fn ($row) => [
        'client_id' => $row->client_id,
        'name'      => $clients[$row->client_id]->name ?? '(unknown)',
        'revenue'   => $row->revenue,
        'sales'     => $row->sales,
    ]);

    // ── 5. Assemble flat envelope (ADR-7) ────────────────────────────────────
    return [
        'period'        => $period,
        'starts_at'     => $startsAt,
        'ends_at'       => $endsAt,
        'total_revenue' => $totalRevenue,
        'total_sales'   => $totalSales,
        'avg_ticket'    => $avgTicket,
        'sales_per_day' => $salesPerDay,
        'top_products'  => $topProducts,
        'top_clients'   => $topClients,
    ];
}
```

### Query summary

| # | Output                  | Source table   | ADR     | Notes |
|---|-------------------------|----------------|---------|-------|
| 1 | `total_revenue/sales`   | `sales`        | ADR-4   | ONE query — `SUM` + `COUNT` together. `avg_ticket` computed in PHP with division-by-zero guard. |
| 2 | `sales_per_day`         | `sales`        | ADR-4   | `GROUP BY sale_date`, ordered ascending. |
| 3 | `top_products`          | `sale_items`   | ADR-5   | `whereHas('sale')` for date filter, `whereNotNull('product_id')`, `MAX(item_name)` snapshot. |
| 4 | `top_clients`           | `sales` + `clients` | ADR-6 | TWO queries — aggregate then `Client::withTrashed()->whereIn`. |

**Total**: 5 queries per request. All sub-100ms at MVP scale (8 sales seeded, ceiling assumed <10k).

---

## 6. Frontend Component Tree

```
main.ts
└── App.vue
    └── / (AppLayout — meta: { requiresAuth: true })
        ├── <AppSidebar />  (unchanged — Dashboard is already nav item #1)
        └── <main><RouterView /></main>
            └── /dashboard                          ← REPLACED
                └── DashboardView.vue               ← REPLACED
                    ├── <header>
                    │   ├── h1 "Dashboard"
                    │   └── period segmented buttons (inline, ADR-8)
                    │       ├── <Button :variant="period === '7d' ? 'default' : 'outline'" @click="setPeriod('7d')">7d</Button>
                    │       ├── <Button :variant="period === '30d' ? 'default' : 'outline'" @click="setPeriod('30d')">30d</Button>
                    │       └── <Button :variant="period === '90d' ? 'default' : 'outline'" @click="setPeriod('90d')">90d</Button>
                    ├── v-if="dashboardStore.loading"
                    │   └── <div>Loading dashboard…</div>   ← ADR-12
                    ├── v-else-if="dashboardStore.error"
                    │   └── error banner + Retry button
                    ├── v-else-if="dashboardStore.current"
                    │   ├── KPI row (3 cards)
                    │   │   ├── <KpiCard label="Total revenue" :value="current.total_revenue" format="currency" />
                    │   │   ├── <KpiCard label="Total sales"   :value="current.total_sales"   format="number" />
                    │   │   └── <KpiCard label="Avg ticket"    :value="current.avg_ticket"    format="currency" />
                    │   ├── v-if="current.total_sales === 0"
                    │   │   └── empty-state message "No sales in this period…"   ← ADR-9
                    │   └── Charts (3 inline <AgCharts>)
                    │       ├── <AgCharts :options="salesPerDayOptions" />  (vertical bar)
                    │       ├── <AgCharts :options="topProductsOptions" />  (horizontal bar)
                    │       └── <AgCharts :options="topClientsOptions" />   (horizontal bar)
                    │
                    └── (no Sheet, no Dialog — dashboard is read-only)
```

### Component responsibilities

- **`DashboardView.vue`** (REPLACED, ~150 lines): owns `period` ref, calls `dashboardStore.fetch(period)` on mount and on `setPeriod`, computes the three `AgChartOptions` refs reactively from `dashboardStore.current`, renders KPI cards + charts. Period selector inline (NO separate `PeriodSelector.vue` — ADR-8).
- **`components/dashboard/KpiCard.vue`** (CREATED, ~30 lines): receives `label: string`, `value: string | number`, `format: 'currency' | 'number'` props. Formats value via `Intl.NumberFormat` (ADR-11) and renders a card with label + formatted value. **Directory rationale**: `components/dashboard/` is a new directory (alongside `components/entities/` and `components/ui/`) because the KPI card is dashboard-specific — it doesn't belong with entity forms (Client/Product/Service/Sale) or with shadcn-vue primitives. If a `ui-polish` change later introduces other dashboard widgets (sparkline cards, comparison cards), they live here too.

### NO chart wrapper component

Each of the three `<AgCharts>` instances has a different `options` shape (data source, series type, axis types). Wrapping them in a `BarChart.vue` would either over-generalize (one component with N config props) or under-deliver (three thin wrappers each rendering one `<AgCharts>`). Direct inline use is the right granularity.

### Files

| File                                                | Action   | Notes |
|-----------------------------------------------------|----------|-------|
| `apps/api/routes/api.php`                           | Modify   | Add one line: `Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard.index');` inside the existing `auth:sanctum` group. |
| `apps/api/app/Http/Controllers/Api/DashboardController.php` | Create   | Thin controller, single `index()` method, 5 aggregate queries. ADR-2. |
| `apps/api/app/Http/Requests/DashboardIndexRequest.php`     | Create   | FormRequest with `period` validation (`Rule::in(['7d','30d','90d'])`). |
| `apps/api/tests/Feature/DashboardControllerTest.php`       | Create   | 6 tests minimum (auth, default period, KPI math, snapshot surfacing for top_products, withTrashed surfacing for top_clients, empty state). |
| `apps/web/src/views/DashboardView.vue`              | Replace  | 22-line placeholder → full implementation. |
| `apps/web/src/components/dashboard/KpiCard.vue`     | Create   | NEW directory `components/dashboard/`. |
| `apps/web/src/stores/dashboard.ts`                  | Create   | Pinia store mirroring `stores/sales.ts` shape. |
| `apps/web/src/types/dashboard.ts`                   | Create   | TS interfaces for the envelope. |
| `apps/web/src/views/DashboardView.spec.ts`          | Create   | Vitest component test mirroring `SalesView.spec.ts` (vi.mock + vi.hoisted + stub `@/components/ui/*` + stub `ag-charts-vue3`). |
| `README.md`                                         | Modify   | Add Dashboard section after the Sales section. |
| `apps/web/package.json`                             | Possibly modify | **VERIFY at apply**: `ag-charts-community@14.0.0` is currently installed transitively via `ag-charts-vue3`. If the apply phase needs explicit imports from `ag-charts-community` (e.g. `import type { AgChartOptions } from 'ag-charts-community'`), add it as a direct `dependencies` entry to make the import contract explicit. If only types are imported via `ag-charts-vue3` re-exports, no change needed. See Risks #1. |

**No router changes, no sidebar changes, no migrations, no new factories, no new seeders.**

---

## 7. AG Charts — Verified v14 Options Shape

The launch prompt flagged AG Charts v14 API as MEDIUM risk and mandated verification at design time. Verified against `node_modules/.pnpm/ag-charts-vue3@14.0.0/node_modules/ag-charts-vue3/dist/types/src/index.d.ts` and `node_modules/.pnpm/ag-charts-community@14.0.0/node_modules/ag-charts-community/dist/types/`:

### Imports (verified)

```ts
import { AgCharts } from 'ag-charts-vue3'
import type { AgChartOptions } from 'ag-charts-community'
```

**Notes**:
- `AgCharts` is the only chart component needed (`AgFinancialCharts` and `AgGauge` also exported but irrelevant here).
- `AgChartOptions` is re-exported by `ag-charts-vue3` indirectly but the type's canonical source is `ag-charts-community`. Apply phase: prefer importing the type directly from `ag-charts-community` for IDE clarity. If `ag-charts-community` is not listed in `dependencies`, add it (Risks #1) — pnpm hoists it today as a transitive of `ag-charts-vue3`, but the import contract should be explicit.
- **No CSS import required** (v14 Theming API is JS-driven). Do NOT add anything to `main.ts`.

### Bar series `direction` prop — verified

`ag-charts-types@14.0.0/dist/types/src/series/cartesian/barOptions.d.ts` confirms:

```ts
direction?: 'horizontal' | 'vertical';
```

(default is `'vertical'`). Horizontal bar charts use `direction: 'horizontal'` AND **swap `xKey` / `yKey` semantics** so that the category axis becomes the Y axis. Documented per-chart below.

### Chart 1 — `sales_per_day` (vertical bar)

```ts
const salesPerDayOptions = computed<AgChartOptions>(() => ({
  data: dashboardStore.current?.sales_per_day ?? [],
  title: { text: 'Revenue per day' },
  series: [
    { type: 'bar', xKey: 'date', yKey: 'revenue', yName: 'Revenue' },
  ],
  axes: [
    { type: 'category', position: 'bottom' },
    { type: 'number',   position: 'left' },
  ],
}))
```

### Chart 2 — `top_products` (horizontal bar)

```ts
const topProductsOptions = computed<AgChartOptions>(() => ({
  data: dashboardStore.current?.top_products ?? [],
  title: { text: 'Top products by revenue' },
  series: [
    { type: 'bar', direction: 'horizontal', xKey: 'name', yKey: 'revenue', yName: 'Revenue' },
  ],
  axes: [
    { type: 'number',   position: 'bottom' },
    { type: 'category', position: 'left' },
  ],
}))
```

### Chart 3 — `top_clients` (horizontal bar)

```ts
const topClientsOptions = computed<AgChartOptions>(() => ({
  data: dashboardStore.current?.top_clients ?? [],
  title: { text: 'Top clients by revenue' },
  series: [
    { type: 'bar', direction: 'horizontal', xKey: 'name', yKey: 'revenue', yName: 'Revenue' },
  ],
  axes: [
    { type: 'number',   position: 'bottom' },
    { type: 'category', position: 'left' },
  ],
}))
```

### `// VERIFY at apply` markers

- Series tooltip formatting: omitted from the verified options above. If the apply phase wants to format `revenue` as currency in tooltips, the v14 surface is `tooltip: { renderer: ({ datum, yKey }) => ({ title, content }) }` — confirm with the actual type before adding.
- `yName` is included as an unverified-but-likely field; if TypeScript complains, drop it (it only affects the legend label).
- No other unverified fields used.

---

## 8. Store Shape (Pinia)

```ts
// apps/web/src/stores/dashboard.ts
import { defineStore } from 'pinia'
import { ref } from 'vue'
import apiClient from '@/api/client'
import type { DashboardData, Period } from '@/types/dashboard'

/**
 * useDashboardStore — composition-style Pinia store for the Dashboard surface.
 *
 * ADR-1: single endpoint — fetch(period) is the only action.
 * ADR-7: backend returns a flat envelope; we store it as-is.
 *
 * NO list/create/update/remove — dashboard is read-only.
 */
export const useDashboardStore = defineStore('dashboard', () => {
  const current = ref<DashboardData | null>(null)
  const loading = ref(false)
  const error   = ref<string | null>(null)

  async function fetch(period: Period): Promise<void> {
    loading.value = true
    error.value = null
    try {
      const response = await apiClient.get<DashboardData>('/api/dashboard', {
        params: { period },
      })
      current.value = response.data
    } catch (e) {
      error.value = 'Failed to load dashboard'
      throw e
    } finally {
      loading.value = false
    }
  }

  return { current, loading, error, fetch }
})
```

### Types

```ts
// apps/web/src/types/dashboard.ts

export type Period = '7d' | '30d' | '90d'

export interface SalesPerDay {
  date: string         // YYYY-MM-DD
  revenue: string      // decimal as string
  sales: number
}

export interface TopProduct {
  product_id: number
  name: string         // snapshot from sale_items.item_name (ADR-5)
  revenue: string      // decimal as string
  units_sold: number
}

export interface TopClient {
  client_id: number
  name: string         // from Client::withTrashed (ADR-6) — may be a soft-deleted client
  revenue: string      // decimal as string
  sales: number
}

export interface DashboardData {
  period: Period
  starts_at: string    // YYYY-MM-DD (inclusive)
  ends_at: string      // YYYY-MM-DD (inclusive)
  total_revenue: string  // decimal as string
  total_sales: number
  avg_ticket: string     // decimal as string — "0.00" when total_sales === 0
  sales_per_day: SalesPerDay[]
  top_products: TopProduct[]
  top_clients: TopClient[]
}
```

### Getters — none

All derived values (formatted currency for KPI cards, chart options) are computed in the consuming component, not in the store. Pinia getters add no value at this scale.

---

## 9. Error Matrix

| Status | Origin                              | Response body                                                  | Frontend handling                                                                                          |
|--------|-------------------------------------|----------------------------------------------------------------|------------------------------------------------------------------------------------------------------------|
| 200    | GET `/api/dashboard`                | flat envelope (Section 4)                                      | `dashboardStore.current = response.data`; component renders KPI cards + charts.                            |
| 401    | GET `/api/dashboard`                | `{"message":"Unauthenticated."}`                               | axios interceptor (from `auth-sanctum`) clears `auth.user`, router guard redirects to `/login`. No toast.  |
| 422    | GET `/api/dashboard?period=invalid` | `{"message":"...","errors":{"period":["..."]}}`                | Impossible from UI (segmented buttons can only emit valid values). Direct API callers get the standard 422; frontend treats it as generic error (banner + Retry). |
| 500    | GET `/api/dashboard`                | `{"message":"Server Error"}`                                   | `dashboardStore.error = 'Failed to load dashboard'`. Component renders error banner above the (hidden) cards with a Retry button that calls `fetch(period)` again. |

---

## 10. Risks

| # | Risk                                                                                                | Severity | Mitigation                                                                                                                                                                       |
|---|-----------------------------------------------------------------------------------------------------|----------|----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| 1 | AG Charts v14 API surface differs from this design's verified shape under TypeScript strict         | MEDIUM   | Section 7 documents verified v14 imports + `direction` prop + bar series shape against installed types. `// VERIFY at apply` markers flag unverified fields (`yName`, tooltip renderer). Apply phase falls back to type-check errors as guidance; corrects against `node_modules/.pnpm/ag-charts-community@14.0.0/node_modules/ag-charts-community/dist/types/`. If `ag-charts-community` types aren't resolvable without a direct dependency entry, add it to `apps/web/package.json` `dependencies`. |
| 2 | Query performance ceiling assumed at <10k sales rows                                                | LOW      | Documented; `sales.sale_date` index already exists (sales-engine ADR-11). Defensible "at scale" answer: "materialized view refreshed by a queued job after every sale, tolerating seconds of staleness". Not built — explicitly out of scope (ADR-3). |
| 3 | Server timezone affects `sale_date` aggregation boundaries                                          | LOW      | `sale_date` is stored as `DATE` (no timezone). Aggregate uses server timezone (`now()->subDays(N)`). Documented and ACCEPTED — out of scope to fix for MVP. The defensible answer if asked: "production would use a stored `TIMESTAMPTZ` and force UTC aggregation; demo single-timezone is fine". |
| 4 | `SaleSeeder` generates sales in the past — period filter might miss them if outside the window      | LOW      | The seeder uses `sale_date` within the last few days (confirmed via `database/seeders/SaleSeeder.php` — sales-engine). `7d` period reliably surfaces seeded data. If a future seeder change moves dates further back, `90d` is the safe default for demo screenshots. Documented. |
| 5 | `MAX(item_name)` non-determinism if a product was sold under two snapshot names within the period   | LOW      | At MVP scale products do not get renamed mid-window. Documented inline in the controller and in ADR-5. If it ever happens, the displayed name is the lexicographically later one — not wrong, just not deterministic across both names. |
| 6 | Soft-deleted client in `top_clients` surprises code reviewers ("why are deleted clients here?")     | LOW      | Inline comment in the controller cites ADR-6 and the parallel with `SaleResource` (sales-engine ADR-8). The `(archived)` suffix in the frontend (when `deleted_at !== null`) makes the surfacing visible to the end user. Feature test scenario explicitly covers this case. |
| 7 | AG Charts dark mode / theming mismatch with M3 palette                                              | LOW      | Default theme. Deferred to `ui-polish` per ADR-10. The interview answer: "scope discipline — visual polish is its own change." |

---

## 11. Out of Scope

Explicit list of what `dashboard-kpis` does NOT cover. Each excluded item has a defensible WHY recorded in the proposal:

- **Real-time updates** (WebSocket / polling) — overkill for a demo dashboard; would force a broadcasting layer (Reverb / Pusher) unrelated to the four PDF business rules.
- **Drill-down** (click a bar → filter the sales grid) — interesting UX but introduces cross-view state coupling and a new query-param contract on `/sales`. Scope creep with no architectural payoff.
- **Comparison vs prior period** (delta % on KPI cards) — doubles the query workload; triggers the "which prior period?" UX debate. Easy follow-up; not in MVP.
- **Multi-currency / locale switching** — seeded data is USD-only; `sales.total` has no currency column. Hardcoded `en-US` + `USD` is honest (ADR-11).
- **Caching / precomputation** (Redis, materialized views, summary tables) — premature optimization at MVP scale (ADR-3). Defensible "at scale" answer documented.
- **Custom date range picker** — three preset windows (7d / 30d / 90d) cover the obvious cases. UX polish, not architecture.
- **Role-based authorisation beyond Sanctum** — `/api/*` is already auth'd via SPA cookie. No `users.role` column; no Spatie permissions. Out of scope for the entire project.
- **AG Charts custom M3 theming** — pure visual polish (ADR-10). Deferred to `ui-polish`.
- **Loading skeletons** — minimal text indicator suffices (ADR-12). Full skeleton-loading deferred to `ui-polish`.
- **Pagination on top-products / top-clients** — fixed top-5 per the brief; pagination adds complexity for no gain.
- **Export to CSV / PDF** — not in brief; adds a library dependency for cosmetic value.
- **Dashboard for non-admin roles / per-user filtering** — no role model exists; the demo dashboard is global.
- **`PeriodSelector.vue` extracted component** — inline buttons are sufficient (ADR-8).
- **`BarChart.vue` wrapper component** — direct inline `<AgCharts>` use is the right granularity for three single-purpose charts.
- **PHP integrity check** that `SUM(sale_items.subtotal) == SUM(sales.total)` — they're guaranteed consistent by `SaleService::create()` running in one transaction (ADR-4). The check would be theatre.
- **Pure-PHP `avg_ticket` precision via bcdiv** — `number_format` with 2 decimals is sufficient for display; sub-cent rounding is a UX non-issue at demo scale.
- **`DashboardResource` JSON Resource class** — one-shot envelope; the controller IS the shape (ADR-7).

---

## 12. Open Questions

- [ ] **None blocking.** All 12 ADRs from the proposal are expanded; all 5 aggregation queries are written end-to-end; the API surface is specified (request, response, status codes); the frontend component tree is laid out; the AG Charts v14 options shape is verified against installed types; the error matrix covers 200/401/422/500; risks have severity + mitigation. Specs and tasks phases can proceed.
