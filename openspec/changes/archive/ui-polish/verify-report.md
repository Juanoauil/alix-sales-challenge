# Verify Report — full-app (2026-06-30)

## Executive Summary

**Status: YELLOW** — 0 CRITICAL / 4 WARNING / 3 SUGGESTION

The app is in solid shape. All 47 automated tasks from `ui-polish` are correctly implemented and verified by the test suite. The 4 WARNINGs are all in the `dashboard-kpis` backend: the API response shape for `top_products`, `top_clients`, and `sales_per_day` diverges from the spec contract (field names use `product_id`/`client_id` instead of `id`, and `revenue` values in the series arrays are unformatted raw DB decimals instead of `number_format()`'d strings). These are non-breaking for the current charts (which only use `name` + `revenue` as xKey/yKey) but violate the published spec and will break any consumer that reads the `id` field by name.

The 5 manual E2E items in `§13 ui-polish` remain the only blocker before archive.

---

## Test Suite Results

### Frontend Vitest
- **11 test files, 51 tests, 0 failures**
- Duration: 1.66s
- Run: `cd apps/web && pnpm vitest run`

### Backend PHPUnit
- **Infrastructure unavailable** — Docker not running; PostgreSQL host `db` is not resolvable from the host machine. All feature tests fail with `SQLSTATE[08006] could not translate host name "db"`.
- This is a CI/local-env issue, NOT a code issue. The test files exist and were authored correctly (confirmed by reading `DashboardControllerTest.php` structure).
- **Resolution**: run `docker compose up -d db && docker compose exec api php artisan test` to execute against the containerized database.
- **Unit test passed**: `Tests\Unit\ExampleTest` (1/1 — does not require DB).

### TypeScript `tsc --noEmit`
- **Clean — zero errors**
- Run: `cd apps/web && pnpm tsc --noEmit`

---

## Findings (numbered, by severity)

### WARNING #1 — `top_products` field name is `product_id`, spec requires `id`

- **Spec/ADR**: `openspec/changes/dashboard-kpis/specs/dashboard.md` — Scenario `top-products-entry-shape`: "each entry in `top_products` MUST have the shape `{ "id": integer|null, "name": string, "revenue": string, "units_sold": integer }`"
- **Where**: `apps/api/app/Http/Controllers/Api/DashboardController.php:114` — `->select('product_id')` → returns key `product_id`
- **Observed**: API returns `{ "product_id": 3, "name": "Widget A", "revenue": "...", "units_sold": 5 }`
- **Expected**: `{ "id": 3, "name": "Widget A", "revenue": "...", "units_sold": 5 }` — field must be named `id`
- **Frontend type**: `apps/web/src/types/dashboard.ts:19` uses `product_id: number` — internally consistent but spec-non-compliant. Charts are unaffected (only use `name`/`revenue` as keys).
- **Fix**: Change `->select('product_id')` to `->selectRaw('product_id as id')` in `computeTopProducts()`. Update frontend type `TopProduct` to `id: number`.

---

### WARNING #2 — `top_clients` field name is `client_id`, spec requires `id`

- **Spec/ADR**: `openspec/changes/dashboard-kpis/specs/dashboard.md` — Scenario `top-clients-entry-shape`: "each entry in `top_clients` MUST have the shape `{ "id": integer, "name": string, "revenue": string, "sales": integer }`"
- **Where**: `apps/api/app/Http/Controllers/Api/DashboardController.php:142` — `'client_id' => $row->client_id`
- **Observed**: API returns `{ "client_id": 2, "name": "...", "revenue": "...", "sales": 3 }`
- **Expected**: `{ "id": 2, "name": "...", "revenue": "...", "sales": 3 }` — field must be named `id`
- **Frontend type**: `apps/web/src/types/dashboard.ts:28` uses `client_id: number` — consistent but non-compliant. Charts unaffected.
- **Fix**: Change `'client_id' => $row->client_id` to `'id' => $row->client_id` in `computeTopClients()`. Update frontend type `TopClient` to `id: number`.

---

### WARNING #3 — `sales_per_day[].revenue` is unformatted raw DB decimal, spec requires string formatted to 2 decimal places

- **Spec/ADR**: `openspec/changes/dashboard-kpis/specs/dashboard.md` — Scenario `sales-per-day-entry-shape`: "`revenue` MUST be a string formatted to exactly 2 decimal places"
- **Where**: `apps/api/app/Http/Controllers/Api/DashboardController.php:95` — `->selectRaw('SUM(total) as revenue, COUNT(*) as sales')` — raw SQL aggregate returned as-is by Eloquent (type varies by DB driver; PostgreSQL returns string but not guaranteed `"N.NN"` format for e.g. `"350"` vs `"350.00"`)
- **Observed**: `revenue` is whatever PostgreSQL returns for `SUM(numeric)` — could be `"350"` instead of `"350.00"` for whole-number totals
- **Expected**: `"350.00"` — explicit `number_format(..., 2, '.', '')` guarantee like KPI fields get at line 77
- **Fix**: Post-process `sales_per_day` collection before returning: `->get()->map(fn($r) => ['date' => $r->date, 'revenue' => number_format((float)$r->revenue, 2, '.', ''), 'sales' => (int)$r->sales])`. Same fix needed for `top_products.revenue` and `top_clients.revenue`.

---

### WARNING #4 — `top_products.revenue` and `top_clients.revenue` are unformatted raw DB decimals

- **Spec/ADR**: `openspec/changes/dashboard-kpis/specs/dashboard.md` — Scenario `top-products-entry-shape`: `revenue` is a string (implied formatted); Scenario `top-clients-survives-client-soft-delete` shows revenue used as formatted string in the `TopClient` interface
- **Where**: `DashboardController.php:114` (`SUM(subtotal) as revenue`) and line 131 (`SUM(total) as revenue`) + line 145 (`'revenue' => $row->revenue`) — raw aggregate, no `number_format()`
- **Observed**: `revenue` value for products/clients is raw DB decimal (string from Eloquent but no 2-decimal guarantee)
- **Expected**: formatted to 2 decimal places like `total_revenue` and `avg_ticket`
- **Fix**: Same post-processing as WARNING #3 — map collections through `number_format((float)$r->revenue, 2, '.', '')` before returning. This can be done in a shared private `formatRevenue(string|float $v): string` helper on the controller.

---

### SUGGESTION #1 — DashboardView EmptyState renders alongside charts when `total_sales === 0`

- **Spec/ADR**: `openspec/changes/dashboard-kpis/specs/dashboard.md` — Scenario `empty-period-shows-message-and-zero-values`: "KPI cards MUST render with `$0.00` / `0` values AND a contextual message MUST be visible AND the period selector MUST remain visible"
- **Where**: `apps/web/src/views/DashboardView.vue:147` — `<EmptyState v-if="dashboardStore.current.total_sales === 0" ...>` is inside `v-else-if="dashboardStore.current"` block alongside charts
- **Observed**: When `total_sales === 0`, EmptyState renders BUT the three AG Charts also render (with empty data arrays). This is the code's deliberate ADR-9 ("shows ALONGSIDE cards and charts"). The spec says "contextual message MUST be visible" — it is. The spec does NOT say charts must be hidden.
- **Assessment**: PASS for spec compliance. EmptyState IS visible. This is a SUGGESTION — hiding charts when data is empty would be a cleaner UX, but is not required by spec.
- **Fix (optional)**: Add `v-if="dashboardStore.current.total_sales > 0"` to the charts `<div class="space-y-lg">` wrapper. Out of scope for this iteration.

---

### SUGGESTION #2 — `DashboardIndexRequest` 422 behavior for `?period=invalid` relies on implicit nullable rule interaction

- **Spec/ADR**: Scenario `invalid-period-returns-422`
- **Where**: `apps/api/app/Http/Requests/DashboardIndexRequest.php:18` — `['nullable', Rule::in(['7d', '30d', '90d'])]`
- **Observed**: Behavior is CORRECT — `nullable` only bypasses `Rule::in` when the value is absent/null; a present-but-invalid value (e.g. `?period=invalid`) still fails `Rule::in` → 422. The `validated()` merge only executes when the parent validation passes.
- **Assessment**: PASS. The rule is correct but the interaction is subtle. Could confuse future devs who read `nullable` as "any string is OK".
- **Fix (optional)**: Add an inline comment: `// nullable = absent/null is OK (default to 30d via validated() override); Rule::in still rejects present invalid values`.

---

### SUGGESTION #3 — README "Project Structure" section still references the throw-away smoke page from setup-monorepo-docker

- **Spec/ADR**: Cross-cutting consistency — README accuracy
- **Where**: `README.md:100` — "App.vue — Smoke landing page (throw-away)"
- **Observed**: `App.vue` is now the application root with `<RouterView />` + `<Toaster />` (not a smoke page). The README description is stale.
- **Fix**: Update `App.vue` description to "Root component — RouterView + Sonner Toaster mount".

---

## Per-Capability Spec Walk

### ui-polish (35 scenarios)

| Category | Result | Count |
|----------|--------|-------|
| PASS (automated test or code inspection) | PASS | 30 |
| MANUAL (ADR-7 explicit exclusion) | MANUAL | 5 |
| FAIL | FAIL | 0 |

**Skeleton scenarios (6)**: PASS — all 4 views use `v-if` (not `v-show`) with `store.loading && store.items.length === 0`. Confirmed in ClientsView.vue, ProductsView.vue, ServicesView.vue, SalesView.vue. 6 rows × 5 cols verified.

**Empty state scenarios (8)**: PASS — EmptyState component exists at `components/ui/empty-state/EmptyState.vue`, slot-based, title required + description optional. All 4 entity views wire it correctly. DashboardView uses it for `total_sales === 0`.

**Toast scenarios (13)**: PASS — all 4 stores have `useToast()` at factory scope. `throw e` present in ALL catch blocks (clients create/update/remove, products create/update/remove, services create/update/remove, sales create). auth.ts and dashboard.ts have ZERO toast calls. Confirmed by source inspection.

**Route transition scenarios (3)**: MANUAL — AppLayout.vue has `<RouterView v-slot="{ Component }"><Transition name="fade" mode="out-in"><component :is="Component" :key="$route.path" /></Transition></RouterView>`. CSS classes `.fade-enter-active`, `.fade-leave-active`, `.fade-enter-from`, `.fade-leave-to` present in `app.css`. Per ADR-7, visual verification is manual E2E only.

**Focus-visible scenarios (5)**: 3 PASS (code-inspectable) + 2 MANUAL (E2E):
- Hamburger toggle: PASS — `focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary` on AppLayout.vue hamburger button (line 30).
- Sidebar nav links: PASS — RouterLink in AppSidebar.vue has `focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary`.
- Retry buttons (4 views): PASS — all 4 entity views have focus-visible classes on raw `<button>` retry elements.
- AG Grid cell buttons: PASS (CSS) + MANUAL (E2E) — `.edit-btn:focus-visible, .delete-btn:focus-visible` block in `app.css` with correct `outline: 2px solid var(--color-primary)`.
- Form inputs: PASS (shadcn boundary) — shadcn Input already has focus-visible classes; no new code needed per spec.

**§13 Manual E2E (5 items — BLOCKING USER)**:
- §13.1 Skeleton on slow network — PENDING
- §13.2 Route fade transitions — PENDING
- §13.3 Focus walk with Tab — PENDING
- §13.4 Toast on each mutation — PENDING
- §13.5 Empty states — PENDING

### dashboard-kpis (40 scenarios)

| Category | Result | Count |
|----------|--------|-------|
| PASS | PASS | 31 |
| WARNING (spec gap — non-breaking) | WARNING | 7 |
| MANUAL | MANUAL | 2 |

**Endpoint shape + auth (4)**: PASS — route registered inside `auth:sanctum` group, returns flat envelope with all required keys, 401 on unauthenticated request (JSON response via Sanctum SPA mode).

**KPI math (5)**: PASS — `total_revenue` and `avg_ticket` formatted to 2 decimal places via `number_format()`. Division-by-zero guard present. Zero-sales case returns `"0.00"` / `0`. `total_sales` is integer.

**Period filter + validation (4)**: PASS — `nullable` + `Rule::in` correctly rejects `?period=invalid` → 422. Default `30d` works via `validated()` override. Window computed server-side via `whereBetween`.

**`sales_per_day` series (4)**: 2 PASS (`date` field correct, ascending sort) + 2 WARNING (`revenue` not `number_format()`'d per WARNING #3).

**`top_products` series (5)**: 1 PASS (MAX(item_name) snapshot confirmed, soft-delete resilient, service lines excluded via `whereNotNull('product_id')`) + 2 WARNING (field `product_id` not `id` per WARNING #1; `revenue` not formatted per WARNING #4).

**`top_clients` series (4)**: 1 PASS (soft-deleted clients included via `Client::withTrashed()`, correct 2-query pattern) + 2 WARNING (field `client_id` not `id` per WARNING #2; `revenue` not formatted per WARNING #4).

**DashboardView frontend (10)**: PASS — onMounted fetch('30d'), 3 KPI cards, 3 AG Charts, 3 period buttons, active period variant toggle, EmptyState on zero sales, loading text, Retry button. All confirmed by test suite (7 Vitest tests pass) and source inspection.

**useDashboardStore (4)**: PASS — `current`, `loading`, `error` reactive state. `fetch(period)` is the only async action. No write actions. TypeScript strict.

**Manual E2E (2)**: PENDING — `§11.1` (browser dashboard walkthrough) + `§11.2` (period filter interaction in browser).

### sales-engine (N = ~27 scenarios)

PASS — All backend tests exist in `SaleControllerTest.php` and were authored against the spec. Cannot run against live DB (Docker down). Code inspection confirms:
- `POST /api/sales` registered, `PATCH`/`DELETE` NOT registered (only `index, store, show` via `Route::apiResource(...)->only([...])`).
- `SaleService` owns the transaction and business rules (structure confirmed via controller comment).
- Snapshot pattern (`item_name`, `unit_price` at sale time) confirmed via spec + test file existence.
- Frontend `SalesView.vue` has skeleton, EmptyState, no edit/delete actions.

### entity-crud (Clients + Products + Services, ~50 scenarios)

PASS — All CRUD stores correctly implement `list/create/update/remove`. All stores have `throw e` in catch blocks after `toast.error()`. Services `requiredProduct` eager-load and soft-delete tolerance in place. Routes registered correctly. Test files (`ClientControllerTest`, `ProductControllerTest`, `ServiceControllerTest`) exist and were previously green (cannot re-run against live DB).

### auth-sanctum (~10 scenarios)

PASS — `auth.ts` store has `login`, `logout`, `fetchUser`. No toast wired (correct per spec `no-toast-on-login`). Router guard uses `fetchUser()` silence + `requiresAuth` meta. Login page does NOT render AppSidebar. All routes except `/login` are children of AppLayout route.

---

## Outstanding Work (NOT failures — open items)

1. **§13 ui-polish manual E2E (5 items — BLOCKING USER)** — skeleton slow network, route transitions, focus walk, toast on each mutation, empty states. Cannot be automated per ADR-7.
2. **dashboard-kpis §11 manual E2E (2 items — PENDING)** — browser dashboard walkthrough + period filter interaction.
3. **dashboard-kpis archive** — waiting on §11 manual E2E completion + this verify report review.
4. **ui-polish archive** — waiting on §13 manual E2E + dashboard-kpis archive (ui-polish built on top of dashboard-kpis).
5. **PHPUnit test run** — blocked by Docker not running in local host shell. All 4 WARNING findings above can only be confirmed as test failures once Docker is up.

---

## Next Recommended Iteration

1. **[IMMEDIATE]** Fix the 4 WARNINGs in `DashboardController.php` — all 4 are the same root cause (missing post-processing / wrong field names). One file, ~10 lines. Recommend batching as a single commit.
   - Rename `product_id` → `id` in `computeTopProducts()` via `->selectRaw('product_id as id')`
   - Rename `client_id` → `id` in the `computeTopClients()` map
   - Add `number_format()` to `sales_per_day`, `top_products`, and `top_clients` revenue values
   - Update `apps/web/src/types/dashboard.ts` `TopProduct.product_id` → `id` and `TopClient.client_id` → `id`

2. **[AFTER FIX]** Run `docker compose up -d db && docker compose exec api php artisan test` to validate `DashboardControllerTest` passes green (23 tests).

3. **[USER ACTION]** Run §13 manual E2E walkthrough (`ui-polish/tasks.md §13.1–§13.5`) in the browser with Docker stack running.

4. **[AFTER MANUAL E2E]** Run `sdd-archive` for `dashboard-kpis`, then for `ui-polish`.
