# Tasks — dashboard-kpis

> Source artifacts: `proposal.md`, `specs/dashboard.md` (42 scenarios across 8 requirements), `design.md` (12 ADRs, 5-query catalog, AG Charts v14 verified options, component tree).
> Order is dependency-respecting: execute top-to-bottom. Each task has a verification step tied to the spec scenario it satisfies.

**Execution context**: Docker stack from `setup-monorepo-docker` is RUNNING (api:8000, web:5173, db:5432). All backend commands run inside the `api` container; all frontend commands run inside the `web` container.

**Docker cheat sheet**:
- `docker compose exec api <cmd>` — run inside api container (php artisan, composer)
- `docker compose exec web <cmd>` — run inside web container (pnpm, node)

**Key sequencing rules**:
- No migrations, no models, no factories, no seeders — all schema work was completed by `sales-engine` and `entity-crud`. Skip straight to controller.
- Backend (§1–§4) BEFORE frontend (§5–§11).
- Types (§5) BEFORE Store (§6). Store (§6) BEFORE KpiCard (§7) BEFORE DashboardView (§9).
- §7 (KpiCard) and §8 (AG Charts verification) can run in parallel — no mutual dependency.
- AG Charts verification (§8) MUST complete before chart options code is written in §9.
- DashboardView (§9) BEFORE component tests (§10).
- Backend tests (§4) need the route and controller to exist; run after §1–§3.

---

## §1 — Backend: DashboardIndexRequest [PENDING]

> ADR-1 (single endpoint), design.md §4 Request validation. `period` is nullable with `Rule::in` — default applied in controller, not validator.

- [ ] **§1.1** Create `apps/api/app/Http/Requests/DashboardIndexRequest.php` — `authorize(): bool { return true; }`. Use `Illuminate\Validation\Rule`. Single rule: `'period' => ['nullable', Rule::in(['7d', '30d', '90d'])]`. Override `validated()` to merge the default: `return array_merge(['period' => '30d'], parent::validated($key, $default));`. This ensures `$request->validated()['period']` is always one of the three values even when the param is absent.
  - Verify: `rg -n "Rule::in\|nullable\|30d" apps/api/app/Http/Requests/DashboardIndexRequest.php | wc -l` returns >= 3. `docker compose exec api php artisan tinker --execute="echo class_exists(\App\Http\Requests\DashboardIndexRequest::class) ? 'ok' : 'fail';"` outputs `ok`.
  - Satisfies: spec scenario `defaults-to-30d-when-no-period-param`, spec scenario `invalid-period-returns-422`.

---

## §2 — Backend: DashboardController [PENDING]

> ADR-2 (thin controller — NO DashboardService), ADR-4 (`sales.total` for KPIs), ADR-5 (`MAX(item_name)` snapshot for top_products), ADR-6 (TWO queries for top_clients), ADR-7 (flat array return). Design.md §5 query catalog is the exact implementation reference.

- [ ] **§2.1** Create `apps/api/app/Http/Controllers/Api/DashboardController.php` — skeleton: `use App\Http\Requests\DashboardIndexRequest`, `use App\Models\{Sale, SaleItem, Client}`. Class `DashboardController extends Controller`. Single public method `index(DashboardIndexRequest $request): array`. In `index()`: read `$period = $request->validated()['period']`, compute `$endsAt = now()->toDateString()`, compute `$startsAt = now()->subDays(match ($period) { '7d' => 7, '30d' => 30, '90d' => 90 })->toDateString()`. Call four private helper methods (stubs at this step — each returns `[]` or `0`). Return the assembled flat array with keys: `period`, `starts_at`, `ends_at`, `total_revenue`, `total_sales`, `avg_ticket`, `sales_per_day`, `top_products`, `top_clients`.
  - Verify: `docker compose exec api php artisan tinker --execute="echo class_exists(\App\Http\Controllers\Api\DashboardController::class) ? 'ok' : 'fail';"` outputs `ok`.
  - Satisfies: ADR-1 (single flat envelope), ADR-2 (controller-level, no Service), ADR-7 (plain array return).

- [ ] **§2.2** Implement `computeKpis(string $startsAt, string $endsAt): array` private method — query: `Sale::whereBetween('sale_date', [$startsAt, $endsAt])->selectRaw('COALESCE(SUM(total), 0) as total_revenue, COUNT(*) as total_sales')->first()`. Compute `$totalRevenue = (string) number_format((float) $kpi->total_revenue, 2, '.', '')`. Compute `$totalSales = (int) $kpi->total_sales`. Compute `$avgTicket = $totalSales > 0 ? (string) number_format($kpi->total_revenue / $totalSales, 2, '.', '') : '0.00'`. Return array with `total_revenue`, `total_sales`, `avg_ticket`. Call `computeKpis()` from `index()` and unpack into the flat envelope.
  - Verify: `rg -n "COALESCE\|number_format\|avgTicket" apps/api/app/Http/Controllers/Api/DashboardController.php | wc -l` returns >= 3.
  - Satisfies: spec `total-revenue-sums-sales-total`, spec `total-revenue-formatted-as-decimal-string`, spec `total-sales-counts-rows-in-period`, spec `avg-ticket-equals-revenue-divided-by-count`, spec `kpis-are-zero-when-period-has-no-sales`, ADR-4.

- [ ] **§2.3** Implement `computeSalesPerDay(string $startsAt, string $endsAt): \Illuminate\Support\Collection` private method — query: `Sale::whereBetween('sale_date', [$startsAt, $endsAt])->select('sale_date as date')->selectRaw('SUM(total) as revenue, COUNT(*) as sales')->groupBy('sale_date')->orderBy('sale_date')->get()`. Call `computeSalesPerDay()` from `index()` and assign to `sales_per_day` in the envelope.
  - Verify: `rg -n "computeSalesPerDay\|groupBy.*sale_date\|orderBy.*sale_date" apps/api/app/Http/Controllers/Api/DashboardController.php | wc -l` returns >= 2.
  - Satisfies: spec `sales-per-day-sorted-asc-by-date`, spec `sales-per-day-entry-shape`, spec `sales-per-day-one-entry-per-date-with-sales`, spec `sales-per-day-aggregates-revenue-from-sales-total`, ADR-4.

- [ ] **§2.4** Implement `computeTopProducts(string $startsAt, string $endsAt): \Illuminate\Support\Collection` private method — query: `SaleItem::query()->whereHas('sale', fn ($q) => $q->whereBetween('sale_date', [$startsAt, $endsAt]))->whereNotNull('product_id')->select('product_id')->selectRaw('MAX(item_name) as name, SUM(subtotal) as revenue, SUM(quantity) as units_sold')->groupBy('product_id')->orderByDesc('revenue')->limit(5)->get()`. Call `computeTopProducts()` from `index()` and assign to `top_products` in the envelope. Add inline doc-block comment: "Groups by product_id (not item_name) to handle renames; MAX(item_name) is the snapshot — historical truth per ADR-5. whereNotNull excludes service lines and hard-deleted product FKs (SET NULL)."
  - Verify: `rg -n "MAX\(item_name\)\|whereNotNull.*product_id\|whereHas.*sale" apps/api/app/Http/Controllers/Api/DashboardController.php | wc -l` returns >= 3.
  - Satisfies: spec `top-products-at-most-5`, spec `top-products-ordered-desc-by-revenue`, spec `top-products-entry-shape`, spec `top-products-uses-snapshot-item-name`, spec `top-products-survives-product-soft-delete`, spec `top-products-excludes-service-line-items`, ADR-5.

- [ ] **§2.5** Implement `computeTopClients(string $startsAt, string $endsAt): \Illuminate\Support\Collection` private method — TWO queries per ADR-6: (1) `$clientAgg = Sale::whereBetween('sale_date', [$startsAt, $endsAt])->select('client_id')->selectRaw('SUM(total) as revenue, COUNT(*) as sales')->groupBy('client_id')->orderByDesc('revenue')->limit(5)->get()`. (2) `$clients = Client::withTrashed()->whereIn('id', $clientAgg->pluck('client_id'))->get()->keyBy('id')`. PHP merge: `return $clientAgg->map(fn ($row) => ['client_id' => $row->client_id, 'name' => $clients[$row->client_id]->name ?? '(unknown)', 'revenue' => $row->revenue, 'sales' => $row->sales])`. Add inline doc-block comment: "TWO queries — aggregate + Client::withTrashed() lookup. Soft-deleted clients are included by design: historical revenue must show who bought (ADR-6, mirrors SaleResource withTrashed pattern from sales-engine ADR-8)."
  - Verify: `rg -n "withTrashed\|computeTopClients\|client_id.*pluck" apps/api/app/Http/Controllers/Api/DashboardController.php | wc -l` returns >= 3.
  - Satisfies: spec `top-clients-at-most-5`, spec `top-clients-ordered-desc-by-revenue`, spec `top-clients-entry-shape`, spec `top-clients-survives-client-soft-delete`, ADR-6.

- [ ] **§2.6** Finalize `index()` — assemble full flat envelope by calling all four private methods and returning: `['period' => $period, 'starts_at' => $startsAt, 'ends_at' => $endsAt, ...computeKpis(), 'sales_per_day' => computeSalesPerDay(), 'top_products' => computeTopProducts(), 'top_clients' => computeTopClients()]`. Confirm the method signature is `public function index(DashboardIndexRequest $request): array` (type-hinted return). Add class-level doc-block explaining ADR-2 ("thin controller — reads → controller; writes-with-rules → Service; see SaleService as existence-proof") and ADR-7 ("flat array, no JsonResource — one-shot envelope, no second consumer").
  - Verify: `rg -n "return \[" apps/api/app/Http/Controllers/Api/DashboardController.php` returns the envelope return statement. `docker compose exec api php artisan route:list --path=api/dashboard` returns the route (after §3 is done).
  - Satisfies: spec `returns-flat-envelope-200` (envelope shape), ADR-2, ADR-7.

---

## §3 — Backend: Route [PENDING]

> ADR-1 (single GET endpoint inside existing auth:sanctum group). Design.md §4 API Surface.

- [ ] **§3.1** Modify `apps/api/routes/api.php` — inside the existing `auth:sanctum` middleware group, add: `Route::get('dashboard', [\App\Http\Controllers\Api\DashboardController::class, 'index'])->name('dashboard.index');`. Add `use App\Http\Controllers\Api\DashboardController;` import at the top of the file if not already present (check existing imports first). Preserve the existing route order.
  - Verify: `docker compose exec api php artisan route:list --path=api/dashboard` shows exactly one row: `GET api/dashboard` with middleware `api, auth:sanctum`. `rg -n "DashboardController" apps/api/routes/api.php` returns the line.
  - Satisfies: spec `returns-flat-envelope-200` (route exists and is auth-guarded), spec `requires-authentication-401` (auth:sanctum middleware applied).

---

## §4 — Backend: Feature Tests [PENDING]

> Covers all spec scenarios from `specs/dashboard.md`. Uses `RefreshDatabase`. Pattern mirrors `SaleControllerTest` (actingAs in setUp, RefreshDatabase trait, explicit factory setup per test). No strict TDD — controller exists before tests run.

- [ ] **§4.1** Create `apps/api/tests/Feature/DashboardControllerTest.php` — `use RefreshDatabase`. `setUp()`: create user + `actingAs($this->user)`. Helper method `makeSale(array $overrides = []): \App\Models\Sale` that creates a Sale (with at least one SaleItem) using factories, accepting overrides for `client_id`, `sale_date`, `total`. This helper is reused across tests. Verify the file is parseable: `docker compose exec api php artisan test --filter=DashboardControllerTest` (may show "no tests found" at this step — that is fine; 0 failures = pass).
  - Verify: `rg -n "RefreshDatabase\|actingAs\|makeSale" apps/api/tests/Feature/DashboardControllerTest.php | wc -l` returns >= 3.
  - Satisfies: prerequisite for all DashboardControllerTest scenarios.

- [ ] **§4.2** Test: `returns_flat_envelope_200` — GET /api/dashboard → 200; assert JSON has keys `period`, `total_revenue`, `total_sales`, `avg_ticket`, `sales_per_day`, `top_products`, `top_clients`; assert no top-level `data` wrapper.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_returns_flat_envelope_200` passes.
  - Satisfies: spec `returns-flat-envelope-200`.

- [ ] **§4.3** Test: `unauthenticated_returns_401` — without actingAs, GET /api/dashboard → 401 JSON (not HTML redirect).
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_unauthenticated_returns_401` passes.
  - Satisfies: spec `requires-authentication-401`.

- [ ] **§4.4** Test: `defaults_to_30d_when_no_period_param` — GET /api/dashboard (no `period` query param) → 200; assert `response['period'] === '30d'`.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_defaults_to_30d_when_no_period_param` passes.
  - Satisfies: spec `defaults-to-30d-when-no-period-param`.

- [ ] **§4.5** Test: `invalid_period_returns_422` — GET /api/dashboard?period=invalid → 422; assert `errors.period` present.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_invalid_period_returns_422` passes.
  - Satisfies: spec `invalid-period-returns-422`, spec `period-values-validated-to-allowed-set`.

- [ ] **§4.6** Test: `total_revenue_sums_sales_total` — create 3 sales with `total=100.00`, `200.00`, `300.00` in the 30d window; GET /api/dashboard?period=30d; assert `total_revenue === "600.00"`.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_total_revenue_sums_sales_total` passes.
  - Satisfies: spec `total-revenue-sums-sales-total`.

- [ ] **§4.7** Test: `total_revenue_is_decimal_string` — any sales in period; GET /api/dashboard; assert `total_revenue` is a string matching `/^\d+\.\d{2}$/`.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_total_revenue_is_decimal_string` passes.
  - Satisfies: spec `total-revenue-formatted-as-decimal-string`.

- [ ] **§4.8** Test: `total_sales_counts_rows` — create 3 sales in window; GET /api/dashboard; assert `total_sales === 3` (integer).
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_total_sales_counts_rows` passes.
  - Satisfies: spec `total-sales-counts-rows-in-period`.

- [ ] **§4.9** Test: `avg_ticket_correct` — total_revenue=600.00, total_sales=3; assert `avg_ticket === "200.00"`.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_avg_ticket_correct` passes.
  - Satisfies: spec `avg-ticket-equals-revenue-divided-by-count`.

- [ ] **§4.10** Test: `kpis_zero_when_no_sales_in_period` — seed NO sales within the 7d window; GET /api/dashboard?period=7d; assert `total_revenue === "0.00"`, `total_sales === 0`, `avg_ticket === "0.00"`, `sales_per_day === []`, `top_products === []`, `top_clients === []`.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_kpis_zero_when_no_sales_in_period` passes.
  - Satisfies: spec `kpis-are-zero-when-period-has-no-sales`.

- [ ] **§4.11** Test: `sales_per_day_sorted_asc` — create sales on 3 distinct dates; GET /api/dashboard; assert `sales_per_day` is sorted ascending by `date`.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_sales_per_day_sorted_asc` passes.
  - Satisfies: spec `sales-per-day-sorted-asc-by-date`.

- [ ] **§4.12** Test: `sales_per_day_entry_shape` — at least one sale in window; GET /api/dashboard; assert each `sales_per_day` entry has keys `date` (YYYY-MM-DD string), `revenue` (decimal string), `sales` (integer).
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_sales_per_day_entry_shape` passes.
  - Satisfies: spec `sales-per-day-entry-shape`.

- [ ] **§4.13** Test: `sales_per_day_one_entry_per_date` — create 2 sales on 2026-06-20 (100.00 + 250.00) and 1 on 2026-06-21; GET /api/dashboard; assert `sales_per_day` has 2 entries; assert the 2026-06-20 entry has `revenue="350.00"` and `sales=2`.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_sales_per_day_one_entry_per_date` passes.
  - Satisfies: spec `sales-per-day-one-entry-per-date-with-sales`, spec `sales-per-day-aggregates-revenue-from-sales-total`.

- [ ] **§4.14** Test: `top_products_at_most_5` — create sale items for 8 distinct products; GET /api/dashboard; assert `count(top_products) <= 5`.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_top_products_at_most_5` passes.
  - Satisfies: spec `top-products-at-most-5`.

- [ ] **§4.15** Test: `top_products_ordered_desc_by_revenue` — create 3 products with revenues 300, 100, 200; GET /api/dashboard; assert `top_products[0].revenue` >= `top_products[1].revenue` >= `top_products[2].revenue`.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_top_products_ordered_desc_by_revenue` passes.
  - Satisfies: spec `top-products-ordered-desc-by-revenue`.

- [ ] **§4.16** Test: `top_products_uses_snapshot_item_name` — create a sale with `item_name="Widget A"` for product 3; PATCH product 3 to rename to "Widget B" (use `Product::find(3)->update(['name' => 'Widget B'])`); GET /api/dashboard; assert the entry for product 3 shows `name="Widget A"` (snapshot, not live name).
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_top_products_uses_snapshot_item_name` passes.
  - Satisfies: spec `top-products-uses-snapshot-item-name`, ADR-5.

- [ ] **§4.17** Test: `top_products_survives_product_soft_delete` — create sale with product_id=X; call `Product::find($X)->delete()` (soft-delete); GET /api/dashboard; assert product X still appears in `top_products` with correct `name` and `revenue`.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_top_products_survives_product_soft_delete` passes.
  - Satisfies: spec `top-products-survives-product-soft-delete`, ADR-5.

- [ ] **§4.18** Test: `top_products_excludes_service_line_items` — create 3 product sale items (product_id NOT NULL) and 2 service sale items (product_id IS NULL, service_id NOT NULL); GET /api/dashboard; assert `top_products` has 3 entries (only products), NOT 5.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_top_products_excludes_service_line_items` passes.
  - Satisfies: spec `top-products-excludes-service-line-items`, ADR-5.

- [ ] **§4.19** Test: `top_clients_at_most_5` — create sales for 8 distinct clients; GET /api/dashboard; assert `count(top_clients) <= 5`.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_top_clients_at_most_5` passes.
  - Satisfies: spec `top-clients-at-most-5`.

- [ ] **§4.20** Test: `top_clients_ordered_desc_by_revenue` — create 3 clients with revenues 500, 200, 350; GET /api/dashboard; assert top_clients order is [500, 350, 200].
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_top_clients_ordered_desc_by_revenue` passes.
  - Satisfies: spec `top-clients-ordered-desc-by-revenue`.

- [ ] **§4.21** Test: `top_clients_survives_client_soft_delete` — create sale for client_id=2; call `Client::find(2)->delete()` (soft-delete — sets deleted_at, row remains due to RESTRICT FK); GET /api/dashboard; assert client 2 still appears in `top_clients` with their `name` and correct `revenue`.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_top_clients_survives_client_soft_delete` passes.
  - Satisfies: spec `top-clients-survives-client-soft-delete`, ADR-6.

- [ ] **§4.22** Test: `period_7d_filters_window` — create a sale with `sale_date = today - 3d` and another with `sale_date = today - 60d`; GET /api/dashboard?period=7d; assert `total_sales === 1` (only the recent one).
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_period_7d_filters_window` passes.
  - Satisfies: spec `period-7d-filters-window`.

- [ ] **§4.23** Test: `period_30d_filters_window` — sales at today-5d, today-25d, today-60d; GET /api/dashboard?period=30d; assert `total_sales === 2`.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_period_30d_filters_window` passes.
  - Satisfies: spec `period-30d-filters-window`.

- [ ] **§4.24** Test: `period_90d_filters_window` — sales at today-5d, today-60d, today-100d; GET /api/dashboard?period=90d; assert `total_sales === 2`.
  - Verify: `docker compose exec api php artisan test --filter=DashboardControllerTest::test_period_90d_filters_window` passes.
  - Satisfies: spec `period-90d-filters-window`.

- [ ] **§4.25** Run full suite: `docker compose exec api php artisan test --filter=DashboardControllerTest` — all 24 tests green, 0 failures, 0 errors.
  - Verify: output line "Tests: 24 passed" (or higher).
  - Satisfies: all 42 spec scenarios covered.

---

## §5 — Frontend: Types [PENDING]

> Design.md §8 Types. Exact interface definitions already authored and verified in the design.

- [ ] **§5.1** Create `apps/web/src/types/dashboard.ts` — define and export exactly: `type Period = '7d' | '30d' | '90d'`, `interface SalesPerDay { date: string; revenue: string; sales: number; }`, `interface TopProduct { product_id: number; name: string; revenue: string; units_sold: number; }`, `interface TopClient { client_id: number; name: string; revenue: string; sales: number; }`, `interface DashboardData { period: Period; starts_at: string; ends_at: string; total_revenue: string; total_sales: number; avg_ticket: string; sales_per_day: SalesPerDay[]; top_products: TopProduct[]; top_clients: TopClient[]; }`. Add JSDoc comments on `TopProduct.name` ("snapshot from sale_items.item_name — ADR-5") and `TopClient.name` ("from Client::withTrashed — may be soft-deleted — ADR-6").
  - Verify: `fd dashboard.ts apps/web/src/types/` returns the file. `docker compose exec web pnpm tsc --noEmit` exits 0.
  - Satisfies: spec `store-state-shape` (types underpin the store contract), design.md §8 Types.

---

## §6 — Frontend: Pinia Store [PENDING]

> ADR-1 (single `fetch(period)` action), ADR-7 (flat envelope stored as-is). Design.md §8 Store Shape. Mirror `stores/sales.ts` composition-style pattern.

- [ ] **§6.1** Create `apps/web/src/stores/dashboard.ts` — composition-style `defineStore('dashboard', () => { ... })`. State: `const current = ref<DashboardData | null>(null)`, `const loading = ref(false)`, `const error = ref<string | null>(null)`. Action: `async function fetch(period: Period): Promise<void> { loading.value = true; error.value = null; try { const response = await apiClient.get<DashboardData>('/api/dashboard', { params: { period } }); current.value = response.data; } catch (e) { error.value = 'Failed to load dashboard'; throw e; } finally { loading.value = false; } }`. Return: `{ current, loading, error, fetch }`. Import `apiClient` from `@/api/client` (same import as other stores). NO list, NO create, NO update, NO remove — dashboard is read-only.
  - Verify: `rg -n "defineStore\|DashboardData\|loading\|error\|fetch" apps/web/src/stores/dashboard.ts | wc -l` returns >= 5. `docker compose exec web pnpm tsc --noEmit` exits 0.
  - Satisfies: spec `store-state-shape`, spec `fetch-sets-loading-and-updates-current`, spec `fetch-failure-sets-error`.

---

## §7 — Frontend: KpiCard Component [PENDING]

> ADR-11 (Intl.NumberFormat en-US USD). Design.md §6 component responsibilities. New directory `components/dashboard/`.

- [ ] **§7.1** Create `apps/web/src/components/dashboard/KpiCard.vue` — `<script setup lang="ts">`. Props: `label: string`, `value: string | number`, `format: 'currency' | 'number'`. Computed formatted value: `const formattedValue = computed(() => { const num = typeof props.value === 'string' ? parseFloat(props.value) : props.value; if (props.format === 'currency') { return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(num); } return new Intl.NumberFormat('en-US').format(num); })`. Template: a card-like `<div>` with `<p class="...">{{ label }}</p>` and `<p class="...">{{ formattedValue }}</p>`. Use Tailwind utility classes consistent with the existing app UI (reference other entity cards or the shadcn-vue Card component if available). The directory `components/dashboard/` is NEW — create it implicitly by placing the file there. Directory justification inline as a comment: "dashboard-specific components; NOT entities (no CRUD forms) and NOT shadcn-vue primitives."
  - Verify: `fd KpiCard.vue apps/web/src/components/` returns the file. `docker compose exec web pnpm tsc --noEmit` exits 0.
  - Satisfies: spec `renders-three-kpi-cards`, spec `kpi-cards-format-currency-with-intl`, ADR-11.

---

## §8 — Frontend: AG Charts Integration Verification [PENDING]

> Design.md §7 (verified v14 options shape). Risk #1: `ag-charts-community` may need a direct dep entry. This section resolves that risk BEFORE writing chart code in §9.

- [ ] **§8.1** Check if `ag-charts-community` is in `apps/web/package.json` `dependencies` (NOT just devDependencies): `rg "ag-charts-community" apps/web/package.json`. If present as a direct dependency → proceed. If absent (currently it is a transitive only via `ag-charts-vue3`) → add it: `docker compose exec web pnpm add ag-charts-community` (inside `apps/web/` context — use `--filter @web/app` or run inside the container with the correct cwd). Confirm the install completes without error.
  - Verify: after this step, `rg "ag-charts-community" apps/web/package.json` returns a line under `dependencies`. `rg "ag-charts-community" apps/web/pnpm-lock.yaml` returns at least one entry.
  - Satisfies: design.md §7 Risk #1 mitigation (explicit import contract for `AgChartOptions` type).

- [ ] **§8.2** Confirm the import chain resolves at TypeScript level — write a one-line type import at the top of `DashboardView.vue` (to be written in §9): `import type { AgChartOptions } from 'ag-charts-community'`. Run `docker compose exec web pnpm tsc --noEmit` — if it exits 0, the import resolves. If TypeScript errors on this import, fall back to importing from `ag-charts-vue3` re-exports (check `node_modules/.pnpm/ag-charts-vue3@14.0.0/.../dist/types/src/index.d.ts` for re-exported types).
  - Verify: `docker compose exec web pnpm tsc --noEmit` exits 0 after adding the import.
  - Satisfies: design.md §7 "VERIFY at apply" marker for `AgChartOptions` import source.

---

## §9 — Frontend: DashboardView [PENDING]

> ADR-8 (inline segmented buttons), ADR-9 (empty-state renders structure), ADR-12 (minimal loading text). Design.md §6 component tree is the layout reference.

- [ ] **§9.1** Open `apps/web/src/views/DashboardView.vue` (22-line placeholder) and REPLACE entirely. Implement `<script setup lang="ts">`: imports (`useDashboardStore`, `KpiCard`, `AgCharts` from `ag-charts-vue3`, `AgChartOptions` from `ag-charts-community`, `ref`, `computed`, `onMounted`, `watch`). State: `const period = ref<Period>('30d')`. Store: `const dashboardStore = useDashboardStore()`. `setPeriod(p: Period)`: `period.value = p; dashboardStore.fetch(p)`. Lifecycle: `onMounted(() => dashboardStore.fetch('30d'))`.
  - Verify: `rg -n "useDashboardStore\|onMounted\|setPeriod\|period" apps/web/src/views/DashboardView.vue | wc -l` returns >= 4. `docker compose exec web pnpm tsc --noEmit` exits 0.
  - Satisfies: spec `mounts-and-fetches-30d-on-load`, ADR-8 (period ref inline).

- [ ] **§9.2** Add loading and error state branches to the template: `v-if="dashboardStore.loading"` → `<div>Loading dashboard…</div>` (no KPI cards, no charts — ADR-12). `v-else-if="dashboardStore.error"` → error banner `<div>{{ dashboardStore.error }}</div>` + `<button @click="dashboardStore.fetch(period)">Retry</button>`.
  - Verify: `rg -n "loading\|error.*banner\|Retry" apps/web/src/views/DashboardView.vue | wc -l` returns >= 3.
  - Satisfies: spec `loading-state-shows-text`, spec `error-state-shows-banner-and-retry`, ADR-12.

- [ ] **§9.3** Add the page header and period selector to the template (always visible, outside the loading/error/content branches): `<h1>Dashboard</h1>`. Three `<Button>` components: `<Button :variant="period === '7d' ? 'default' : 'outline'" @click="setPeriod('7d')">7d</Button>`, same for `30d` and `90d`. Import `Button` from `@/components/ui/button`.
  - Verify: `rg -n "setPeriod.*7d\|setPeriod.*30d\|setPeriod.*90d" apps/web/src/views/DashboardView.vue | wc -l` returns 3.
  - Satisfies: spec `renders-period-selector-with-three-buttons`, spec `clicking-period-button-triggers-fetch`, spec `active-period-button-has-distinct-style`, ADR-8.

- [ ] **§9.4** Add the KPI cards row (inside `v-else` content branch, using `dashboardStore.current`): three `<KpiCard>` components: `<KpiCard label="Total revenue" :value="dashboardStore.current.total_revenue" format="currency" />`, `<KpiCard label="Total sales" :value="dashboardStore.current.total_sales" format="number" />`, `<KpiCard label="Avg. ticket" :value="dashboardStore.current.avg_ticket" format="currency" />`.
  - Verify: `rg -n "KpiCard\|Total revenue\|Total sales\|Avg.*ticket" apps/web/src/views/DashboardView.vue | wc -l` returns >= 4.
  - Satisfies: spec `renders-three-kpi-cards`, spec `kpi-cards-format-currency-with-intl`.

- [ ] **§9.5** Add empty-state contextual message (inside content branch, conditional on `dashboardStore.current?.total_sales === 0`): `<div v-if="dashboardStore.current && dashboardStore.current.total_sales === 0">No sales in this period — try a different range or create a sale.</div>`. This renders ALONGSIDE the KPI cards (which will show $0.00) and chart instances (which will render empty axes).
  - Verify: `rg -n "total_sales.*=== 0\|No sales in this period" apps/web/src/views/DashboardView.vue` returns the line.
  - Satisfies: spec `empty-period-shows-message-and-zero-values`, ADR-9.

- [ ] **§9.6** Add three computed `AgChartOptions` refs and the three `<AgCharts>` instances. Computed options — copy EXACTLY from design.md §7 verified shapes: `salesPerDayOptions` (vertical bar, xKey='date', yKey='revenue'), `topProductsOptions` (horizontal bar, direction='horizontal', xKey='name', yKey='revenue'), `topClientsOptions` (horizontal bar, direction='horizontal', xKey='name', yKey='revenue'). Each `data:` field uses `dashboardStore.current?.sales_per_day ?? []` (and analogues). Template: three `<AgCharts :options="salesPerDayOptions" style="height: 300px" />` etc. (height required — AG Charts needs explicit height to render).
  - Verify: `rg -n "salesPerDayOptions\|topProductsOptions\|topClientsOptions\|AgCharts" apps/web/src/views/DashboardView.vue | wc -l` returns >= 6. `docker compose exec web pnpm tsc --noEmit` exits 0.
  - Satisfies: spec `renders-three-ag-chart-instances`, ADR-10 (default theme, no theme prop set).

---

## §10 — Frontend: Component Tests [PENDING]

> Pattern: `vi.mock` + `vi.hoisted` (NOT `@pinia/testing` — not installed). Mirror `SalesView.spec.ts` exactly. Stub `ag-charts-vue3`, `@/components/ui/*`, `@/components/dashboard/KpiCard.vue`. No strict TDD.

- [ ] **§10.1** Create `apps/web/src/views/DashboardView.spec.ts` — boilerplate: `import { describe, it, expect, vi, beforeEach } from 'vitest'`. Use `vi.hoisted` to create `mockDashboardStore` with fields `current: null`, `loading: false`, `error: null`, `fetch: vi.fn()`. `vi.mock('@/stores/dashboard', () => ({ useDashboardStore: () => mockDashboardStore }))`. Stub `ag-charts-vue3` as `{ AgCharts: { template: '<div data-testid="ag-charts" />' } }`. Stub all `@/components/ui/*` imports (Button, etc.) with `{ template: '<slot />' }` or `{ template: '<div />' }`. Stub `@/components/dashboard/KpiCard.vue` as `{ props: ['label', 'value', 'format'], template: '<div data-testid="kpi-card">{{ label }}</div>' }`. Mount via `@testing-library/vue` or `@vue/test-utils` (check which is used in existing spec files: `rg "from '@testing-library\|from '@vue/test-utils'" apps/web/src/views/`).
  - Verify: `docker compose exec web pnpm vitest run apps/web/src/views/DashboardView.spec.ts --reporter=verbose` exits 0 (may show "no tests collected" at this step — that is fine).
  - Satisfies: prerequisite for all DashboardView spec scenarios.

- [ ] **§10.2** Test: `renders page header and period buttons` — mount `DashboardView`; assert the rendered output contains text "Dashboard"; assert three buttons with text "7d", "30d", "90d" are present.
  - Verify: `docker compose exec web pnpm vitest run apps/web/src/views/DashboardView.spec.ts --reporter=verbose` test passes.
  - Satisfies: spec `renders-period-selector-with-three-buttons`.

- [ ] **§10.3** Test: `calls fetch 30d on mount` — mount `DashboardView`; assert `mockDashboardStore.fetch` was called once with argument `'30d'`.
  - Verify: test passes.
  - Satisfies: spec `mounts-and-fetches-30d-on-load`.

- [ ] **§10.4** Test: `clicking 7d calls fetch 7d and marks button active` — mount; find the "7d" button; trigger click; assert `mockDashboardStore.fetch` was called with `'7d'`; assert the "7d" button now has `variant="default"` or equivalent active class (check by asserting the 30d button no longer has active styling if your stub renders the variant prop).
  - Verify: test passes.
  - Satisfies: spec `clicking-period-button-triggers-fetch`, spec `active-period-button-has-distinct-style`.

- [ ] **§10.5** Test: `renders 3 KPI cards when store has data` — set `mockDashboardStore.current = { period: '30d', starts_at: '...', ends_at: '...', total_revenue: '600.00', total_sales: 3, avg_ticket: '200.00', sales_per_day: [], top_products: [], top_clients: [] }`, `mockDashboardStore.loading = false`; mount `DashboardView`; assert 3 `[data-testid="kpi-card"]` elements are present.
  - Verify: test passes.
  - Satisfies: spec `renders-three-kpi-cards`.

- [ ] **§10.6** Test: `shows loading text when loading is true` — set `mockDashboardStore.loading = true`, `mockDashboardStore.current = null`; mount; assert "Loading dashboard…" text is visible; assert `[data-testid="kpi-card"]` is NOT present.
  - Verify: test passes.
  - Satisfies: spec `loading-state-shows-text`, ADR-12.

- [ ] **§10.7** Test: `shows empty contextual message when total_sales is 0` — set `mockDashboardStore.current = { ..., total_sales: 0, sales_per_day: [], top_products: [], top_clients: [] }`, `mockDashboardStore.loading = false`; mount; assert "No sales in this period" text is visible.
  - Verify: `docker compose exec web pnpm vitest run apps/web/src/views/DashboardView.spec.ts --reporter=verbose` shows 6 tests passing.
  - Satisfies: spec `empty-period-shows-message-and-zero-values`, ADR-9.

---

## §11 — Manual E2E + Documentation [PENDING]

> Cannot be automated by sdd-apply. Pending user browser walkthrough.

- [ ] **§11.1** Browser walkthrough — login → navigate to `/dashboard` → observe: header "Dashboard", period buttons (7d / 30d / 90d) with 30d highlighted, 3 KPI cards with USD-formatted values, 3 AG Charts instances with data from the seeder (revenue per day vertical bar, top products horizontal bar, top clients horizontal bar). Click "7d" → KPI values and charts update, 7d button becomes active. Click "90d" → values update again, 90d button is active.
  - Verify: DevTools Network tab shows `GET /api/dashboard?period=7d` and `GET /api/dashboard?period=90d` returning 200 with correct envelope shape. No JS console errors.
  - Satisfies: spec `mounts-and-fetches-30d-on-load`, spec `clicking-period-button-triggers-fetch`, spec `renders-three-kpi-cards`, spec `renders-three-ag-chart-instances`.
  > [PENDING USER]: browser-based manual walkthrough; agent cannot execute.

- [ ] **§11.2** Browser — empty period test — If any period shows 0 sales (e.g. `7d` may be empty on a fresh install): observe that KPI cards render with `$0.00 / 0 / $0.00`, charts render empty axes (no bars), contextual message "No sales in this period" is visible, and period selector remains visible and functional.
  - Verify: visual inspection confirms empty-state render (structure visible, values zero, message present).
  - Satisfies: spec `empty-period-shows-message-and-zero-values`, ADR-9.
  > [PENDING USER]: browser-based manual walkthrough; agent cannot execute.

- [ ] **§11.3** Update `README.md` — add `## Dashboard` section AFTER the existing `## Sales` section. Content: endpoint line (`GET /api/dashboard?period=7d|30d|90d`), period values table, KPI list (`total_revenue`, `total_sales`, `avg_ticket`), chart list (Revenue per Day — vertical bar, Top 5 Products — horizontal bar, Top 5 Clients — horizontal bar), architectural note: "Dashboard uses AG Charts v14 (ag-charts-vue3@^14.0.0). NO DashboardService — read-only aggregations live in the controller. SaleService remains the sole Service in the codebase because writes-with-rules cross the transactional boundary threshold; reads do not."
  - Verify: `rg -n "Dashboard\|ag-charts\|DashboardService" README.md | wc -l` returns >= 3.
  - Satisfies: project documentation, design.md §12 wrap-up.

- [ ] **§11.4** Create `openspec/changes/dashboard-kpis/state.yaml` — content: `change: dashboard-kpis`, `status: apply-in-progress`, `phases_complete: [explore, proposal, spec, design, tasks]`, `phases_pending: [apply, verify, archive]`, `artifact_store: openspec`, `task_file: openspec/changes/dashboard-kpis/tasks.md`, `spec_file: openspec/changes/dashboard-kpis/specs/dashboard.md`, `design_file: openspec/changes/dashboard-kpis/design.md`, `total_tasks: 55`, `backend_tasks: 25`, `frontend_tasks: 26`, `docs_tasks: 4`.
  - Verify: `fd state.yaml openspec/changes/dashboard-kpis/` returns the file.
  - Satisfies: SDD artifact trail for the dashboard-kpis change.

---

## Notes for `sdd-apply`

- **Dependency order is STRICT**: §1 (DashboardIndexRequest) → §2 (DashboardController — implement in sub-task order 2.1–2.6) → §3 (route) → §4 (feature tests) → §5 (types) → §6 (store) → §7 (KpiCard) → §8 (AG Charts verification) → §9 (DashboardView — implement in sub-task order 9.1–9.6) → §10 (component tests) → §11 (E2E + docs).
- **§7 and §8 can run in parallel** — KpiCard component and AG Charts verification have no mutual dependency.
- **`components/dashboard/` is a NEW directory** (alongside `components/entities/` and `components/ui/`). Do NOT place KpiCard.vue in `components/entities/` — the proposal had a typo there; the design.md is the source of truth.
- **NO migrations, NO models, NO factories, NO seeders** — these were all delivered by `sales-engine`. Dashboard is read-only; it reads from existing tables.
- **NO `JsonResource`** — `DashboardController::index()` returns a plain PHP array; Laravel serialises it to JSON. `AppServiceProvider::withoutWrapping()` is already set.
- **NO router changes, NO sidebar changes** — `/dashboard` route and the Dashboard nav item both already exist from `entity-crud` / `setup-monorepo-docker`.
- **`Rule::in(['7d', '30d', '90d'])` in `DashboardIndexRequest`** — this is on a GET request; the param is `nullable` (absent = default to 30d, handled in `validated()` override). Do NOT use `required` — that would make the param mandatory.
- **`avg_ticket` guard** — backend NEVER returns `NaN` or division-by-zero. When `total_sales === 0`, return `"0.00"`. Frontend never divides.
- **AG Charts height** — `<AgCharts>` requires an explicit container height to render (e.g. `style="height: 300px"` or a Tailwind `h-72`/`h-80` class). Without it, the chart renders at 0px height and appears blank.
- **`direction: 'horizontal'` on bar series** — confirmed against `ag-charts-types@14.0.0` type defs. Horizontal bar ALSO requires swapping axis positions: `{ type: 'number', position: 'bottom' }` and `{ type: 'category', position: 'left' }`.
- **Do NOT commit. Do NOT open a PR.** Deliver all files, stop.
- **Total task count**: 55 atomic checkboxes across 11 sections.
