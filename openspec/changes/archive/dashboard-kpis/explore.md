# Explore: dashboard-kpis

**Change**: `dashboard-kpis`
**Date**: 2026-06-30
**Author**: sdd-explore sub-agent
**Status**: complete

---

## 1. Problem Statement

`DashboardView.vue` is a 22-line placeholder — a heading, a welcome message, and a hint toward the sidebar. It does nothing. More importantly, `ag-charts-vue3@^14.0.0` is listed in `apps/web/package.json` as a production dependency and has never been imported anywhere in the codebase (`rg -r "ag-charts"` returns zero results).

For a live interview this is a double liability:

1. **"What does the dashboard do?"** — nothing, which signals an incomplete deliverable.
2. **"Why is `ag-charts-vue3` in your dependencies if you never use it?"** — that's a red flag about dependency hygiene and architectural follow-through.

This change closes both gaps: it replaces the placeholder with a real, data-driven dashboard powered by AG Charts, and it delivers the one endpoint needed to feed it.

The dashboard is the natural home for aggregated KPIs. Sales data is now in the database (sales-engine is shipped). The charts are a consequence of having both the library and the data — they are the _obvious_ next step.

---

## 2. Current State

### What exists

| Layer | State |
|-------|-------|
| `DashboardView.vue` | 22-line placeholder — no data, no charts |
| `ag-charts-vue3` | `^14.0.0` in `dependencies`, zero imports in `src/` |
| `ag-charts-community` | Not in `package.json` (ag-charts-vue3 bundles it) |
| Sales data | Fully shipped: `sales` + `sale_items` tables, seeded with 8 sales across 3 dates |
| Clients/Products | Exist in `clients` / `products` tables with soft-delete |
| Auth | Sanctum SPA cookies — all `/api/*` routes behind `auth:sanctum` |
| AG Grid | `ag-grid-vue3@^36.0.0` — used in all entity views, themeQuartz, Theming API |

### AG Charts — no import / no CSS needed

`ag-charts-vue3@14` uses the same Theming API approach as AG Grid v36 — themes are JavaScript objects, not CSS files. `main.ts` already has a comment documenting this for AG Grid. AG Charts requires no global CSS import: the `<AgCharts>` component is self-contained.

### Data available for aggregation

The `sales` + `sale_items` schema (from ADR-1/ADR-5 in sales-engine design):

```
sales:       id, client_id, sale_date (date), daily_sequence, total (decimal 10,2), timestamps
sale_items:  id, sale_id, product_id (nullable FK), service_id (nullable FK),
             item_name (snapshot string), quantity, unit_price (decimal 10,2),
             subtotal (decimal 10,2), timestamps
clients:     id, name, deleted_at (SoftDeletes)
products:    id, name, deleted_at (SoftDeletes)
```

Key schema facts that inform aggregation queries:

- `sales.total` is the canonical per-sale total — computed and frozen at creation time by `SaleService` (ADR-5). This is the right column to aggregate for revenue.
- `sale_items.subtotal` is the canonical per-line total — quantity × unit_price frozen at sale time.
- `sale_items.item_name` is the snapshot name — always populated, survives soft-deletes and renames (ADR-5).
- `sale_items.product_id` may be `NULL` if the product was hard-deleted (FK is `ON DELETE SET NULL`). But for the dashboard's top-products chart, we group by `product_id` — NULLs represent deleted products that still contributed revenue. Decision: show them as "Deleted Product" or simply exclude rows where `product_id IS NULL`.
- `sale_items.service_id` — symmetric. Excluded from top-products chart by design (services are a separate category).
- `clients` has SoftDeletes. A sale's `client_id` FK is `ON DELETE RESTRICT` — a client with sales cannot be hard-deleted, only soft-deleted. So all `client_id` values in `sales` always point to a valid row (possibly trashed). The client name for top-clients requires `withTrashed()` or a join that ignores `deleted_at`.

---

## 3. Backend Endpoint Shape

### Decision: single endpoint, not N endpoints

`GET /api/dashboard?period=30d|7d|90d` returns one JSON envelope:

```json
{
  "period": "30d",
  "total_revenue": "12345.67",
  "total_sales": 42,
  "avg_ticket": "294.18",
  "sales_per_day": [
    { "date": "2026-06-01", "revenue": "500.00", "sales": 3 },
    ...
  ],
  "top_products": [
    { "id": 1, "name": "Widget A", "revenue": "1200.00", "units_sold": 8 },
    ...max 5
  ],
  "top_clients": [
    { "id": 2, "name": "Acme Corp", "revenue": "3400.00", "sales": 5 },
    ...max 5
  ]
}
```

**Why single endpoint**: one HTTP round-trip on mount, one loading state, one error state. The three chart series are always requested together — no independent refresh. The tradeoff (see §5) is marginal extra compute vs fewer requests; at MVP scale this is always the right call.

**Period calculation**: `period` maps to a lookback window ending today (inclusive):

| Value | Window |
|-------|--------|
| `7d` | Today minus 6 days (last 7 calendar days) |
| `30d` | Today minus 29 days (default) |
| `90d` | Today minus 89 days |

Filter applied as: `sales.sale_date >= (today - N days) AND sales.sale_date <= today`.

**Decimal precision**: all monetary fields are `decimal(10,2)` in Postgres. Laravel casts them to strings when the `decimal:2` cast is active on the model. The endpoint formats them as strings consistently (e.g., `"12345.67"`) — matches the existing pattern in `SaleResource`.

---

## 4. Aggregation Queries

All queries filter by the period window: `sale_date BETWEEN :from AND :to` where both dates are computed server-side from the `period` param (no client-supplied raw dates for security).

### 4.1 KPI — `total_revenue`

```php
Sale::whereBetween('sale_date', [$from, $to])
    ->sum('total');   // returns string '12345.67' (decimal cast)
```

Source: `sales.total` — the canonical per-sale figure (ADR-5). Do NOT sum `sale_items.subtotal` — that's the line-level figure and summing it gives the same result, but `sales.total` is simpler, uses one table, and leverages the existing index on `sale_date`.

### 4.2 KPI — `total_sales`

```php
Sale::whereBetween('sale_date', [$from, $to])
    ->count();
```

Simple count on `sales`. No join.

### 4.3 KPI — `avg_ticket`

```php
Sale::whereBetween('sale_date', [$from, $to])
    ->avg('total');   // returns float or null if 0 sales
```

Formatted to 2 decimal places. Guard against null when period has 0 sales → return `"0.00"`.

### 4.4 Chart — `sales_per_day`

Revenue and count per calendar day in the period.

```php
Sale::selectRaw('sale_date AS date, SUM(total) AS revenue, COUNT(*) AS sales')
    ->whereBetween('sale_date', [$from, $to])
    ->groupBy('sale_date')
    ->orderBy('sale_date')
    ->get();
```

Returns a collection of rows: `[{ date: '2026-06-01', revenue: '500.00', sales: 3 }, ...]`. Days with zero sales are simply absent (not padded) — the chart will have gaps, which is natural and honest. Padding would require generating a date series in PHP which adds code for no real interview value.

### 4.5 Chart — `top_products`

Top 5 products by revenue in the period, sourced from `sale_items` (product lines only).

```php
DB::table('sale_items')
    ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
    ->select([
        'sale_items.product_id AS id',
        DB::raw('MAX(sale_items.item_name) AS name'),   // snapshot — same for all rows of same product
        DB::raw('SUM(sale_items.subtotal) AS revenue'),
        DB::raw('SUM(sale_items.quantity) AS units_sold'),
    ])
    ->whereBetween('sales.sale_date', [$from, $to])
    ->whereNotNull('sale_items.product_id')              // exclude service lines
    ->groupBy('sale_items.product_id')
    ->orderByDesc('revenue')
    ->limit(5)
    ->get();
```

**Why `sale_items.item_name` (snapshot) for the name, not JOIN to `products.name`**: ADR-5 exists precisely for this — the snapshot is the authoritative name at the time of sale. If "Widget A" was renamed to "Widget B" after the sale, the dashboard should show what was sold as "Widget A" (the historical fact). This also cleanly handles soft-deleted products: `product_id` may be NULL if hard-deleted, but we `whereNotNull`, so those lines are excluded. The snapshot name via `MAX(item_name)` works because the snapshot for the same product_id is always the name as-of-that-sale — for a simple MVP where product names don't change between sales in the chart window, `MAX()` is a valid aggregate to satisfy the GROUP BY.

**Note on NULL product_id**: rows where `product_id IS NULL` are service lines. The `whereNotNull('sale_items.product_id')` filter excludes them. This means service revenue does NOT appear in top-products — correct, they are different entity types.

### 4.6 Chart — `top_clients`

Top 5 clients by revenue in the period.

```php
DB::table('sales')
    ->join('clients', 'clients.id', '=', 'sales.client_id')
    ->select([
        'sales.client_id AS id',
        'clients.name AS name',
        DB::raw('SUM(sales.total) AS revenue'),
        DB::raw('COUNT(sales.id) AS sales'),
    ])
    ->whereBetween('sales.sale_date', [$from, $to])
    ->groupBy('sales.client_id', 'clients.name')
    ->orderByDesc('revenue')
    ->limit(5)
    ->get();
```

**Why JOIN to `clients.name` (not a snapshot)**: unlike `sale_items`, `sales` does NOT snapshot the client name — it only stores `client_id`. There is no `client_name` column on `sales`. So we must JOIN. The FK is `ON DELETE RESTRICT` meaning a client with any sales can never be hard-deleted; only soft-deleted. The join `clients.id = sales.client_id` will always find a match (even if `deleted_at` is set, the row exists). We skip the `withTrashed()` equivalent here because we're on the query builder (not Eloquent) — but the raw join implicitly includes trashed clients because `clients` is not filtered by `deleted_at`. This is the correct behavior: a soft-deleted client's historical revenue still belongs on the chart.

**Revenue source**: `sales.total` (same canonical source as 4.1) — no need to join `sale_items`.

---

## 5. Tradeoffs Investigated

### T1 — Single `/api/dashboard?period=...` vs N endpoints (one per widget)

| | Single endpoint | N endpoints |
|---|---|---|
| Round-trips on mount | 1 | 3 (or more) |
| Loading state | 1 unified | N independent (more complex) |
| Period sync | Automatic (one param) | Must sync across N calls |
| Cache granularity | Coarse (all or nothing) | Fine (cache charts independently) |
| Endpoint count | 1 new route | 3+ new routes |

**Decision: single endpoint.** The three series are always requested together. Independent caching is irrelevant at MVP scale. One route, one handler, one test, one loading state. Obvious at this scale.

### T2 — Computed at request time vs cached / precomputed

| | Request-time | Cached (Redis / DB materialized view) |
|---|---|---|
| Latency | ~5–50ms at seed scale | Sub-ms |
| Stale risk | Never | On every sale write |
| Infrastructure | None | Redis service + cache invalidation |
| Correctness | Always current | Requires invalidation on every POST /api/sales |

**Decision: request-time Eloquent aggregates.** The seeded dataset has 8 sales; even at 10,000 rows, a `SUM + COUNT + GROUP BY` with an index on `sale_date` is sub-100ms. Caching is premature optimization. The cost of a Redis service, cache invalidation logic in `SaleService::create()`, and a stale-cache bug outweighs any benefit for a demo app. Document this explicitly: "if this were a production dashboard with millions of rows and a SLA, we'd discuss materialized views or a read replica — but that's architectural premature optimization for an MVP".

### T3 — Thin controller with Eloquent aggregates vs `DashboardService` class

| | Thin controller | DashboardService |
|---|---|---|
| Lines of code | ~60–80 in controller method | +40 for the Service class + injection |
| Testability | Feature test covers controller | Unit test of Service + Feature test of controller |
| Business rules? | NONE — this is pure READ | N/A |
| Transactional boundary? | NONE — SELECT only | N/A |

**Decision: thin controller.** The golden rule from entity-crud ADR-B1 (explicitly cross-referenced in sales-engine ADR-3): Services exist when there is a transactional boundary or multi-step business logic with rollback semantics. Dashboard aggregations are `SELECT` queries — there is nothing to coordinate, nothing to roll back. A `DashboardService` would be empty ceremony. The contrast with `SaleService` remains intact and is even more defensible with a concrete counterexample: "here is a controller that stays thin because it's read-only; there is `SaleService` for write-with-business-rules — that's the distinction".

### T4 — Aggregate revenue from `sales.total` vs `SUM(sale_items.subtotal)`

| | `sales.total` | `SUM(sale_items.subtotal)` |
|---|---|---|
| Tables touched | 1 (`sales`) | 2 (`sales` + `sale_items`) |
| Join required | No | Yes (for `sales_per_day` and `top_clients`) |
| Accuracy | Canonical (frozen by SaleService) | Equivalent but derived |

**Decision: `sales.total` for revenue KPIs and per-day chart.** It is the canonical figure. `sale_items.subtotal` is the per-line source of truth; `sales.total` is the per-sale roll-up. Using `sales.total` avoids an unnecessary join for KPIs and the daily chart. For `top_products`, we MUST use `sale_items.subtotal` (grouped by `product_id`) because `sales.total` does not discriminate per product.

### T5 — `top_products` source: `product_id` + `item_name` snapshot vs live JOIN to `products`

| | Snapshot `item_name` | JOIN to `products.name` |
|---|---|---|
| Handles soft-deleted products | Yes (snapshot always set) | Partial (FK is SET NULL on hard-delete) |
| Handles product renames | Yes (historical name) | No (shows new name for old sales) |
| SQL complexity | Simple MAX() aggregate | Extra LEFT JOIN |

**Decision: use `sale_items.item_name` (snapshot) for display.** This is exactly what ADR-5 was designed for. A product that was soft-deleted (or even hard-deleted with SET NULL) still appears in the chart with its historical name. Group by `product_id` for the ID (so the frontend could link to it), use `MAX(item_name)` for the display name. Note: `product_id` can be NULL if the product was hard-deleted — the `whereNotNull` filter excludes those rows.

### T6 — AG Charts theme: package default vs Alix M3 tokens

| | Package default (ag-default theme) | Custom M3 tokens |
|---|---|---|
| Effort | Zero — works out of the box | Non-trivial: must map AG Charts CSS variables to design tokens |
| Visual consistency | Looks "stock" | Perfectly on-brand |
| Interview value | Demonstrates using the library | Demonstrates theming depth |

**Decision: package default for MVP.** Theming AG Charts requires learning a separate theming API (`AgChartsEnterpriseTheme` / CSS custom properties), which is a tax that doesn't pay rent in a take-home challenge. The interviewer will see AG Charts rendering correctly; that closes the "unused dependency" gap. If asked, the correct answer is: "I chose the default theme to keep the scope focused on data and architecture; theming is a visual polish step that would come in a subsequent iteration".

---

## 6. Frontend Approach

### Component tree

```
DashboardView.vue  (page)
├── KpiCard.vue    (x3 — total_revenue, total_sales, avg_ticket)
│   └── props: label: string, value: string
├── Period selector (inline in DashboardView — just 3 buttons or a Select)
├── <AgCharts>     (bar vertical — sales_per_day)
├── <AgCharts>     (bar horizontal — top_products)
└── <AgCharts>     (bar horizontal — top_clients)
```

**Why no chart wrapper component**: the three charts have different data shapes, different axis configs, and different series. A generic wrapper would need complex props that are harder to read than three inline `<AgCharts :options="chartOptions">` calls. Three separate `computed` refs — `revenueChartOptions`, `topProductsChartOptions`, `topClientsChartOptions` — each typed with AG Charts option interfaces, are clear and self-documenting.

### Pinia store — `useDashboardStore`

```ts
interface DashboardData {
  period: '7d' | '30d' | '90d'
  total_revenue: string
  total_sales: number
  avg_ticket: string
  sales_per_day: Array<{ date: string; revenue: string; sales: number }>
  top_products: Array<{ id: number | null; name: string; revenue: string; units_sold: number }>
  top_clients: Array<{ id: number; name: string; revenue: string; sales: number }>
}

// Store shape
const current = ref<DashboardData | null>(null)
const loading = ref(false)
const error = ref<string | null>(null)
async function fetch(period: '7d' | '30d' | '90d' = '30d'): Promise<void>
```

Pattern identical to `useSalesStore.fetch(id)` — consistent with existing stores.

### Period selector

Three inline buttons (`7d / 30d / 90d`) using shadcn-vue `<Button variant="outline">` with an active variant when the period matches. This avoids importing a new UI component — `Button` is already used across every view. The `<Select>` is overkill for 3 options. (See §8 Open Question #1.)

### AG Charts import

```ts
import { AgCharts } from 'ag-charts-vue3'
```

No CSS import needed. No global registration — used directly in the SFC.

### AG Grid CSS note

`main.ts` already comments that AG Grid v33+ uses JS themes (no CSS files). The same applies to AG Charts. No changes to `main.ts` needed.

### Currency formatting

```ts
const fmt = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' })
fmt.format(parseFloat(total_revenue))  // → "$12,345.67"
```

Used on KPI cards. Chart axes can use a simpler `valueFormatter` (e.g., `$${Math.round(v/1000)}k` for large values, or just the raw `revenue` string formatted inline in the options).

---

## 7. Out of Scope (Deferred)

| Feature | Why deferred |
|---------|--------------|
| Real-time updates (WebSocket / polling) | Overkill for interview; adds infra complexity without demonstrated value |
| Custom date range (from/to date picker) | Period selector covers 80% of use cases; custom range is a UX nice-to-have |
| Drill-down (click chart bar → filter sales) | Scope creep; interesting but not in the original brief |
| Export to CSV/PDF | Not in requirements; adds a library dependency |
| Comparison vs prior period (delta % on KPI cards) | Nice UX touch but doubles query complexity; flag as "next iteration" if asked |
| Multi-currency / locale | Not in requirements; USD is the implicit currency of the seeded data |
| Caching layer (Redis / materialized views) | Premature optimization — see T2 |
| Role-based access control on dashboard | Sanctum already gates the endpoint; roles are out of scope for MVP |
| AG Charts theming with M3 tokens | Visual polish step; see T6 |
| Loading skeletons (KPI card placeholders) | Simple spinner/opacity on `loading` is sufficient for interview; skeletons are a UI polish change |
| Pagination on top-products/top-clients | Fixed top-5 is the spec; pagination adds complexity for marginal value |

---

## 8. Open Questions for Propose

### Q1 — Period selector: segmented buttons vs Select

**Recommendation**: segmented buttons (3 `<Button>` components inline, active styling via conditional `variant`). Rationale: only 3 options, always visible, faster tap target, no dropdown affordance needed. A `<Select>` would work but adds an extra click.

**Decision needed by propose**: confirm this is aligned with the visual design expected by the interviewer.

### Q2 — Currency formatting on KPI cards

**Recommendation**: `Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' })`. Rationale: proper locale-aware formatting ($12,345.67 vs 12345.67) — the kind of detail a senior dev would notice. Raw `.toFixed(2)` is a shortcut that doesn't respect locale separators.

**Decision needed by propose**: confirm `USD` is the right currency (seeded data implies USD; no currency column exists on `sales`).

### Q3 — Empty state when period has 0 sales

**Recommendation**: show a message "No sales in the selected period" below the KPI cards, hide the three charts entirely (no empty chart axes). A CTA to `/sales` ("Create your first sale") is a bonus.

**Decision needed by propose**: should the charts render with empty data (graceful empty state in AG Charts) or be hidden? Hiding is simpler to implement.

### Q4 — Loading state granularity

**Recommendation**: a single `v-if="!dashboardStore.loading"` wrapper on the content area, with a simple centered spinner (or opacity-50 + pointer-events-none) while data loads. No per-chart skeleton. Skeletons are a UI polish change, not a dashboard-kpis concern.

**Decision needed by propose**: confirm simple spinner is acceptable for MVP.

### Q5 — `top_products.id` may be null (hard-deleted product with SET NULL FK)

If `product_id` was SET NULL after a hard-delete, the `whereNotNull('sale_items.product_id')` in query 4.5 already excludes those rows. But if the interviewer digs: "what happens if a product is hard-deleted?" — the answer is "those line items are excluded from top-products because we group by `product_id`, and a NULL key can't identify a product uniquely; the snapshot `item_name` is preserved in `sale_items` but we choose not to group on a non-entity key". Confirm this is the right call vs showing a "Deleted Product" row.

---

## 9. Files That Will Change

| File | Action |
|------|--------|
| `apps/api/routes/api.php` | Add `GET /api/dashboard` route inside `auth:sanctum` group |
| `apps/api/app/Http/Controllers/Api/DashboardController.php` | CREATE — thin controller, one `index()` method |
| `apps/web/src/views/DashboardView.vue` | REPLACE — full implementation |
| `apps/web/src/components/entities/KpiCard.vue` | CREATE — reusable KPI card component |
| `apps/web/src/stores/dashboard.ts` | CREATE — `useDashboardStore` |
| `apps/web/src/types/dashboard.ts` | CREATE — `DashboardData` TS interface |
| `README.md` | UPDATE — add Dashboard section after Sales |
| `apps/api/tests/Feature/DashboardControllerTest.php` | CREATE — feature tests |
| `apps/web/src/views/DashboardView.spec.ts` | CREATE — component tests |

No migration needed — all aggregations run over existing tables.

---

## 10. Risks

| Risk | Severity | Mitigation |
|------|----------|------------|
| AG Charts API mismatch (v14 is newer than training data) | LOW | Use official docs or `node_modules/ag-charts-vue3` type defs directly |
| `MAX(item_name)` GROUP BY not deterministic if product had multiple names in window | LOW | At MVP scale products don't rename between sales; document the assumption |
| `clients` join returns soft-deleted rows (unexpected to a reviewer) | LOW | Comment explicitly in controller: "includes trashed clients by design — sale history must show who bought" |
| Period boundary off-by-one (inclusive/exclusive) | LOW | Use `whereBetween` which is inclusive on both ends; document in controller |
| `total_sales: 0` renders as empty dashboard without a guard | MEDIUM | Null-check `total_revenue` and show empty state component before rendering charts |
