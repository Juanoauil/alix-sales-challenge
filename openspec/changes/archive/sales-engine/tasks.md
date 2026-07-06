# Tasks — sales-engine

> Source artifacts: `proposal.md`, `specs/sales.md` (38 scenarios), `specs/app-shell.md` (4 scenarios), `design.md` (12 ADRs, Service pseudocode, data model, error matrix).
> Order is dependency-respecting: execute top-to-bottom. Each task has a verification step tied to the spec scenario it satisfies.

**Execution context**: Docker stack from `setup-monorepo-docker` is RUNNING (api:8000, web:5173, db:5432). All backend commands run inside the `api` container; all frontend commands run inside the `web` container.

**Docker cheat sheet**:
- `docker compose exec api <cmd>` — run inside api container (php artisan, composer)
- `docker compose exec web <cmd>` — run inside web container (pnpm, node)

**Key sequencing rules**:
- Migrations (§1) BEFORE Models (§2) BEFORE Factories (§3) BEFORE Service (§4)
- Service (§4) BEFORE Controller (§7) — controller delegates directly to Service
- Domain exceptions (§4.3) BEFORE FormRequests (§5) — exceptions must exist for tests to reference
- Backend fully passing (§1–§10) BEFORE frontend (§11–§17)
- Types+Schemas+Store (§11) BEFORE SaleForm (§14), SaleDetailDialog (§15), SalesView (§16)
- AppSidebar nav (§12) and Router (§13) can run in parallel with §11 (no dependency)
- `migrate:fresh --seed` (§9.2) MUST run before Feature Tests (§10)

---

## §1 — Backend: Migrations

> ADR-1 (header-detail schema), ADR-2 (dual FK + CHECK constraint on sale_items), ADR-9 (no deleted_at), ADR-4 (unique index on sales as backstop), design.md §3 Data Model.

- [ ] **§1.1** Create `apps/api/database/migrations/2026_06_29_230000_create_sales_table.php` — columns: `id` (bigIncrements), `client_id` (unsignedBigInteger NOT NULL, FK → clients(id) ON DELETE RESTRICT), `sale_date` (date NOT NULL), `daily_sequence` (unsignedInteger NOT NULL), `total` (decimal 10,2 NOT NULL), `timestamps()`. NO `softDeletes()`. Indexes: `INDEX(client_id)`, `INDEX(sale_date)`, `UNIQUE(client_id, sale_date, daily_sequence)`.
  - Verify: `docker compose exec api php artisan migrate --path=database/migrations/2026_06_29_230000_create_sales_table.php && docker compose exec api php artisan tinker --execute="dd(Schema::hasTable('sales'));"` outputs `true`.
  - Satisfies: data model §3, ADR-1, ADR-4 (unique backstop), ADR-9 (no deleted_at).

- [ ] **§1.2** Create `apps/api/database/migrations/2026_06_29_240000_create_sale_items_table.php` — columns: `id` (bigIncrements), `sale_id` (unsignedBigInteger NOT NULL, FK → sales(id) ON DELETE CASCADE), `product_id` (unsignedBigInteger NULL, FK → products(id) ON DELETE SET NULL), `service_id` (unsignedBigInteger NULL, FK → services(id) ON DELETE SET NULL), `item_name` (string 255 NOT NULL), `quantity` (unsignedInteger NOT NULL), `unit_price` (decimal 10,2 NOT NULL), `subtotal` (decimal 10,2 NOT NULL), `timestamps()`. NO `softDeletes()`. Indexes: `INDEX(sale_id)`, `INDEX(product_id)`, `INDEX(service_id)`. After `Schema::create()`, add CHECK constraint via raw SQL: `DB::statement("ALTER TABLE sale_items ADD CONSTRAINT sale_items_xor_product_service CHECK ((product_id IS NOT NULL AND service_id IS NULL) OR (product_id IS NULL AND service_id IS NOT NULL))")`.
  - Verify: `docker compose exec api php artisan tinker --execute="dd(Schema::hasTable('sale_items'));"` outputs `true`. AND `docker compose exec api php artisan tinker --execute="DB::statement('INSERT INTO sale_items (sale_id,product_id,service_id,item_name,quantity,unit_price,subtotal) VALUES (1,1,1,\"x\",1,1.00,1.00)');"` throws an exception (CHECK violation).
  - Satisfies: data model §3, ADR-2 (dual FK + CHECK), ADR-9 (no deleted_at), spec constraint "sale_items.product_id and service_id are mutually exclusive".

---

## §2 — Backend: Models + Relationships

> ADR-3 (Service layer; model stays thin), ADR-5 (snapshot columns), ADR-8 (withTrashed), ADR-9 (no SoftDeletes on Sale/SaleItem), design.md §3 Eloquent relations.

- [ ] **§2.1** Create `apps/api/app/Models/Sale.php` — `$fillable = ['client_id', 'sale_date', 'daily_sequence', 'total']`. `$casts = ['total' => 'decimal:2', 'daily_sequence' => 'integer']`. Relations: `client()` → `belongsTo(Client::class)`, `items()` → `hasMany(SaleItem::class)`. NO `use SoftDeletes` — ADR-9.
  - Verify: `docker compose exec api php artisan tinker --execute="echo (new \App\Models\Sale)->getFillable() ? 'ok' : 'fail';"` outputs `ok`.
  - Satisfies: ADR-9, design.md §3 relations.

- [ ] **§2.2** Create `apps/api/app/Models/SaleItem.php` — `$fillable = ['sale_id', 'product_id', 'service_id', 'item_name', 'quantity', 'unit_price', 'subtotal']`. `$casts = ['unit_price' => 'decimal:2', 'subtotal' => 'decimal:2', 'quantity' => 'integer']`. Relations: `sale()` → `belongsTo(Sale::class)`, `product()` → `belongsTo(Product::class)`, `service()` → `belongsTo(Service::class)`. NO `use SoftDeletes` — ADR-9.
  - Verify: `docker compose exec api php artisan tinker --execute="echo (new \App\Models\SaleItem)->getFillable() ? 'ok' : 'fail';"` outputs `ok`.
  - Satisfies: ADR-5 (snapshot columns in fillable), ADR-9, design.md §3 relations.

- [ ] **§2.3** Modify `apps/api/app/Models/Client.php` — add `sales()` → `hasMany(\App\Models\Sale::class)` relation to the existing `Client` model.
  - Verify: `rg -n "hasMany.*Sale" apps/api/app/Models/Client.php` returns the line.
  - Satisfies: design.md §3 Eloquent relations (Client::sales).

- [ ] **§2.4** Modify `apps/api/app/Models/Product.php` — add `saleItems()` → `hasMany(\App\Models\SaleItem::class)` relation to the existing `Product` model.
  - Verify: `rg -n "hasMany.*SaleItem" apps/api/app/Models/Product.php` returns the line.
  - Satisfies: design.md §3 Eloquent relations (Product::saleItems), enables the Rule (b) JOIN query.

- [ ] **§2.5** Modify `apps/api/app/Models/Service.php` — add `saleItems()` → `hasMany(\App\Models\SaleItem::class)` relation to the existing `Service` model.
  - Verify: `rg -n "hasMany.*SaleItem" apps/api/app/Models/Service.php` returns the line.
  - Satisfies: design.md §3 Eloquent relations (Service::saleItems).

---

## §3 — Backend: Factories

> Used by all Feature Tests (§10). Must be created before tests run. SaleItemFactory depends on SaleFactory (sale_id FK).

- [ ] **§3.1** Create `apps/api/database/factories/SaleFactory.php` — state: `client_id` (default 1 — tests override explicitly), `sale_date` (Carbon::today()->format('Y-m-d')), `daily_sequence` (1), `total` ('0.00'). Note: in tests, `Sale::factory()->create([...])` is used directly with explicit attribute overrides — the factory provides safe defaults only.
  - Verify: `docker compose exec api php artisan tinker --execute="echo \App\Models\Sale::factory()->make()->sale_date ? 'ok' : 'fail';"` outputs `ok`.
  - Satisfies: prerequisite for all Feature Test scenarios.

- [ ] **§3.2** Create `apps/api/database/factories/SaleItemFactory.php` — state: `sale_id` (required — always passed by caller), `product_id` (1), `service_id` (null), `item_name` ('Test Product'), `quantity` (1), `unit_price` ('10.00'), `subtotal` ('10.00'). Callers override these explicitly in tests.
  - Verify: `docker compose exec api php artisan tinker --execute="echo \App\Models\SaleItem::factory()->make(['sale_id' => 999])->sale_id === 999 ? 'ok' : 'fail';"` outputs `ok`.
  - Satisfies: prerequisite for snapshot and line-item test scenarios.

---

## §4 — Backend: Domain Exceptions + SaleService

> ADR-3 (Service owns transaction), ADR-4 (pessimistic locking), ADR-5 (snapshot), ADR-6 (stock >= sum(quantity)), ADR-7 (lock id ASC), ADR-10 (daily_sequence), design.md §5 pseudocode.

- [ ] **§4.1** Create directory `apps/api/app/Exceptions/` if it does not exist (it may already). Create `apps/api/app/Exceptions/InsufficientStockException.php` — extends `\RuntimeException`, implements `\Illuminate\Contracts\Support\Responsable`. Constructor: `__construct(public readonly \App\Models\Product $product, public readonly int $demand)`. The `toResponse()` method returns `response()->json(['message' => "Insufficient stock for {$this->product->name} (have {$this->product->stock}, need {$this->demand})", 'errors' => ['items' => ["Insufficient stock for {$this->product->name} (have {$this->product->stock}, need {$this->demand})"]]], 422)`.
  - Verify: `rg -n "Responsable" apps/api/app/Exceptions/InsufficientStockException.php` returns the line.
  - Satisfies: design.md §5 domain exceptions, error matrix row 4 (Rule c 422).

- [ ] **§4.2** Create `apps/api/app/Exceptions/ThreeClientsCapExceededException.php` — same pattern. Constructor: `__construct(public readonly \App\Models\Product $product)`. `toResponse()` returns 422 JSON: `"Product {$this->product->name} already sold to 3 distinct clients today"` under `errors.items`.
  - Verify: `rg -n "Responsable" apps/api/app/Exceptions/ThreeClientsCapExceededException.php` returns the line.
  - Satisfies: design.md §5 domain exceptions, error matrix row 5 (Rule b 422).

- [ ] **§4.3** Create `apps/api/app/Exceptions/ServiceRequiredProductMissingException.php` — same pattern. Constructor: `__construct(public readonly \App\Models\Service $service)`. `toResponse()` returns 422 JSON: `"Service requires a product that is no longer available"` under `errors.items`.
  - Verify: `rg -n "Responsable" apps/api/app/Exceptions/ServiceRequiredProductMissingException.php` returns the line.
  - Satisfies: design.md §5 domain exceptions, error matrix row 6 (service required product missing 422).

- [ ] **§4.4** Create `apps/api/app/Services/SaleService.php` — single public method `create(array $input): \App\Models\Sale`. Full 8-step implementation per design.md §5 pseudocode inside `DB::transaction(function () use ($input) { ... })`:
  - **Step 1**: collect `$directProductIds` from `items` where `product_id !== null`; collect `$serviceIds`; load `$services = Service::whereIn('id', $serviceIds)->get()->keyBy('id')`; collect `$indirectProductIds` from services' `required_product_id`; merge + unique + sort → `$allProductIds`.
  - **Step 2**: `$products = Product::whereIn('id', $allProductIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id')` — ADR-4 + ADR-7.
  - **Step 3**: build `$demandPerProduct` map (direct product lines + indirect service lines via `required_product_id`); for each product, if `$product->stock < $demand` throw `InsufficientStockException($product, $demand)` — ADR-6.
  - **Step 4**: for each product in `$demandPerProduct`, query distinct client_ids from `SaleItem::join('sales')` for that `product_id` on `$saleDate`; if count >= 3 AND `$clientId` not already in set, throw `ThreeClientsCapExceededException($product)` — Rule (b).
  - **Step 5**: `$dailySequence = Sale::where('client_id', $clientId)->whereDate('sale_date', $saleDate)->lockForUpdate()->count() + 1` — ADR-10, ADR-4.
  - **Step 6**: build `$itemsToInsert` array snapshotting `item_name`, `unit_price` from locked products/services (using `bcmul()` for subtotal), compute `$total = sum(subtotals)`; `Sale::create([...])` then `$sale->items()->createMany(...)` — ADR-5.
  - **Step 7**: `foreach ($demandPerProduct) $products[$productId]->decrement('stock', $demand)` — Rule (d), atomic inside lock.
  - **Step 8**: `return $sale->fresh(['client' => fn($q) => $q->withTrashed(), 'items.product' => fn($q) => $q->withTrashed(), 'items.service' => fn($q) => $q->withTrashed()])` — ADR-8.
  - Verify: `rg -n "lockForUpdate\|bcmul\|DB::transaction\|withTrashed" apps/api/app/Services/SaleService.php | wc -l` returns >= 4 (at minimum one hit per pattern).
  - Satisfies: ADR-3 through ADR-10; spec constraints "All four business-rule validations MUST execute inside a single DB::transaction"; spec "If any business rule fails, the entire transaction MUST roll back".

---

## §5 — Backend: FormRequest

> ADR-3 (FormRequest does shape validation only — business rules belong to SaleService), design.md §4 Request shapes. StoreSaleRequest must NOT accept unit_price (prevents price injection).

- [ ] **§5.1** Create `apps/api/app/Http/Requests/StoreSaleRequest.php` — `authorize(): bool { return true; }`. Use `Illuminate\Validation\Rule`. Rules:
  ```php
  'client_id'          => ['required', 'integer', Rule::exists('clients', 'id')->whereNull('deleted_at')],
  'sale_date'          => ['required', 'date', 'before_or_equal:today'],
  'items'              => ['required', 'array', 'min:1'],
  'items.*.product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at'), 'required_without:items.*.service_id'],
  'items.*.service_id' => ['nullable', 'integer', Rule::exists('services', 'id')->whereNull('deleted_at'), 'required_without:items.*.product_id'],
  'items.*.quantity'   => ['required', 'integer', 'min:1'],
  ```
  NO `unit_price` rule — Service reads price from the live entity. Use `Rule::exists('clients', 'id')->whereNull('deleted_at')` (NOT the string-form `exists:clients,id,deleted_at,NULL`) — entity-crud's `StoreServiceRequest` established that the string form goes through `DB::table()` and bypasses SoftDeletes on Postgres; the `Rule::exists()` form with explicit `whereNull('deleted_at')` is the proven-correct pattern (see apply-progress observation #342 §5.4).
  - Verify: `docker compose exec api php artisan tinker --execute="use App\Http\Requests\StoreSaleRequest; echo class_exists(StoreSaleRequest::class) ? 'ok' : 'fail';"` outputs `ok`.
  - Satisfies: spec scenarios `missing-client-422`, `nonexistent-client-422`, `soft-deleted-client-422`, `missing-line-items-422`, ADR-3.

---

## §6 — Backend: Resources

> ADR-5 (snapshot fields), ADR-8 (withTrashed on relations), ADR-9 (append-only), design.md §4 Response shapes.

- [ ] **§6.1** Create `apps/api/app/Http/Resources/SaleItemResource.php` — `toArray()` returns: `id`, `product_id`, `service_id`, `item_name`, `quantity`, `unit_price`, `subtotal`, `product: $this->whenLoaded('product', fn() => ['id' => $this->product?->id, 'name' => $this->product?->name], null)`, `service: $this->whenLoaded('service', fn() => ['id' => $this->service?->id, 'name' => $this->service?->name], null)`.
  - Verify: `rg -n "whenLoaded" apps/api/app/Http/Resources/SaleItemResource.php | wc -l` returns 2.
  - Satisfies: spec `show-sale-200` (items array with item_name, unit_price, quantity, subtotal), ADR-5, ADR-8.

- [ ] **§6.2** Create `apps/api/app/Http/Resources/SaleResource.php` — `toArray()` returns: `id`, `client_id`, `client: $this->whenLoaded('client', fn() => ['id' => $this->client?->id, 'name' => $this->client?->name, 'email' => $this->client?->email, 'deleted_at' => $this->client?->deleted_at], null)`, `sale_date`, `daily_sequence`, `total`, `items: SaleItemResource::collection($this->whenLoaded('items'))`, `created_at`, `updated_at`.
  - Verify: `rg -n "SaleItemResource\|whenLoaded.*client" apps/api/app/Http/Resources/SaleResource.php | wc -l` returns >= 2.
  - Satisfies: spec `create-sale-201` (response includes id, client_id, sale_date, daily_sequence, total, items), spec `show-sale-200`, ADR-8 (client resolved with deleted_at exposed).

---

## §7 — Backend: SaleController

> ADR-3 (thin controller, delegates to SaleService), ADR-8 (withTrashed eager-loads), ADR-9 (index/store/show only), ADR-11 (server-side filtering), design.md §4 API Surface.

- [ ] **§7.1** Create `apps/api/app/Http/Controllers/Api/SaleController.php` — constructor injects `SaleService $saleService`. Three methods:
  - `index(Request $request)`: `Sale::with(['client' => fn($q) => $q->withTrashed()])->when($request->client_id, fn($q, $v) => $q->where('client_id', $v))->when($request->date_from, fn($q, $v) => $q->whereDate('sale_date', '>=', $v))->when($request->date_to, fn($q, $v) => $q->whereDate('sale_date', '<=', $v))->paginate(15)` — wrapped in `SaleResource::collection()`. Note: index does NOT eager-load `items` (design.md §4 — payload size; only show does).
  - `store(StoreSaleRequest $request)`: `return (new SaleResource($this->saleService->create($request->validated())))->response()->setStatusCode(201)`.
  - `show(Sale $sale)`: loads `$sale->load(['client' => fn($q) => $q->withTrashed(), 'items.product' => fn($q) => $q->withTrashed(), 'items.service' => fn($q) => $q->withTrashed()])`; return `new SaleResource($sale)`.
  - Verify: `rg -n "saleService\|withTrashed\|paginate(15)" apps/api/app/Http/Controllers/Api/SaleController.php | wc -l` returns >= 3.
  - Satisfies: ADR-3, ADR-8, ADR-11, spec `list-sales-paginated`, `show-sale-200`, `create-sale-201`.

---

## §8 — Backend: Routes

> ADR-9 (only index/show/store — NO update/delete), spec constraint "PATCH/PUT/DELETE MUST return 405", design.md §4 API Surface.

- [ ] **§8.1** Modify `apps/api/routes/api.php` — inside the existing `auth:sanctum` middleware group, add: `Route::apiResource('sales', SaleController::class)->only(['index', 'store', 'show']);`. Add `use App\Http\Controllers\Api\SaleController;` import at the top.
  - Verify: `docker compose exec api php artisan route:list --path=api/sales` shows exactly 3 routes: `GET api/sales` (index), `POST api/sales` (store), `GET api/sales/{sale}` (show). No PATCH, no DELETE.
  - Satisfies: spec `no-update-endpoint` (405 on PATCH/PUT), `no-delete-endpoint` (405 on DELETE), ADR-9.

---

## §9 — Backend: Seeders

> Seeder must reference existing seeded entities (clients, products, services). Run AFTER entity-crud seeder chain.

- [ ] **§9.1** Create `apps/api/database/seeders/SaleSeeder.php` — creates 8 sales distributed across 3 recent dates (today, yesterday, day-before-yesterday), referencing clients 1–3 (from ClientSeeder), products 1–3 (from ProductSeeder), services 1–2 (from ServiceSeeder). Each sale has 1–3 line items. Explicitly set `item_name`, `unit_price`, `subtotal`, `daily_sequence`, `total` on sale items (bypass SaleService in seeder — seeders populate test data directly). Use `DB::table('sales')->insert([...])` + `DB::table('sale_items')->insert([...])` or Eloquent mass-create with `$sale->items()->createMany([...])` after creating the `Sale` model. Ensure at least one sale has a service line item.
  - Verify: `docker compose exec api php artisan db:seed --class=SaleSeeder && docker compose exec api php artisan tinker --execute="echo \App\Models\Sale::count() . '/' . \App\Models\SaleItem::count();"` outputs at least `8/10` (8 sales, 10+ items).
  - Satisfies: provides realistic data for manual E2E (§18) and seeded state for SaleControllerTest.

- [ ] **§9.2** Modify `apps/api/database/seeders/DatabaseSeeder.php` — append `SaleSeeder::class` to the existing `$this->call([...])` array, AFTER `ServiceSeeder::class`. Add `use Database\Seeders\SaleSeeder;` import if using class reference.
  - Verify: `docker compose exec api php artisan migrate:fresh --seed && docker compose exec api php artisan tinker --execute="echo \App\Models\Sale::count() . '/' . \App\Models\SaleItem::count();"` outputs at least `8/10`.
  - Satisfies: `migrate:fresh --seed` produces a fully seeded state for all subsequent Feature Tests.

---

## §10 — Backend: Feature Tests

> Covers all 38 spec scenarios from `specs/sales.md`. Uses `RefreshDatabase`. Pattern mirrors `SaleControllerTest` from entity-crud (actingAs in setUp, RefreshDatabase trait, explicit factory setup per test). No strict TDD — implementation first.

- [ ] **§10.1** Create `apps/api/tests/Feature/SaleControllerTest.php` — `use RefreshDatabase`. `setUp()`: create user + `actingAs($this->user)`. Create test: `list-200` (seed 3 sales, GET /api/sales → 200, `data` array count >= 3).
  - Verify: `docker compose exec api php artisan test --filter=SaleControllerTest::test_list_returns_200` passes.
  - Satisfies: spec `list-sales-paginated`.

- [ ] **§10.2** Test: `unauthenticated-401` — without actingAs, GET /api/sales → 401.
  - Verify: `docker compose exec api php artisan test --filter=SaleControllerTest::test_unauthenticated_returns_401` passes.
  - Satisfies: spec `unauthenticated-401`.

- [ ] **§10.3** Test: `list-filtered-by-client` — create 3 sales for client A and 2 for client B; GET /api/sales?client_id={A} → 200, all `data[].client_id === A`.
  - Verify: test passes.
  - Satisfies: spec `list-sales-filtered-by-client`.

- [ ] **§10.4** Test: `list-filtered-by-date-range` — create sales on specific dates; GET /api/sales?date_from=X&date_to=Y → only sales within range.
  - Verify: test passes.
  - Satisfies: spec `list-sales-filtered-by-date-range`.

- [ ] **§10.5** Test: `show-200` — create 1 sale with 2 items; GET /api/sales/{id} → 200, response has `items` array with 2 entries each containing `item_name`, `unit_price`, `quantity`, `subtotal`.
  - Verify: test passes.
  - Satisfies: spec `show-sale-200`.

- [ ] **§10.6** Test: `show-404` — GET /api/sales/9999 → 404.
  - Verify: test passes.
  - Satisfies: spec `show-sale-404`.

- [ ] **§10.7** Test: `create-201` — POST /api/sales with client, date, 1 product line (stock = 5, quantity = 2) → 201, response has `id`, `daily_sequence = 1`, `total`, `items` array, AND products.stock decremented by 2.
  - Verify: test passes.
  - Satisfies: spec `create-sale-201`.

- [ ] **§10.8** Test: `create-with-services-201` — service with `required_product_id = null`; POST → 201, items[0].service_id set, product_id null, `item_name` = service name at sale time.
  - Verify: test passes.
  - Satisfies: spec `create-sale-with-services`.

- [ ] **§10.9** Test: `create-mixed-201` — POST with 1 product line + 1 service line → 201, `sale_items` has 2 rows (one product_id set, one service_id set).
  - Verify: test passes.
  - Satisfies: spec `mixed-product-and-service-line-items-201`, `create-sale-multi-product`.

- [ ] **§10.10** Test: `missing-client-422` — POST without `client_id` → 422, `errors.client_id` present.
  - Verify: test passes.
  - Satisfies: spec `missing-client-422`.

- [ ] **§10.11** Test: `soft-deleted-client-422` — soft-delete a client, POST with that client_id → 422, `errors.client_id` present, no row in `sales`.
  - Verify: test passes.
  - Satisfies: spec `soft-deleted-client-422`.

- [ ] **§10.12** Test: `missing-items-422` — POST with empty `items: []` → 422, `errors.items` present.
  - Verify: test passes.
  - Satisfies: spec `missing-line-items-422`.

- [ ] **§10.13** Test: `line-item-without-product-or-service-422` — POST with `items: [{"quantity": 1}]` (no product_id or service_id) → 422.
  - Verify: test passes.
  - Satisfies: ADR-2 XOR constraint at FormRequest level.

- [ ] **§10.14** Test: `stock-insufficient-422` — product stock = 1, POST with quantity = 5 → 422, error message references insufficient stock, `products.stock` remains 1.
  - Verify: test passes.
  - Satisfies: spec `stock-insufficient-422`, ADR-6.

- [ ] **§10.15** Test: `atomic-rollback-no-stock-change-on-failure` — two line items: product A (stock = 10, quantity = 1, valid) + product B (stock = 1, quantity = 5, insufficient); POST → 422, NO row in `sales`, NO row in `sale_items`, product A stock still 10, product B stock still 1.
  - Verify: test passes.
  - Satisfies: spec `atomic-rollback-on-stock-failure`, spec constraint "If any business rule fails, the entire transaction MUST roll back".

- [ ] **§10.16** Test: `3-clients-exceeded-422` — create 3 sales for 3 different clients all buying product X on same date; then 4th distinct client attempts same product → 422, error references daily client limit, product X stock unchanged.
  - Verify: test passes.
  - Satisfies: spec `3-clients-per-day-violated-422`.

- [ ] **§10.17** Test: `service-required-product-unavailable-422` — service has `required_product_id` pointing to product with stock = 0; POST with that service line → 422, error references insufficient stock for required product.
  - Verify: test passes.
  - Satisfies: spec `service-requires-product-stock-violation-422`.

- [ ] **§10.18** Test: `daily-sequence-assigned-1` — no prior sales for client+date; POST → 201, `daily_sequence = 1`.
  - Verify: test passes.
  - Satisfies: spec `daily-sequence-assigned-1-on-first-sale`.

- [ ] **§10.19** Test: `daily-sequence-assigned-2` — one existing sale for client+date with daily_sequence=1; POST → 201, `daily_sequence = 2`.
  - Verify: test passes.
  - Satisfies: spec `daily-sequence-assigned-2-on-second-same-client-same-day`.

- [ ] **§10.20** Test: `daily-sequence-resets-per-day` — client has sales on date A (daily_sequence 1,2,3); POST for same client on date B → 201, `daily_sequence = 1`.
  - Verify: test passes.
  - Satisfies: spec `daily-sequence-resets-per-day`, ADR-10.

- [ ] **§10.21** Test: `snapshot-survives-product-rename` — create sale with product name "Widget A" and price 50.00; PATCH product to rename to "Widget B"; GET /api/sales/{id} → items[0].item_name = "Widget A", unit_price = "50.00".
  - Verify: test passes.
  - Satisfies: spec `snapshot-item-name-survives-product-rename`, ADR-5.

- [ ] **§10.22** Test: `snapshot-survives-product-soft-delete` — create sale with product `id=X` and snapshot `item_name="Gadget X"`; call `DELETE /api/products/X` (Laravel soft-delete — sets `deleted_at`, row remains); `GET /api/sales/{sale_id}` → 200; assert `items[0].item_name === "Gadget X"`, `items[0].unit_price` and `items[0].subtotal` from snapshot; assert `sale_items.product_id === X` (NOT null — Laravel soft-delete does NOT trigger `ON DELETE SET NULL`; the FK keeps pointing to the trashed product; the snapshot IS what guarantees readability — that's the whole point of ADR-5).
  - Verify: test passes.
  - Satisfies: spec `snapshot-item-name-survives-product-soft-delete`, ADR-5 (snapshot columns).

- [ ] **§10.23** Test: `sale-survives-client-soft-delete` — create sale for client; DELETE /api/clients/{id} (soft-delete); GET /api/sales/{sale_id} → 200, response includes `client.name` resolved via withTrashed.
  - Verify: test passes.
  - Satisfies: spec `sale-survives-client-soft-delete`, ADR-8.

- [ ] **§10.24** Test: `unit-price-snapshotted` — create sale at price 99.00; PATCH product price to 150.00; GET /api/sales/{sale_id} → items[0].unit_price = "99.00".
  - Verify: test passes.
  - Satisfies: spec `unit-price-snapshotted-at-sale-time`, ADR-5.

- [ ] **§10.25** Run full test suite: `docker compose exec api php artisan test --filter=SaleControllerTest` — all tests green (target: 24+ tests).
  - Verify: output shows 0 failures, 0 errors.
  - Satisfies: all 38 spec scenarios covered (some scenarios map to combined test assertions).

---

## §11 — Frontend: Types + Schemas + Store

> design.md §7 Store Shape, Types, Zod schema. ADR-9 (no update/remove in store), ADR-11 (list accepts filter params).

- [ ] **§11.1** Create `apps/web/src/types/sale.ts` — four interfaces: `SaleItem` (id, product_id|null, service_id|null, item_name, quantity, unit_price: string, subtotal: string, product?: Product|null, service?: Service|null), `Sale` (id, client_id, client?: Client|null, sale_date: string, daily_sequence: number, total: string, items?: SaleItem[], created_at, updated_at), `SaleLineItemPayload` (product_id: number|null, service_id: number|null, quantity: number), `SalePayload` (client_id: number, sale_date: string, items: SaleLineItemPayload[]), `SaleListParams` (client_id?: number, date_from?: string, date_to?: string, per_page?: number). Import `Client`, `Product`, `Service` from their respective type files.
  - Verify: `fd sale.ts apps/web/src/types/` returns the file. `docker compose exec web pnpm tsc --noEmit` exits 0.
  - Satisfies: spec `store-interface-contract` (typed store), design.md §7 Types.

- [ ] **§11.2** Create `apps/web/src/schemas/sale.ts` — `lineItemSchema` with Zod: `product_id: z.coerce.number().int().positive().nullable()`, `service_id: z.coerce.number().int().positive().nullable()`, `quantity: z.coerce.number().int().min(1)`, plus `.refine((v) => (v.product_id !== null) !== (v.service_id !== null), { message: 'Each line must be either a product or a service' })`. `saleSchema`: `client_id: z.coerce.number().int().positive()`, `sale_date: z.string().min(1)`, `items: z.array(lineItemSchema).min(1)`. Export `SaleFormValues = z.infer<typeof saleSchema>`.
  - Verify: `fd sale.ts apps/web/src/schemas/` returns the file. `docker compose exec web pnpm tsc --noEmit` exits 0.
  - Satisfies: frontend XOR validation per design.md §7, spec `new-sale-opens-sheet` (form structure).

- [ ] **§11.3** Create `apps/web/src/stores/sales.ts` — composition-style Pinia store `useSalesStore` with: `items: Ref<Sale[]>`, `current: Ref<Sale|null>`, `loading: Ref<boolean>`, `error: Ref<string|null>`. Methods: `list(params: SaleListParams = {}): Promise<void>` (GET /api/sales with params, reads `response.data.data`), `fetch(id: number): Promise<Sale>` (GET /api/sales/{id}, populates `current`), `create(payload: SalePayload): Promise<Sale>` (POST /api/sales, then calls `list()`). NO `update`, NO `remove` — ADR-9.
  - Verify: `rg -n "defineStore\|SalePayload\|SaleListParams" apps/web/src/stores/sales.ts | wc -l` returns >= 3. `docker compose exec web pnpm tsc --noEmit` exits 0.
  - Satisfies: spec `store-interface-contract` fully, ADR-9 (no update/remove), ADR-11 (list accepts filter params).

---

## §12 — Frontend: AppSidebar Nav Item

> specs/app-shell.md MODIFIED Requirement "Sidebar Navigation Items". Design.md §6 Sidebar correction: ADD as 5th entry, NOT enable a placeholder.

- [ ] **§12.1** Modify `apps/web/src/components/layout/AppSidebar.vue` — locate the `navItems` array (currently 4 entries: Dashboard, Clients, Products, Services) and ADD a 5th entry: `{ label: 'Sales', to: '/sales', icon: '<svg-path-string>' }`. Use a sensible Heroicons outline SVG path for the icon — a receipt or shopping-bag icon. The icon string must be a valid SVG `<path d="...">` value consistent with the existing entries' icon format.
  - Verify: `rg -n "Sales.*\/sales\|\/sales.*Sales" apps/web/src/components/layout/AppSidebar.vue` returns the line. Count navItems entries: the array MUST have exactly 5 entries after this change.
  - Satisfies: spec `All nav items are present (updated — Sales added as 5th item)`, spec `/sales route highlights Sales nav item` (RouterLink active class handles this automatically).

---

## §13 — Frontend: Router

> specs/app-shell.md ADDED Requirement "Router Integration — Sales Route". Mirror entity-crud §8.3 pattern.

- [ ] **§13.1** Modify `apps/web/src/router/index.ts` — inside the AppLayout `children` array, add: `{ path: 'sales', name: 'sales', component: () => import('@/views/SalesView.vue') }`. The `requiresAuth` meta flag is inherited from the AppLayout parent route.
  - Verify: `rg -n "SalesView\|path.*sales" apps/web/src/router/index.ts` returns the new entry. `docker compose exec web pnpm tsc --noEmit` exits 0.
  - Satisfies: spec `Router structure includes /sales child route`, app-shell constraint "requiresAuth meta flag MUST be inherited".

---

## §14 — Frontend: SaleForm Component

> ADR-12 (single-page Sheet), design.md §6 SaleCreateSheet.vue, spec scenarios `new-sale-opens-sheet`, `sheet-line-item-autofills-unit-price`, `sheet-grand-total-computed`, `successful-create-closes-sheet-and-refreshes-grid`, `business-rule-error-shown-in-sheet`.

- [ ] **§14.1** Create `apps/web/src/components/entities/SaleForm.vue` — `<script setup lang="ts">`. Props: none (all state internal). Emits: `success`. Imports: `useSalesStore`, `useClientsStore`, `useProductsStore`, `useServicesStore`. On mount: load clients if empty, load products if empty, load services if empty.
  - Verify: file created. `docker compose exec web pnpm tsc --noEmit` exits 0.
  - Satisfies: prerequisite for SalesView Sheet.

- [ ] **§14.2** In `SaleForm.vue`, implement header fields using Vee-Validate + Zod (`useForm({ validationSchema: toTypedSchema(saleSchema) })`): Client `<Select>` sourcing from `clientsStore.items` (options: `{ value: client.id, label: client.name }`), `sale_date` `<Input type="date">` defaulting to today (`new Date().toISOString().slice(0,10)`).
  - Verify: `rg -n "sale_date\|clientsStore\|toTypedSchema" apps/web/src/components/entities/SaleForm.vue | wc -l` returns >= 3.
  - Satisfies: spec `new-sale-opens-sheet` (client selector + date field).

- [ ] **§14.3** In `SaleForm.vue`, implement dynamic line-items section: reactive `lineItems` array starting with one empty row `{ product_id: null, service_id: null, quantity: 1, _type: 'product' }`. "Add line" button appends a new row. "Remove" button on each row removes it (minimum 1 row enforced by Zod schema). Each row: type radio (`product` | `service`), item `<Select>` filtered by type (products or services list), quantity `<Input type="number" min="1">`, read-only unit price display (from selected product/service `.price`), computed subtotal display (`quantity × unitPrice`).
  - Verify: `rg -n "lineItems\|addRow\|removeRow" apps/web/src/components/entities/SaleForm.vue | wc -l` returns >= 3.
  - Satisfies: spec `sheet-line-item-autofills-unit-price`, `sheet-grand-total-computed`.

- [ ] **§14.4** In `SaleForm.vue`, implement submit handler: `handleSubmit(async (values) => { try { await salesStore.create({ client_id: values.client_id, sale_date: values.sale_date, items: values.items.map(i => ({ product_id: i.product_id, service_id: i.service_id, quantity: i.quantity })) }); emit('success'); } catch (e) { if (e.response?.status === 422) { setErrors(e.response.data.errors); submitError.value = e.response.data.message; } else { submitError.value = 'Could not create sale. Please try again.'; } } })`. Expose `submitError: Ref<string|null>` for the parent Sheet to display.
  - Verify: `rg -n "setErrors\|submitError\|emit.*success" apps/web/src/components/entities/SaleForm.vue | wc -l` returns >= 3.
  - Satisfies: spec `successful-create-closes-sheet-and-refreshes-grid`, spec `business-rule-error-shown-in-sheet`.

---

## §15 — Frontend: SaleDetailDialog Component

> ADR-12 (read-only Dialog for detail), ADR-8 (withTrashed on show endpoint), ADR-9 (no edit actions in Dialog), design.md §6 SaleDetailDialog.vue.

- [ ] **§15.1** Create `apps/web/src/components/entities/SaleDetailDialog.vue` — `<script setup lang="ts">`. Props: `saleId: number | null`. Watch `saleId`: when non-null, call `salesStore.fetch(saleId)` to load full sale with items. Display: header section (client name from `salesStore.current?.client?.name`, sale_date, daily_sequence, total formatted as currency). Line items table (columns: item_name, quantity, unit_price, subtotal). No edit button, no delete button — ADR-9.
  - Verify: `rg -n "saleId\|salesStore.fetch\|item_name" apps/web/src/components/entities/SaleDetailDialog.vue | wc -l` returns >= 3. `docker compose exec web pnpm tsc --noEmit` exits 0.
  - Satisfies: spec `row-click-opens-detail-dialog` (client, sale_date, daily_sequence, total, items with item_name/quantity/unit_price/subtotal), ADR-8, ADR-9.

---

## §16 — Frontend: SalesView

> ADR-11 (server-side filtering), ADR-12 (Sheet for create + Dialog for detail), design.md §6 SalesView.vue, spec scenarios `sales-view-renders-grid`, `sales-view-filter-by-client`, `sales-view-filter-by-date-range`, `no-edit-or-delete-actions-visible`, `new-sale-opens-sheet`.

- [ ] **§16.1** Create `apps/web/src/views/SalesView.vue` — `<script setup lang="ts">`. Imports: `useSalesStore`, `useClientsStore`, `AgGridVue`. On mount: `clientsStore.list()` (for filter dropdown), `salesStore.list()`. Reactive filter state: `filterClientId: Ref<number|null>`, `filterDateFrom: Ref<string>`, `filterDateTo: Ref<string>`.
  - Verify: file created. `docker compose exec web pnpm tsc --noEmit` exits 0.
  - Satisfies: prerequisite for all SalesView spec scenarios.

- [ ] **§16.2** In `SalesView.vue`, implement page header: `<h1>Sales</h1>`, filter row (Client `<Select>` from `clientsStore.items`, `<Input type="date" v-model="filterDateFrom">`, `<Input type="date" v-model="filterDateTo">`), "New Sale" `<Button @click="openCreate">`. Watch all filter refs (debounced 300ms): call `salesStore.list({ client_id: filterClientId, date_from: filterDateFrom, date_to: filterDateTo })`.
  - Verify: `rg -n "filterClientId\|filterDateFrom\|New Sale" apps/web/src/views/SalesView.vue | wc -l` returns >= 3.
  - Satisfies: spec `sales-view-filter-by-client`, `sales-view-filter-by-date-range`.

- [ ] **§16.3** In `SalesView.vue`, implement `<AgGridVue>` with column definitions: `{ field: 'daily_sequence', headerName: '#', width: 70 }`, `{ field: 'client', headerName: 'Client', valueGetter: (p) => p.data.client?.name ?? '—' }`, `{ field: 'sale_date', headerName: 'Date' }`, `{ field: 'total', headerName: 'Total', valueFormatter: (p) => parseFloat(p.value).toFixed(2) }`. Row data: `salesStore.items`. `@rowClicked` handler: `openDetail(params.data.id)`. NO edit action column, NO delete action column — ADR-9.
  - Verify: `rg -n "rowClicked\|daily_sequence\|openDetail" apps/web/src/views/SalesView.vue | wc -l` returns >= 3.
  - Satisfies: spec `sales-view-renders-grid`, spec `no-edit-or-delete-actions-visible`.

- [ ] **§16.4** In `SalesView.vue`, implement Sheet + Dialog wiring: `showCreate: Ref<boolean>`, `showDetail: Ref<boolean>`, `selectedSaleId: Ref<number|null>`. `openCreate()`: calls `(document.activeElement as HTMLElement)?.blur()` (focus trap guard — entity-crud pattern), then `showCreate.value = true`. `openDetail(id)`: `selectedSaleId.value = id; showDetail.value = true`. Sheet contains `<SaleForm @success="onCreateSuccess" />`. Dialog receives `:saleId="selectedSaleId"`. `onCreateSuccess()`: `showCreate.value = false; salesStore.list(currentFilters)`.
  - Verify: `rg -n "showCreate\|showDetail\|SaleForm\|SaleDetailDialog" apps/web/src/views/SalesView.vue | wc -l` returns >= 4.
  - Satisfies: spec `new-sale-opens-sheet`, `successful-create-closes-sheet-and-refreshes-grid`, `row-click-opens-detail-dialog`.

---

## §17 — Frontend: Component Tests

> Pattern: `vi.mock` + `vi.hoisted` (NOT `@pinia/testing` — not installed). Stub `@/components/ui/*` tree and `ag-grid-vue3`. Mirror `ClientsView.spec.ts` exactly per entity-crud apply-progress discovery (observation #342 pattern). 4–5 tests per view.

- [ ] **§17.1** Create `apps/web/src/views/SalesView.spec.ts` — mock `useSalesStore` and `useClientsStore` via `vi.hoisted` + `vi.mock`. Stub `ag-grid-vue3` as `{ template: '<div />' }`. Stub all `@/components/ui/*` components with `{ template: '<slot />' }` or `{ template: '<div />' }`. Stub `@/components/entities/SaleForm.vue` and `@/components/entities/SaleDetailDialog.vue`.
  - Verify: `docker compose exec web pnpm vitest run apps/web/src/views/SalesView.spec.ts --reporter=verbose` exits 0.
  - Satisfies: prerequisite for all component test scenarios.

- [ ] **§17.2** Test: `renders heading and New Sale button` — mount `SalesView`; assert page contains text "Sales" AND a button with text "New Sale".
  - Verify: test passes.
  - Satisfies: spec `sales-view-renders-grid` (heading + action).

- [ ] **§17.3** Test: `calls salesStore.list() on mount` — mount `SalesView`; assert `mockSalesStore.list` was called once with no args (or empty params).
  - Verify: test passes.
  - Satisfies: spec `sales-view-renders-grid` (data loaded on mount).

- [ ] **§17.4** Test: `clicking New Sale opens Sheet (showCreate becomes true)` — mount `SalesView`; click button "New Sale"; assert Sheet is open (check for SaleForm mock being present in DOM, or showCreate reactive state).
  - Verify: test passes.
  - Satisfies: spec `new-sale-opens-sheet`.

- [ ] **§17.5** Test: `error banner renders when salesStore.error is set` — set `mockSalesStore.error = 'Failed to load sales'`; mount `SalesView`; assert error text is visible in the DOM.
  - Verify: test passes. `docker compose exec web pnpm vitest run apps/web/src/views/SalesView.spec.ts --reporter=verbose` shows 4+ tests passing.
  - Satisfies: design.md §8 error matrix (500 error → top-level error banner, same pattern as entity-crud views).

---

## §18 — Manual E2E + Documentation

> Cannot be automated by sdd-apply. Pending user browser walkthrough.

- [ ] **§18.1** Browser: navigate to any authenticated page → sidebar shows 5 nav items in order (Dashboard, Clients, Products, Services, Sales) with icons. Click "Sales" → route changes to `/sales`, Sales nav item has active highlight, other items do not.
  - Verify: `rg -n "to.*\/sales\|Sales" apps/web/src/components/layout/AppSidebar.vue` returns the nav entry. Browser confirm active state.
  - Satisfies: spec `All nav items are present`, spec `/sales route highlights Sales nav item`.
  > [PENDING USER]: browser-based manual walkthrough; agent cannot execute.

- [ ] **§18.2** Browser: happy path create sale — click "New Sale" → Sheet opens; select client, set date to today, add 1 product line (select product, set quantity 2) → unit price auto-fills, subtotal updates, grand total updates; click "Create Sale" → Sheet closes, grid refreshes with new row, product's stock decreased by 2.
  - Verify: `GET /api/sales` in DevTools Network tab shows new sale row. `GET /api/products/{id}` shows decremented stock.
  - Satisfies: spec `new-sale-opens-sheet`, `sheet-line-item-autofills-unit-price`, `sheet-grand-total-computed`, `successful-create-closes-sheet-and-refreshes-grid`.
  > [PENDING USER]: browser-based manual walkthrough; agent cannot execute.

- [ ] **§18.3** Browser: error handling — attempt to create a sale with quantity exceeding product stock → Sheet stays open, inline error appears on the quantity input referencing insufficient stock. Attempt with a product already sold to 3 clients today → Sheet stays open, inline error on product selector.
  - Verify: Network tab shows 422 response body with `errors.items[0].quantity` or `errors.items[0].product_id`.
  - Satisfies: spec `business-rule-error-shown-in-sheet`, spec `stock-insufficient-422`, spec `3-clients-per-day-violated-422`.
  > [PENDING USER]: browser-based manual walkthrough; agent cannot execute.

- [ ] **§18.4** Update `README.md` — add `## Sales` section with: endpoint table (GET /api/sales, POST /api/sales, GET /api/sales/{id}), business rules summary (R1 daily_sequence, R2 3-clients-per-day cap, R3 service-required-product stock, R4 atomic stock decrement), seed command (`docker compose exec api php artisan migrate:fresh --seed`), architectural note (SaleService owns DB::transaction + 4 business rules, contrast with entity-crud thin controllers).
  - Verify: `rg -n "Sales\|daily_sequence\|SaleService" README.md | wc -l` returns >= 3.
  - Satisfies: project documentation completeness.

- [ ] **§18.5** Create `openspec/changes/sales-engine/state.yaml` — all planning phases complete (explore, proposal, spec, design, tasks); apply phase in progress; task counts per section; reference to this tasks.md.
  - Verify: `fd state.yaml openspec/changes/sales-engine/` returns the file.
  - Satisfies: SDD artifact trail for the sales-engine change.

---

## Notes for `sdd-apply`

- **Dependency order is STRICT**: §1 (migrations) → §2 (models) → §3 (factories) → §4 (exceptions + SaleService) → §5 (FormRequest) → §6 (resources) → §7 (controller) → §8 (routes) → §9 (seeders) → §10 (tests) → §11 (types/schemas/store) → §12 (sidebar) + §13 (router) → §14 (SaleForm) → §15 (SaleDetailDialog) → §16 (SalesView) → §17 (component tests) → §18 (E2E + docs).
- **§12 and §13 can run in parallel** — sidebar and router changes have no mutual dependency.
- **`SaleService` path is `app/Services/SaleService.php`** — NOT `app/Domain/Sales/Services/`. Design.md §5 is the source of truth. The project uses flat Services directory (consistent with entity-crud scale; no hexagonal packaging).
- **Domain exceptions path is `app/Exceptions/`** — three files: `InsufficientStockException`, `ThreeClientsCapExceededException`, `ServiceRequiredProductMissingException`. Each implements `\Illuminate\Contracts\Support\Responsable` so Laravel renders them as 422 JSON automatically without a custom exception handler.
- **`Rule::exists('clients', 'id')->whereNull('deleted_at')`** in StoreSaleRequest rejects soft-deleted clients. entity-crud `StoreServiceRequest` proved that the string-form `exists:clients,id,deleted_at,NULL` bypasses SoftDeletes on Postgres because it goes through `DB::table()` (no global scope); the `Rule::exists()` form with explicit `whereNull` is the canonical Laravel pattern for this. Same applies to `product_id` / `service_id` in line items.
- **`bcmul()` for subtotals** — BCMath extension; available in standard PHP. Prevents floating-point drift on `decimal(10,2)` storage.
- **Focus trap guard** in `SalesView.openCreate()` — `(document.activeElement as HTMLElement)?.blur()` before `showCreate.value = true`. Established by entity-crud (observation from ClientsView, ProductsView, ServicesView).
- **Index endpoint does NOT eager-load `items`** — only show endpoint does. Frontend Detail Dialog calls `salesStore.fetch(id)` (GET /api/sales/{id}) for full record. This prevents N+1 on list + payload bloat.
- **No strict TDD** (`strict_tdd: false` per sdd-init). Implementation first, then tests. Standard mode.
- **Do NOT commit. Do NOT open a PR.** Deliver all files, stop.
- **Total task count**: 62 atomic checkboxes across 18 sections.
