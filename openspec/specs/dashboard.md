# Dashboard Specification

## Purpose

Defines the observable HTTP and UI contract for the Dashboard capability.
Covers: `GET /api/dashboard` endpoint (auth, envelope shape, KPI math, period filtering), three aggregated series (`sales_per_day`, `top_products`, `top_clients`), period filter semantics, snapshot and soft-delete resilience, `useDashboardStore` Pinia interface, and `DashboardView` frontend behavior.
Does NOT prescribe `DashboardController` internals, query strategy, or AG Charts rendering implementation — only observable outcomes.

## ADDED Requirements

---

### Requirement: Dashboard Endpoint — Shape and Authorization

The API MUST expose `GET /api/dashboard` inside the existing `auth:sanctum` group and return a flat JSON envelope with KPI scalars and three chart series.

#### Scenario: returns-flat-envelope-200

- **GIVEN** an authenticated request with a valid Sanctum cookie
- **WHEN** the SPA sends `GET /api/dashboard`
- **THEN** the response status MUST be `200`
- **AND** the response body MUST be a flat JSON object containing: `period`, `total_revenue`, `total_sales`, `avg_ticket`, `sales_per_day`, `top_products`, `top_clients`
- **AND** there MUST be no top-level `data` wrapper (`JsonResource::withoutWrapping()` is already active)

#### Scenario: requires-authentication-401

- **GIVEN** the request carries no valid `laravel_session` cookie
- **WHEN** the client sends `GET /api/dashboard`
- **THEN** the response status MUST be `401`
- **AND** the response MUST be JSON, NOT an HTML redirect

#### Scenario: defaults-to-30d-when-no-period-param

- **GIVEN** an authenticated request with no `period` query parameter
- **WHEN** the SPA sends `GET /api/dashboard`
- **THEN** the response status MUST be `200`
- **AND** the response body MUST include `"period": "30d"`

#### Scenario: invalid-period-returns-422

- **GIVEN** an authenticated request
- **WHEN** the SPA sends `GET /api/dashboard?period=invalid`
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include `errors.period`

---

### Requirement: Dashboard — KPI Numbers

The envelope MUST include three KPI scalars: `total_revenue`, `total_sales`, and `avg_ticket`, computed over the requested period.

#### Scenario: total-revenue-sums-sales-total

- **GIVEN** 3 sales with `total = 100.00`, `200.00`, `300.00` exist within the period
- **WHEN** an authenticated request sends `GET /api/dashboard?period=30d`
- **THEN** `total_revenue` in the response MUST be `"600.00"`

#### Scenario: total-revenue-formatted-as-decimal-string

- **GIVEN** any authenticated request with sales in the period
- **WHEN** `GET /api/dashboard` is called
- **THEN** `total_revenue` MUST be a string formatted to exactly 2 decimal places (e.g. `"600.00"`, NOT `600` or `"600"`)

#### Scenario: total-sales-counts-rows-in-period

- **GIVEN** 3 sales exist with `sale_date` within the period
- **WHEN** an authenticated request sends `GET /api/dashboard?period=30d`
- **THEN** `total_sales` in the response MUST be the integer `3`

#### Scenario: avg-ticket-equals-revenue-divided-by-count

- **GIVEN** `total_revenue` would be `600.00` and `total_sales` would be `3`
- **WHEN** an authenticated request sends `GET /api/dashboard?period=30d`
- **THEN** `avg_ticket` in the response MUST be `"200.00"`

#### Scenario: kpis-are-zero-when-period-has-no-sales

- **GIVEN** no sales exist with `sale_date` within the requested period
- **WHEN** an authenticated request sends `GET /api/dashboard?period=7d`
- **THEN** the response status MUST be `200`
- **AND** `total_revenue` MUST be `"0.00"`
- **AND** `total_sales` MUST be `0`
- **AND** `avg_ticket` MUST be `"0.00"`

---

### Requirement: Dashboard — sales_per_day Series

The envelope MUST include a `sales_per_day` array for the vertical bar chart, containing one entry per date that has at least one sale in the period.

#### Scenario: sales-per-day-sorted-asc-by-date

- **GIVEN** sales exist on multiple distinct dates within the period
- **WHEN** an authenticated request sends `GET /api/dashboard`
- **THEN** `sales_per_day` MUST be an array sorted ascending by `date`

#### Scenario: sales-per-day-entry-shape

- **GIVEN** at least one sale exists within the period
- **WHEN** an authenticated request sends `GET /api/dashboard`
- **THEN** each entry in `sales_per_day` MUST have the shape `{ "date": "YYYY-MM-DD", "revenue": string, "sales": integer }`
- **AND** `revenue` MUST be a string formatted to exactly 2 decimal places

#### Scenario: sales-per-day-one-entry-per-date-with-sales

- **GIVEN** sales exist on 3 distinct dates, with some dates having 2+ sales
- **WHEN** an authenticated request sends `GET /api/dashboard`
- **THEN** `sales_per_day` MUST contain exactly 3 entries (one per date, no zero-fill for dates without sales)

#### Scenario: sales-per-day-aggregates-revenue-from-sales-total

- **GIVEN** 2 sales on `2026-06-20` with `total = 100.00` and `total = 250.00`
- **WHEN** an authenticated request sends `GET /api/dashboard`
- **THEN** the `2026-06-20` entry in `sales_per_day` MUST have `revenue = "350.00"` and `sales = 2`

---

### Requirement: Dashboard — top_products Series

The envelope MUST include a `top_products` array for the horizontal bar chart, containing at most 5 entries for product lines, ordered descending by revenue.

#### Scenario: top-products-at-most-5

- **GIVEN** sale items exist for 8 distinct products within the period
- **WHEN** an authenticated request sends `GET /api/dashboard`
- **THEN** `top_products` MUST contain at most `5` entries

#### Scenario: top-products-ordered-desc-by-revenue

- **GIVEN** multiple products with different total revenues within the period
- **WHEN** an authenticated request sends `GET /api/dashboard`
- **THEN** `top_products` MUST be ordered descending by `revenue` (highest revenue first)

#### Scenario: top-products-entry-shape

- **GIVEN** at least one product sale item exists within the period
- **WHEN** an authenticated request sends `GET /api/dashboard`
- **THEN** each entry in `top_products` MUST have the shape `{ "id": integer|null, "name": string, "revenue": string, "units_sold": integer }`

#### Scenario: top-products-uses-snapshot-item-name

- **GIVEN** a sale was created with product `id = 3` named `"Widget A"` and `item_name = "Widget A"` was snapshotted
- **WHEN** product 3 is later renamed to `"Widget B"` via `PATCH /api/products/3`
- **AND** an authenticated request sends `GET /api/dashboard`
- **THEN** the `top_products` entry for product 3 MUST show `"name": "Widget A"` (the snapshot name, not the current name)

#### Scenario: top-products-survives-product-soft-delete

- **GIVEN** product `id = 5` has sales within the period and `DELETE /api/products/5` has been called (soft-delete)
- **WHEN** an authenticated request sends `GET /api/dashboard`
- **THEN** product 5 MUST still appear in `top_products` with its snapshotted `name` and correct `revenue`
- **AND** the `id` field MUST equal `5` (the FK to the trashed product remains)

#### Scenario: top-products-excludes-service-line-items

- **GIVEN** the period has 3 product sale items and 2 service sale items (with `product_id IS NULL`)
- **WHEN** an authenticated request sends `GET /api/dashboard`
- **THEN** `top_products` MUST only aggregate rows where `sale_items.product_id IS NOT NULL`
- **AND** service line items MUST NOT appear in `top_products`

---

### Requirement: Dashboard — top_clients Series

The envelope MUST include a `top_clients` array for the horizontal bar chart, containing at most 5 entries for clients, ordered descending by revenue.

#### Scenario: top-clients-at-most-5

- **GIVEN** sales exist for 8 distinct clients within the period
- **WHEN** an authenticated request sends `GET /api/dashboard`
- **THEN** `top_clients` MUST contain at most `5` entries

#### Scenario: top-clients-ordered-desc-by-revenue

- **GIVEN** multiple clients with different total revenues within the period
- **WHEN** an authenticated request sends `GET /api/dashboard`
- **THEN** `top_clients` MUST be ordered descending by `revenue` (highest revenue first)

#### Scenario: top-clients-entry-shape

- **GIVEN** at least one sale exists within the period
- **WHEN** an authenticated request sends `GET /api/dashboard`
- **THEN** each entry in `top_clients` MUST have the shape `{ "id": integer, "name": string, "revenue": string, "sales": integer }`

#### Scenario: top-clients-survives-client-soft-delete

- **GIVEN** client `id = 2` has sales within the period and `DELETE /api/clients/2` has been called (soft-delete — sets `deleted_at`, row remains due to RESTRICT FK)
- **WHEN** an authenticated request sends `GET /api/dashboard`
- **THEN** client 2 MUST still appear in `top_clients` with their `name` and correct `revenue`
- **AND** the `id` MUST equal `2`

---

### Requirement: Dashboard — Period Filter Semantics

The `period` parameter MUST filter `sales.sale_date` to an inclusive date window computed server-side from today.

#### Scenario: period-7d-filters-window

- **GIVEN** sales exist both within [today−7d, today] and outside that window
- **WHEN** an authenticated request sends `GET /api/dashboard?period=7d`
- **THEN** `total_sales` MUST count only sales with `sale_date >= today−7d AND sale_date <= today`
- **AND** sales outside that window MUST NOT appear in any KPI or series

#### Scenario: period-30d-filters-window

- **GIVEN** sales exist at various dates spanning the last 90 days
- **WHEN** an authenticated request sends `GET /api/dashboard?period=30d`
- **THEN** only sales with `sale_date >= today−30d AND sale_date <= today` MUST be included

#### Scenario: period-90d-filters-window

- **GIVEN** sales exist at various dates spanning the last 120 days
- **WHEN** an authenticated request sends `GET /api/dashboard?period=90d`
- **THEN** only sales with `sale_date >= today−90d AND sale_date <= today` MUST be included

#### Scenario: period-values-validated-to-allowed-set

- **GIVEN** an authenticated request
- **WHEN** the SPA sends `GET /api/dashboard?period=365d`
- **THEN** the response status MUST be `422`
- **AND** only `7d`, `30d`, and `90d` MUST be accepted values for `period`

---

### Requirement: DashboardView — Frontend Behavior

The `/dashboard` route MUST render three KPI cards, three AG Charts instances, and a period selector, consuming data from `useDashboardStore`.

#### Scenario: mounts-and-fetches-30d-on-load

- **GIVEN** the user is authenticated and navigates to `/dashboard`
- **WHEN** the view mounts
- **THEN** `dashboardStore.fetch('30d')` MUST be called exactly once on mount
- **AND** the `30d` period button MUST be in the active state by default

#### Scenario: renders-three-kpi-cards

- **GIVEN** the store has returned data and `loading` is `false`
- **WHEN** the user views `/dashboard`
- **THEN** exactly 3 KPI cards MUST be visible: Total Revenue, Total Sales, Avg. Ticket

#### Scenario: renders-three-ag-chart-instances

- **GIVEN** the store has returned data and `loading` is `false`
- **WHEN** the user views `/dashboard`
- **THEN** exactly 3 AG Charts instances MUST be rendered: one vertical bar (Revenue per Day), one horizontal bar (Top Products), one horizontal bar (Top Clients)

#### Scenario: renders-period-selector-with-three-buttons

- **GIVEN** the user is on `/dashboard`
- **WHEN** the view renders
- **THEN** a period selector MUST be visible with exactly 3 buttons: `7d`, `30d`, `90d`

#### Scenario: clicking-period-button-triggers-fetch

- **GIVEN** the user is on `/dashboard` with `30d` active
- **WHEN** the user clicks the `7d` button
- **THEN** `dashboardStore.fetch('7d')` MUST be called
- **AND** the `7d` button MUST visually become the active period

#### Scenario: active-period-button-has-distinct-style

- **GIVEN** the user is on `/dashboard`
- **WHEN** a period button is active
- **THEN** it MUST have a visually distinct state compared to inactive buttons (e.g. filled background vs outline)

#### Scenario: empty-period-shows-message-and-zero-values

- **GIVEN** the store returns `total_sales: 0` and empty series arrays
- **WHEN** the user views `/dashboard`
- **THEN** the KPI cards MUST render with `$0.00` / `0` values
- **AND** a contextual message MUST be visible (e.g. "No sales in this period")
- **AND** the period selector MUST remain visible and functional

#### Scenario: kpi-cards-format-currency-with-intl

- **GIVEN** the store returns `total_revenue: "1234.50"` and `avg_ticket: "411.50"`
- **WHEN** the KPI cards render
- **THEN** `total_revenue` MUST display as `$1,234.50` (formatted via `Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' })`)
- **AND** `avg_ticket` MUST display as `$411.50`

#### Scenario: loading-state-shows-text

- **GIVEN** `dashboardStore.loading` is `true`
- **WHEN** the user views `/dashboard`
- **THEN** a `"Loading dashboard…"` text indicator MUST be visible
- **AND** the KPI cards and charts MUST NOT render while loading

#### Scenario: error-state-shows-banner-and-retry

- **GIVEN** `dashboardStore.error` is a non-null string and `loading` is `false`
- **WHEN** the user views `/dashboard`
- **THEN** an error banner MUST be visible displaying the error message
- **AND** a "Retry" button MUST be visible that calls `dashboardStore.fetch(currentPeriod)` when clicked

---

### Requirement: useDashboardStore — Pinia Store Contract

`useDashboardStore` MUST expose reactive state and a single async `fetch(period)` action.

#### Scenario: store-state-shape

- **GIVEN** any component imports `useDashboardStore`
- **THEN** the store MUST expose:
  - `current: DashboardData | null` — full envelope from the last successful fetch, or `null` before first successful fetch
  - `loading: boolean` — `true` while the request is in-flight
  - `error: string | null` — error message from the last failed fetch, or `null`

#### Scenario: fetch-sets-loading-and-updates-current

- **GIVEN** `useDashboardStore` is imported and `fetch('30d')` is called
- **WHEN** `GET /api/dashboard?period=30d` returns `200`
- **THEN** `loading` MUST be `true` while the request is in-flight
- **AND** `loading` MUST be `false` after the response is received
- **AND** `current` MUST be the parsed response body
- **AND** `error` MUST be `null`

#### Scenario: fetch-failure-sets-error

- **GIVEN** `GET /api/dashboard?period=30d` returns a network error or non-200 status
- **WHEN** `fetch('30d')` is called
- **THEN** `error` MUST be set to a non-null string
- **AND** `loading` MUST be `false`
- **AND** `current` MUST remain `null` (on first error) or the previously fetched value (on subsequent error)

---

## Constraints

- `GET /api/dashboard` MUST be registered inside the existing `auth:sanctum` middleware group in `routes/api.php`.
- `period` MUST be validated server-side; only `7d`, `30d`, `90d` are accepted values. All other values MUST return `422`.
- The endpoint MUST NOT expose a `JsonResource` wrapper — the response is a flat ad-hoc envelope.
- `top_products` MUST aggregate only `sale_items` rows where `product_id IS NOT NULL` (excludes service lines and hard-deleted product rows).
- `top_products` name MUST use `MAX(sale_items.item_name)` (snapshot) — NOT a live JOIN to `products.name`.
- `top_clients` JOIN MUST include soft-deleted clients (raw JOIN does not filter by `clients.deleted_at`).
- `avg_ticket` MUST be computed server-side; when `total_sales = 0` the server MUST return `"0.00"` (no division by zero on the frontend).
- Period boundary dates MUST be computed server-side from today (inclusive on both ends via `whereBetween`).
- The store MUST expose `current`, `loading`, `error` as reactive state and `fetch(period)` as the only async action.
- No write actions MUST exist on the dashboard — the endpoint and the view are read-only by construction.
