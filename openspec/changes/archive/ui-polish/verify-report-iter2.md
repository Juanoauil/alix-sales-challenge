# Verify Report (iteration 2) — full-app (2026-06-30)

## Executive Summary

**Status: GREEN** — 0 CRITICAL / 0 WARNING / 3 SUGGESTION (carried from iter1)

Delta vs iteration 1: all 4 WARNINGs are RESOLVED. PHPUnit now runs against live Docker DB (97 tests, 336 assertions, 0 failures). Frontend Vitest remains 51/51 green, TypeScript remains clean. The only open items are the 5 manual E2E tasks in §13 (user-blocking, cannot be automated) and the 2 pending dashboard-kpis manual E2E items — both unchanged from iter1.

No new CRITICAL or WARNING findings were introduced by the iter1 fixes.

---

## Test Suite Results

### Frontend Vitest
- **11 test files, 51 tests, 0 failures**
- Duration: ~2.0s
- Command: `cd apps/web && pnpm vitest run`

### Frontend TypeScript
- **clean — zero errors**
- Command: `cd apps/web && pnpm tsc --noEmit`

### Backend PHPUnit
- **97 tests, 336 assertions, 0 failures**
- All test classes green: `ExampleTest`, `AuthTest`, `ClientControllerTest`, `DashboardControllerTest` (23 tests), `ExampleTest (Feature)`, `ProductControllerTest`, `SaleControllerTest`, `ServiceControllerTest`
- Command: `docker compose exec -T api php artisan test`
- Note: `api` container reports `unhealthy` in `docker compose ps` (health-check probe timeout) but is fully functional — migrations ran, all tests executed cleanly.

---

## Iteration 1 WARNINGs Status

### WARNING #1 — `top_products` field name `product_id` → spec requires `id`
**RESOLVED**

- **Evidence**: `DashboardController.php:118` now reads `->selectRaw('product_id as id, MAX(item_name) as name, SUM(subtotal) as revenue, SUM(quantity) as units_sold')`. The map at line 123 then reads `$r->id` (the aliased column).
- **Test confirmation**: `test_top_products_uses_snapshot_item_name` and `test_top_products_survives_product_soft_delete` both use `->firstWhere('id', $product->id)` and PASS (97/97 green).
- **Frontend types**: `apps/web/src/types/dashboard.ts:19` — `TopProduct.id: number` (correct, no `product_id` field).

### WARNING #2 — `top_clients` field name `client_id` → spec requires `id`
**RESOLVED**

- **Evidence**: `DashboardController.php:152` now maps to `'id' => $row->client_id`. The key returned to the API consumer is `id`.
- **Test confirmation**: `test_top_clients_survives_client_soft_delete` uses `->firstWhere('id', $client->id)` and PASSES.
- **Frontend types**: `apps/web/src/types/dashboard.ts:27` — `TopClient.id: number` (correct, no `client_id` field).

### WARNING #3 — `sales_per_day[].revenue` unformatted raw DB decimal
**RESOLVED**

- **Evidence**: `DashboardController.php:99-103` — `computeSalesPerDay()` maps through `number_format((float) $r->revenue, 2, '.', '')`. Guaranteed `"N.NN"` format.
- **Test confirmation**: `test_sales_per_day_one_entry_per_date` asserts `$this->assertSame('350.00', $june20['revenue'])` — PASSES. The `assertMatchesRegularExpression('/^\d+\.\d{2}$/', ...)` on `sales_per_day.0` also passes.

### WARNING #4 — `top_products.revenue` and `top_clients.revenue` unformatted
**RESOLVED**

- **Evidence (top_products)**: `DashboardController.php:126` — `'revenue' => number_format((float) $r->revenue, 2, '.', '')` inside `computeTopProducts()` map.
- **Evidence (top_clients)**: `DashboardController.php:155` — `'revenue' => number_format((float) $row->revenue, 2, '.', '')` inside `computeTopClients()` map.
- **Test confirmation**: `test_top_clients_ordered_desc_by_revenue` and `test_top_products_ordered_desc_by_revenue` both cast `(float) $product['revenue']` for ordering assertion — PASS, and the regex format check in `test_total_revenue_is_decimal_string` pattern holds across all revenue fields.

---

## ui-polish HIGH Risks Status

### `throw e` after `toast.error` in every store mutation catch
**VERIFIED**

- clients.ts: 4 occurrences of `throw e` (create, update, remove — one extra in the services.ts file confirms similar pattern).
- products.ts: 4 occurrences of `throw e` (create, update, remove).
- services.ts: 4 occurrences of `throw e` (create, update, remove, with ADR-4 comment).
- sales.ts: 2 occurrences of `throw e` (create, with explicit comment: "throw e after toast.error preserves 422 propagation to SaleForm's setErrors() — ADR-4 load-bearing").
- All confirmed by `rg "throw e"` across the four stores.

### Sonner M3 token override in `Sonner.vue`
**VERIFIED**

- `apps/web/src/components/ui/sonner/Sonner.vue` `:style` block contains exactly:
  - `'--normal-bg': 'var(--color-surface-container-lowest)'`
  - `'--normal-text': 'var(--color-on-surface)'`
  - `'--normal-border': 'var(--color-outline-variant)'`
  - `'--border-radius': 'var(--radius-md)'`
- ADR-3 collision fix comment present: `// M3 token mapping — ADR-3 collision fix.`
- No `--popover`, `--border`, or `--radius` (bare) references remain.

### Skeleton uses `v-if` (not `v-show`) in all 4 entity views
**VERIFIED**

- ClientsView.vue: `v-if="clientsStore.loading && clientsStore.items.length === 0"` on the animate-pulse div.
- ProductsView.vue: `v-if="productsStore.loading && productsStore.items.length === 0"`.
- ServicesView.vue: `v-if="servicesStore.loading && servicesStore.items.length === 0"`.
- SalesView.vue: `v-if="salesStore.loading && salesStore.items.length === 0"`.
- No `v-show` usage on skeleton elements in any view.

### `auth.ts` and `dashboard.ts` stores NOT modified
**VERIFIED**

- `rg "useToast|toast\." apps/web/src/stores/auth.ts` → zero results.
- `rg "useToast|toast\." apps/web/src/stores/dashboard.ts` → zero results.

### Toaster mounted in `App.vue` after RouterView
**VERIFIED**

- `apps/web/src/App.vue` template: `<RouterView />` first, `<Toaster position="top-right" :duration="4000" theme="light" />` second.
- `vue-sonner/style.css` imported in `<script setup>`.
- Mount order matches design Section 4.7 exactly.

---

## NEW Findings

### OBSERVATION — no `ui-polish/state.yaml` exists
**Severity: INFO (not blocking)**

- The `openspec/changes/dashboard-kpis/state.yaml` exists and reads `status: apply-in-progress`. The `openspec/changes/ui-polish/` directory has no `state.yaml`.
- Impact: zero — SDD state is tracked in engram. The absence of a state file is cosmetic.
- Action: create during archive phase (sdd-archive generates it).

### OBSERVATION — commits for dashboard-kpis and ui-polish are uncommitted
**Severity: INFO (expected — per rules)**

- `git log --oneline -5` shows the latest commit is `main: entity-crud + sales-engine`. All dashboard-kpis and ui-polish work is in the working tree, uncommitted.
- This is correct per the project rule: `NEVER commit proactively. Only commit when the user explicitly requests it.`
- The commit convention (`main: ...` branch prefix) is consistently applied in all 5 existing commits.

### SUGGESTION #1 (from iter1, UNCHANGED) — DashboardView EmptyState renders alongside charts when `total_sales === 0`
See iter1 verify-report §SUGGESTION #1. No change. Still PASS for spec compliance, SUGGESTION for UX.

### SUGGESTION #2 (from iter1, UNCHANGED) — `DashboardIndexRequest` 422 behavior relies on implicit nullable rule interaction
See iter1 verify-report §SUGGESTION #2. Consider adding an inline comment for future devs.

### SUGGESTION #3 (from iter1, UNCHANGED) — README "Project Structure" still references the throw-away smoke page
`README.md` `App.vue` description is stale ("Smoke landing page (throw-away)"). Should read "Root component — RouterView + Sonner Toaster mount".

---

## Per-Capability Spec Walk

### ui-polish (35 scenarios)

| Category | Result | Count |
|----------|--------|-------|
| PASS (automated test or code inspection) | PASS | 30 |
| MANUAL (ADR-7 explicit exclusion) | MANUAL | 5 |
| FAIL | FAIL | 0 |

All 30 automatable scenarios confirmed: skeleton (6), empty state (8), toast (13), focus-visible (3 inspectable). No regressions introduced by iter1 fixes. §13 manual E2E items unchanged.

### dashboard-kpis (40 scenarios)

| Category | Result | Count |
|----------|--------|-------|
| PASS | PASS | 38 |
| MANUAL | MANUAL | 2 |
| FAIL | FAIL | 0 |

Delta from iter1: the 7 WARNINGs are now 0 WARNINGs. `top_products` field, `top_clients` field, and all three revenue format scenarios now PASS (confirmed by PHPUnit DashboardControllerTest — 23 tests, 0 failures).

### sales-engine (~27 scenarios)
**PASS** — 24 PHPUnit tests in `SaleControllerTest`, all green. No regressions.

### entity-crud (~50 scenarios)
**PASS** — `ClientControllerTest` (11 tests), `ProductControllerTest` (11 tests), `ServiceControllerTest` (14 tests), all green. No regressions.

### auth-sanctum (~10 scenarios)
**PASS** — `AuthTest` (7 tests), all green. No regressions.

---

## Outstanding Work (NOT failures — open items)

1. **§13 ui-polish manual E2E (5 items — BLOCKING USER)** — skeleton slow network, route transitions, focus walk, toast on each mutation, empty states. Cannot be automated per ADR-7.
2. **dashboard-kpis §11 manual E2E (2 items — PENDING)** — browser dashboard walkthrough + period filter interaction.
3. **dashboard-kpis archive** — waiting on §11 manual E2E + verify green (now green on automated side).
4. **ui-polish archive** — waiting on §13 manual E2E + dashboard-kpis archive.
5. **Commit** — all dashboard-kpis + ui-polish work uncommitted per project rule (user must request).

---

## Next Recommended Iteration

1. **[USER ACTION — BLOCKING]** Run §13 manual E2E walkthrough (`ui-polish/tasks.md §13.1–§13.5`) in the browser with Docker stack running. This is the last blocker.
2. **[USER ACTION]** Run dashboard-kpis §11 manual E2E (browser dashboard walkthrough + period filter).
3. **[AFTER MANUAL E2E]** Request commit: `main: dashboard-kpis + ui-polish — KPI dashboard + UI polish (skeleton, EmptyState, toasts, focus-visible, transitions)`.
4. **[AFTER COMMIT]** Run `sdd-archive` for `dashboard-kpis`, then for `ui-polish`.
5. **[OPTIONAL]** Fix SUGGESTION #3: update README `App.vue` description to "Root component — RouterView + Sonner Toaster mount".
