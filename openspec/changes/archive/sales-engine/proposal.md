# Proposal — sales-engine

## Why

After `entity-crud` ✅ the app has Clients, Products and Services CRUD with a navigation shell, but no way to actually **sell** anything — the central business workflow of the challenge is missing. `sales-engine` adds the Sales bounded context: an authenticated user can record a commercial transaction (one Client buying one or more Products and/or Services on a date) and review historical sales. This is the change where the four PDF business rules (`daily_sequence`, 3-clients-per-day, service availability via required product stock, atomic stock decrement) become real, transactional, and testable — and it is the FIRST and ONLY place in the project where a Service layer with `DB::transaction` + `lockForUpdate()` is justified. That architectural contrast (thin controllers for CRUD vs. Service-with-locks for Sales) is the single most important thing to defend in the interview.

## What changes

### IN SCOPE

**Backend (`apps/api/`)**
- `sales` table — header: `id, client_id, sale_date, daily_sequence, total, timestamps` (no soft delete; sales are immutable).
- `sale_items` table — detail: `id, sale_id, product_id?, service_id?, item_name (snapshot), quantity, unit_price (snapshot), subtotal, timestamps`. Two nullable FKs (product_id + service_id) — not polymorphic. Both FKs `ON DELETE SET NULL`.
- `Sale` + `SaleItem` Eloquent models; `Client::hasMany(Sale)` and `Product::hasMany(SaleItem)` relations added.
- `app/Services/SaleService.php` — single Service class owning the `DB::transaction` + all four business rules + product row locking.
- `SaleController` (`Api/SaleController.php`) — thin: `index`, `store`, `show` only. `store()` is `return new SaleResource($this->saleService->create($r->validated()));`. **No update, no destroy.**
- `StoreSaleRequest` FormRequest — payload-shape validation (client_id exists, items required + min:1, per-line product XOR service, quantity ≥ 1, etc.). Business rules NOT here.
- `SaleResource` + `SaleItemResource` — eager-loads `client (withTrashed)` and the per-line `product`/`service` (also withTrashed) so historical sales render after a referenced entity is soft-deleted.
- `routes/api.php` — `Route::apiResource('sales', SaleController::class)->only(['index','store','show'])` inside the existing `auth:sanctum` group.
- `SaleFactory`, `SaleItemFactory`, `SaleSeeder` (called AFTER `ServiceSeeder` in `DatabaseSeeder`).
- `tests/Feature/SaleControllerTest.php` — happy paths + each business-rule rejection path (422 with meaningful message) + auth + validation.

**Frontend (`apps/web/`)**
- `views/SalesView.vue` — AG Grid list with server-side filtering on `client_id`, `date_from`, `date_to`; "New Sale" toolbar button; row click opens read-only detail.
- `components/entities/SaleCreateSheet.vue` — single-page slide-over form: client select, date (defaults today), dynamic line-item rows (type Product|Service + item select + quantity, unit_price auto-filled read-only, subtotal computed, grand total computed), submit.
- `components/entities/SaleDetailDialog.vue` — read-only Dialog showing header + line items.
- `stores/sales.ts` — Pinia store matching the entity-crud shape (`items`, `loading`, `error`, `current`, `list(params?)`, `create(payload)`, `fetch(id)`).
- `schemas/sale.ts` — Zod schema mirroring `StoreSaleRequest`.
- `router/index.ts` — add `{ path: 'sales', name: 'sales', component: () => import('@/views/SalesView.vue') }` as child of `AppLayout`.
- `components/layout/AppSidebar.vue` — replace the disabled "Sales (coming soon)" placeholder with the live `/sales` link (entity-crud already reserved the slot).

### OUT OF SCOPE (DEFERRED — each with a WHY)

- **Edit / cancel / refund / soft-delete of sales** — sales are immutable financial records; append-only is the textbook accounting pattern, drastically simpler to test and defend (no audit-trail tables, no reversal entries).
- **Discounts, tax, multi-currency, promotions** — none in the challenge brief; would force a pricing engine that has nothing to do with the four business rules being demonstrated.
- **PDF / CSV export** — not in brief; pure UI feature with no architectural value for the interview.
- **Dashboard charts, sales analytics, KPI cards** — belongs to a separate `dashboard` change that consumes seeded sales data.
- **Real-time stock notifications, websockets** — overkill for a demo.
- **`SalesService` retry/queue on contention** — at challenge scale there is no contention; pessimistic locking is enough and easier to defend than retry queues.

## Architectural decisions (ADR-lite)

### ADR-1 — Header-detail schema (`sales` + `sale_items`)

- **Considered**: (a) single `sales` table with JSON `items` column, (b) header-detail with two FK tables.
- **Chose**: (b) header-detail.
- **Why**: FK integrity is enforced at the DB level (a referenced product/service can be soft-deleted but never silently vanish); Rule (b)'s 3-clients-per-day query becomes a clean JOIN instead of `jsonb_array_elements`; AG Grid renders nested line items naturally; this is the standard relational pattern, instantly recognizable in code review.
- **Tradeoff accepted**: one extra migration and one extra Eloquent model vs. the JSON shortcut. Negligible cost for the integrity gained.

### ADR-2 — Two nullable FKs on `sale_items` — NOT polymorphic

- **Considered**: (a) polymorphic `(saleable_type, saleable_id)`, (b) two nullable FKs `product_id` + `service_id`.
- **Chose**: (b) two FKs.
- **Why**: Polymorphic FKs cannot be enforced at the DB level (no constraint can reference a column whose target table is a runtime string). With two FKs we get true `REFERENCES products(id) ON DELETE SET NULL` and the same for services. Only two line-item types exist (not N), so the "extensibility" argument for polymorphic is theoretical. The Rule-b query is `WHERE sale_items.product_id = ?` — readable in any SQL client.
- **Tradeoff accepted**: a row-level CHECK to enforce "exactly one of product_id / service_id is non-null" is application-level (in `StoreSaleRequest`), not DB-level. Acceptable — the validation lives in one place we own.

### ADR-3 — `SaleService` class — NOT fat controller

- **Considered**: (a) `DB::transaction()` inside `SaleController::store()`, (b) dedicated `app/Services/SaleService.php`.
- **Chose**: (b) Service class.
- **Why**: The transaction owns four business rules, three row locks, and a multi-step read-modify-write (max(daily_sequence), stock check, stock decrement, sale insert, line item inserts). Putting that in a controller mixes HTTP concerns with domain logic and makes unit-testing painful (must mock a Request). A Service class is unit-testable with plain arrays, reusable from artisan commands or queue jobs, and produces a one-line controller (`return new SaleResource($this->saleService->create($r->validated()))`). This is the architectural contrast with `entity-crud` (ADR-B1 there explicitly reserved Service-layer for sales-engine) — the contrast IS the interview argument.
- **Tradeoff accepted**: one extra class file. Trivial.

### ADR-4 — Pessimistic locking (`lockForUpdate`) — NOT optimistic, NOT DB-only

- **Considered**: (a) optimistic locking with a `version` column, (b) pessimistic `SELECT ... FOR UPDATE`, (c) rely on DB constraints (partial unique index on `(client_id, sale_date, daily_sequence)`) and retry on collision.
- **Chose**: (b) pessimistic locking, with the unique index from (c) as a belt-and-suspenders safety net.
- **Why**: Pessimistic is the idiomatic Laravel pattern for read-modify-write on numeric counters and stock; it serializes concurrent writers naturally without retry loops; it directly demonstrates understanding of transactional correctness in the interview. Optimistic version counters require explicit retry logic and don't naturally express the `MAX(daily_sequence) + 1` pattern. DB-only enforcement can't express Rule (b) (it's a COUNT across a join).
- **Tradeoff accepted**: under hypothetical high contention pessimistic locks reduce throughput. At challenge scale (1 user, demo data) this is irrelevant.

### ADR-5 — Snapshot `item_name` + `unit_price` on `sale_items`

- **Considered**: (a) reference the live product/service for name and price at render time, (b) snapshot `item_name` and `unit_price` onto the line item at sale time.
- **Chose**: (b) snapshot.
- **Why**: This is the classic interview question — "what happens when the product's name changes after the sale was recorded?". The textbook answer is "the historical sale must show the name and price AT THE TIME OF SALE". Snapshot columns make the sale a true append-only historical record: the underlying product can be renamed, repriced, or soft-deleted and the sale still renders correctly. This is the same logic used by every invoicing/POS system in the world.
- **Tradeoff accepted**: ~30 bytes per line item of denormalized data. Negligible.

### ADR-6 — Stock check interpretation for Rule (c): `stock >= sum(quantity)` — NOT `stock > 0`

- **Considered**: (a) `stock > 0` (any stock is enough — service-as-availability-gate interpretation), (b) `stock >= sum(quantity)` where the sum is over every line item in the sale that references this product (either as a direct product line or as a service whose `required_product_id` equals this product).
- **Chose**: (b) `stock >= sum(quantity)`.
- **Why**: `stock > 0` is plainly wrong — a sale of quantity 5 against stock 1 must fail before we even attempt to decrement. The rule's intent is "you cannot sell what you do not have". The check must be against the TOTAL demand for that product across the sale (a sale might include both a Product line for product X and a Service line whose required product is X — both consume the same physical stock). The aggregation happens inside the Service after row-locking the product.
- **Tradeoff accepted**: slightly more complex aggregation than a `stock > 0` short-circuit. The added rigor matches the brief and pre-empts the interview "what if quantity > 1?" follow-up.

### ADR-7 — Lock products in `id ASC` order — deadlock prevention

- **Considered**: (a) lock products in payload order, (b) lock products in deterministic `id ASC` order.
- **Chose**: (b) `id ASC`.
- **Why**: When two concurrent sales involve overlapping product sets (e.g., sale A locks products [3,5] and sale B locks [5,3]) the database can deadlock if locks are acquired in different orders. Sorting product IDs ascending before issuing `Product::whereIn('id', $sortedIds)->lockForUpdate()->get()` guarantees every transaction acquires locks in the same order, eliminating the deadlock vector. Standard concurrency hygiene; one of those decisions that pre-empts the senior interviewer's "what about deadlocks?" question.
- **Tradeoff accepted**: one `sort()` call before the lock query. Free.

### ADR-8 — `SaleResource` eager-loads with `withTrashed()`

- **Considered**: (a) default Eloquent eager-load (excludes soft-deleted), (b) `withTrashed()` on the client + product + service eager-loads.
- **Chose**: (b) `withTrashed()` everywhere a sale references a soft-deletable entity.
- **Why**: Sales are historical records that MUST survive client/product/service soft-deletes. If a client is soft-deleted after their sale was recorded, a default eager-load would return `client = null` and the historical sale would be unattributable. `withTrashed()` keeps the reference resolvable; the frontend can render the soft-deleted client with a subtle "(archived)" marker if desired. The `item_name`/`unit_price` snapshot from ADR-5 covers the case where the product/service is fully gone — together the two patterns make sales resilient to any downstream entity lifecycle change.
- **Tradeoff accepted**: must remember `withTrashed()` in every eager-load. Documented in `SaleResource`.

### ADR-9 — Sales are append-only (no edit, no delete, no soft-delete)

- **Considered**: (a) full CRUD on sales, (b) append-only.
- **Chose**: (b) append-only.
- **Why**: Sales are immutable financial records — the accounting industry has handled this for centuries with append-only ledgers (correcting entries are NEW transactions, never edits of old ones). For an MVP this is dramatically simpler: no concurrency on update, no audit table, no reversal logic, no "edit closes the sale's stock decrement and re-applies the new quantity" gymnastics. Defensible in the interview as the canonical pattern.
- **Tradeoff accepted**: cannot fix a typo on a sale after submission. Acceptable for a demo; in production the answer is "issue a corrective sale", not "edit the original".

### ADR-10 — `daily_sequence` scope: per-client, per-day

- **Considered**: (a) global sequence per day, (b) per-(client, day) sequence.
- **Chose**: (b) per-(client, day) — sale_date + client_id is the natural grouping, sequence starts at 1 for each tuple.
- **Why**: This is what the PDF rule says ("every sale gets a per-client, per-day sequential number — client X on 2026-06-29 → sale #1, #2, #3..."). Computed inside the transaction via `SELECT MAX(daily_sequence) + 1 FROM sales WHERE client_id = ? AND DATE(sale_date) = ? FOR UPDATE`. A partial unique index `(client_id, sale_date, daily_sequence)` enforces uniqueness at the DB level as a safety net (per ADR-4).
- **Tradeoff accepted**: none — this is the requirement.

### ADR-11 — Frontend: single-page Sheet form — NOT multi-step wizard

- **Considered**: (a) multi-step wizard (client → date → line items → review), (b) single-page form inside the same Sheet pattern entity-crud established.
- **Chose**: (b) single-page form.
- **Why**: Pattern alignment with the rest of the app — every other entity uses a slide-over Sheet for create/edit. A wizard would introduce a new UX paradigm just for sales, adding cognitive surface in a demo that lasts minutes. All sale fields fit comfortably on one screen; the dynamic line-items section is `v-for` over a reactive array — standard Vue. Faster to build, faster to demo, easier to defend ("why a wizard if there's no need?").
- **Tradeoff accepted**: long sales (many line items) require scrolling inside the Sheet. Acceptable.

### ADR-12 — Server-side filtering on `client_id` + date range — NOT client-side

- **Considered**: (a) load all sales client-side and filter in AG Grid, (b) server-side query params (`client_id`, `date_from`, `date_to`) consumed by `SaleController::index`.
- **Chose**: (b) server-side.
- **Why**: Sales is the only entity in the app where the dataset grows monotonically with usage (every transaction adds rows; nothing is deleted). Client-side filtering of an ever-growing list breaks down within weeks of demo use. Server-side filtering is two extra `when()` clauses in the controller and three query params on the frontend — cheap insurance. The list endpoint still uses `paginate(15)` matching the entity-crud convention.
- **Tradeoff accepted**: slightly more frontend wiring (debounced filter inputs hitting the API). Worth it for a defensible answer to "what happens at scale?".

## Capabilities

### New Capabilities

- **`sales`**: Sales bounded context. Backend: REST API at `/api/sales` with `index/store/show` only (no PATCH, no DELETE), `SaleService` owning the transactional business rules R1–R5. Frontend: `/sales` AG Grid list with server-side filtering + `SaleCreateSheet` (slide-over form) + `SaleDetailDialog` (read-only). Includes the `sales` + `sale_items` tables with header-detail schema, snapshot columns, and product-row pessimistic locking.

### Modified Capabilities

- **`app-shell`**: Replace the disabled "Sales (coming soon)" sidebar entry with the live `/sales` link. The 5-item ordered list of nav items in the `Sidebar Navigation Items` requirement gains Sales as the 5th item. (Slot was already reserved in entity-crud — this finalises it.)

## Affected Areas

| Area | Files | Type of change |
|------|-------|----------------|
| Backend migrations | `apps/api/database/migrations/2026_06_29_230000_create_sales_table.php`, `2026_06_29_240000_create_sale_items_table.php` | created |
| Backend models | `apps/api/app/Models/Sale.php`, `SaleItem.php` | created |
| Backend models (relations) | `apps/api/app/Models/Client.php`, `Product.php` | modified (add `hasMany`) |
| Backend service | `apps/api/app/Services/SaleService.php` | created (FIRST Service in project) |
| Backend controller | `apps/api/app/Http/Controllers/Api/SaleController.php` | created (thin: index/store/show only) |
| Backend FormRequest | `apps/api/app/Http/Requests/StoreSaleRequest.php` | created |
| Backend API Resources | `apps/api/app/Http/Resources/SaleResource.php`, `SaleItemResource.php` | created |
| Backend routes | `apps/api/routes/api.php` | modified (one line) |
| Backend factories | `apps/api/database/factories/SaleFactory.php`, `SaleItemFactory.php` | created |
| Backend seeder | `apps/api/database/seeders/DatabaseSeeder.php`, `SaleSeeder.php` | modified + created |
| Backend feature tests | `apps/api/tests/Feature/SaleControllerTest.php` | created |
| Frontend Zod schema | `apps/web/src/schemas/sale.ts` | created |
| Frontend types | `apps/web/src/types/sale.ts` | created |
| Frontend store | `apps/web/src/stores/sales.ts` | created |
| Frontend view | `apps/web/src/views/SalesView.vue` | created |
| Frontend components | `apps/web/src/components/entities/SaleCreateSheet.vue`, `SaleDetailDialog.vue` | created |
| Frontend router | `apps/web/src/router/index.ts` | modified (add `/sales` child route) |
| Frontend sidebar | `apps/web/src/components/layout/AppSidebar.vue` | modified (enable Sales nav item) |
| Docs | `README.md` | modified (add Sales section) |

## Risks

| Risk | Severity | Mitigation |
|------|----------|------------|
| Deadlocks under concurrent sales with overlapping products | LOW | ADR-7 — lock products in `id ASC` order, always. |
| Stock decrement going below zero | LOW | Application-level guard inside the locked transaction (per Rule d); DB-level CHECK is advisory on Postgres `unsignedInteger`. |
| `daily_sequence` collision under high concurrency | LOW | ADR-4 — `lockForUpdate` serialises writers; partial unique index `(client_id, sale_date, daily_sequence)` as safety net. |
| Soft-deleted client/product/service breaks historical sale rendering | MEDIUM | ADR-8 + ADR-5 — `withTrashed()` eager-loads + snapshot columns. |
| Sale created with a line item whose quantity exceeds stock + no rollback | LOW | All inserts (sale + line items) happen INSIDE the transaction, AFTER the stock check; any failure aborts the entire transaction. |
| High-contention stress (10+ concurrent sales/sec) | OUT OF SCOPE | Demo-scale app; documented as a future scalability concern, not addressed in this MVP. |

## Migration / Data Impact

- **New tables only** — `sales` + `sale_items`. No destructive migrations.
- **No changes to existing tables** beyond Eloquent relation methods on `Client` and `Product` (code-only, no DB).
- **Seeder additions only** — `SaleSeeder` runs AFTER `ClientSeeder` / `ProductSeeder` / `ServiceSeeder` (FKs require those rows to exist). `migrate:fresh --seed` remains the canonical reset.

## Rollback Plan

- Drop the two new migrations: `php artisan migrate:rollback --step=2` removes `sale_items` then `sales`.
- Revert the relation methods on `Client.php` and `Product.php` (one-line removals).
- Remove the `apiResource` line from `routes/api.php`.
- Remove the `/sales` child route from `router/index.ts`.
- Revert the `AppSidebar.vue` nav item back to disabled state.
- No data loss outside the new tables.

## Dependencies

**Upstream (must be complete)**:
- `setup-monorepo-docker` ✅
- `auth-sanctum` ✅
- `entity-crud` ✅ — provides Clients, Products, Services, AppLayout, AppSidebar (with the reserved Sales slot).

**Downstream (this change unblocks)**:
- `dashboard` — KPI cards and charts consume seeded sales data.

## Success Criteria

- [ ] `docker compose exec api php artisan migrate:fresh --seed` runs cleanly; `sales` and `sale_items` tables populate with realistic demo data exercising each business rule.
- [ ] `POST /api/sales` with valid payload returns 201 + the created `Sale` resource (with line items + computed `daily_sequence` + grand `total`).
- [ ] `POST /api/sales` that violates Rule (a) — impossible by construction since service computes the sequence — passes always.
- [ ] `POST /api/sales` that violates Rule (b) — a product already sold to 3 distinct clients today, attempted by a 4th — returns 422 with a meaningful message; no row inserted.
- [ ] `POST /api/sales` that violates Rule (c) — service whose `required_product_id` has stock 0 — returns 422; no row inserted.
- [ ] `POST /api/sales` that violates Rule (d) — quantity exceeds stock — returns 422; product stock unchanged (transaction rolled back).
- [ ] `GET /api/sales?client_id=1&date_from=2026-06-01&date_to=2026-06-30` returns the paginated filtered list.
- [ ] `GET /api/sales/{id}` returns the sale with line items, including snapshot `item_name`/`unit_price` even if the underlying product is soft-deleted.
- [ ] All endpoints return 401 without a valid session.
- [ ] `php artisan test --filter=SaleControllerTest` passes — happy paths + each business-rule rejection.
- [ ] Browser: click "Sales" in sidebar → `/sales` loads with AG Grid populated.
- [ ] Browser: "New Sale" opens Sheet → fill client + date + at least one line item → submit → Sheet closes → grid refreshes with the new row.
- [ ] Browser: click a row → Detail Dialog opens read-only with all line items + grand total visible.
- [ ] Browser: filter inputs (client + date range) update the grid via server-side query.
- [ ] No edit / delete actions visible in the UI for sales (append-only).
