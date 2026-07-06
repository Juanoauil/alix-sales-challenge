# Exploration: sales-engine

> Generated: 2026-06-29 | Status: ready-for-proposal

---

## 1. Problem Statement

### What sales-engine MUST do

Implement a **Sales** bounded context on top of the existing Clients/Products/Services CRUD layer. A sale captures a commercial transaction: one Client, one or more Products and/or Services, a date, quantities, line totals, and a grand total.

**In scope:**
- `POST /api/sales` — create a sale with line items (products and/or services)
- `GET /api/sales` — paginated list, filterable by `client_id` and date range (`date_from`, `date_to`)
- `GET /api/sales/{id}` — read a single sale with all line items
- 4 server-side business rules enforced transactionally inside a `SaleService` class
- Frontend: `SalesView.vue` with AG Grid list + Sheet (create) + Dialog (detail) — reusing the entity-crud patterns
- Navigation: add **Sales** as the 5th nav item in `AppSidebar`
- Router: add `/sales` route as a child of `AppLayout`

**Out of scope (deferred):**
- Sale edit / PATCH / cancel / refund — sales are append-only
- Hard-delete of sales
- Multi-currency, discounts, tax, promotions
- Export to PDF/CSV
- Dashboard charts or sales analytics
- Real-time stock notifications
- Sale delete (soft or hard)

---

## 2. Current State

### What exists

| Layer | Status |
|-------|--------|
| `clients` table + model + CRUD | DONE — `id, name, email?, phone?, timestamps, deleted_at` |
| `products` table + model + CRUD | DONE — `id, name, description?, price decimal(10,2), stock unsignedInteger, timestamps, deleted_at` |
| `services` table + model + CRUD | DONE — `id, name, description?, price decimal(10,2), required_product_id? FK→products SET NULL, timestamps, deleted_at` |
| `SoftDeletes` on all 3 models | DONE — FK safety guaranteed for sales references |
| AppLayout + AppSidebar (4 nav items) | DONE — no Sales nav item |
| `/sales` route in Vue Router | MISSING |
| `Sales` nav item in AppSidebar | MISSING |
| `SalesView.vue` | MISSING |
| `useSalesStore.ts` | MISSING |
| `sales` + `sale_items` tables | MISSING |
| `Sale` + `SaleItem` models | MISSING |
| `SaleService` class | MISSING |
| `SaleController` | MISSING |
| `StoreSaleRequest` | MISSING |
| `SaleResource` + `SaleItemResource` | MISSING |
| `SaleSeeder` + `SaleFactory` + `SaleItemFactory` | MISSING |
| PHPUnit feature tests for sales | MISSING |
| Vitest component test for `SalesView` | MISSING |

### Schema insight: stock column type

`products.stock` is `unsignedInteger` (not `unsignedBigInteger`). Max value 4,294,967,295 — well within range for any sales scenario. Important for the stock-decrement rule: we need to guard against underflow (stock going negative) even though the DB column is unsigned (Postgres would simply error on negative; MySQL would wrap — but since we're on Postgres 16, unsigned integers are advisory via CHECK constraint, not enforced at the type level. Laravel's `unsignedInteger()` on Postgres creates a plain `integer` with no CHECK constraint. This means stock could theoretically go negative if we don't guard it in the Service. FLAG: the propose phase must decide whether to add `CHECK (stock >= 0)` via a raw column or rely on application-level guard only).

### Service seeder stock insight

`ServiceFactory` always sets `required_product_id = null` by default; the seeder explicitly sets it for 5 services. `ProductFactory` seeds `stock` between 0 and 100. Some products start with `stock = 0`. This is consequential for Rule (c) and (d): a service whose required product has stock = 0 would fail the availability check immediately. Seeders produce realistic edge cases.

---

## 3. Schema Design — `sales` + `sale_items` tables

### Header-detail model (recommended)

```
sales                          sale_items
─────────────────────────      ────────────────────────────────────
id           bigIncrements     id               bigIncrements
client_id    FK → clients      sale_id          FK → sales (cascade)
sale_date    date              saleable_type    string  (nullable)
daily_seq    unsignedSmallInt  saleable_id      unsignedBigInt (nullable)
total        decimal(12,2)     product_id       FK → products (nullable, SET NULL)
created_at   timestamp         service_id       FK → services (nullable, SET NULL)
updated_at   timestamp         quantity         unsignedInteger
                               unit_price       decimal(10,2)
                               subtotal         decimal(12,2)
```

**`sale_items` line-item linking strategy:** Use two nullable FKs (`product_id`, `service_id`) instead of a polymorphic `saleable_type/id` pair. See Tradeoff 1.

**Indexes:**
- `sales`: `(client_id, sale_date)` composite index — covers the daily_sequence lock query and listing filters simultaneously
- `sales`: `(sale_date)` simple index — covers date-range filters on list endpoint
- `sale_items`: `(sale_id)` — FK index (Postgres auto-creates with FK constraint)
- `sale_items`: `(product_id, sale_date via JOIN)` — the 3-clients-per-day rule queries `sale_items.product_id` joined with `sales.sale_date`; an index on `sale_items.product_id` is sufficient given the small data size of a challenge demo

**FKs and soft-delete behaviour:**
- `sale_items.product_id` → `products.id` **ON DELETE SET NULL** — preserves line-item history when a product is soft-deleted (same pattern as `services.required_product_id`)
- `sale_items.service_id` → `services.id` **ON DELETE SET NULL** — same reasoning
- `sales.client_id` → `clients.id` **ON DELETE RESTRICT** — clients with sales cannot be deleted (this is correct: you can't soft-delete a client who has historical sales without breaking the history. **FLAG for propose:** should we soft-delete the client anyway and show the sale with a "deleted client" label, or reject deletion of clients with sales? Recommend: RESTRICT at DB level + 422 at API level with a meaningful message)

**daily_seq:** stored denormalized on the `sales` row as `unsignedSmallInt`. The sequence is computed inside the transaction via `SELECT MAX(daily_seq) + 1 ... FOR UPDATE`. Storing it denormalized makes it trivially readable in the list view without a subquery.

**Migration order:** `sales` (depends on clients), then `sale_items` (depends on sales + products + services). Timestamps: `2026_06_29_230000_create_sales_table.php`, `2026_06_29_240000_create_sale_items_table.php`.

---

## 4. Business Rules — Enforcement Map

### Rule (a): `daily_sequence`

**What:** Every sale for a given client on a given calendar day gets an auto-incrementing sequential number (1, 2, 3…). Client X on day D can have sales #1 and #2; Client Y on the same day has its own #1.

**Where it lives:** `SaleService::create()` — inside the DB transaction, BEFORE inserting the sale row.

**How:**
```php
$seq = Sale::where('client_id', $clientId)
           ->whereDate('sale_date', $saleDate)
           ->lockForUpdate()  // pessimistic lock — prevents race condition
           ->max('daily_seq') ?? 0;
$seq += 1;
```
The `lockForUpdate()` serializes concurrent sales for the same client-day pair. Without the lock, two concurrent requests could read `max = 0` and both write `seq = 1`.

**Why here:** Requires reading aggregated state (MAX) and guarantees no gap in the sequence across concurrent writers. Controller cannot do this — it's not a single Eloquent call, it's a read-modify-write that MUST be atomic.

---

### Rule (b): 3-clients-per-day per product

**What:** A product cannot be sold to more than 3 distinct clients on the same calendar day. The 4th client's sale that includes this product MUST fail with a 422.

**Where it lives:** `SaleService::create()` — inside the DB transaction, per product line item, BEFORE the sale insert.

**How:**
```php
foreach ($productLineItems as $line) {
    $distinctClients = Sale::join('sale_items', 'sales.id', '=', 'sale_items.sale_id')
        ->whereDate('sales.sale_date', $saleDate)
        ->where('sale_items.product_id', $line['product_id'])
        ->where('sales.client_id', '!=', $clientId) // exclude current client
        ->distinct()
        ->count('sales.client_id');

    if ($distinctClients >= 3) {
        throw new SaleValidationException(
            "Product {$line['product_id']} has already been sold to 3 clients today."
        );
    }
}
```
**Why here:** Must count across the `sales` + `sale_items` join — not available in FormRequest scope, which only validates the input payload. The check MUST be inside the same transaction so that concurrent requests that each read "2 clients so far" can't both succeed as the 3rd and 4th.

**Lock strategy:** The `lockForUpdate()` on the sequence query (Rule a) also locks the sales rows for the same client-day. For Rule (b), we need to also lock the product's rows to prevent two concurrent requests for the SAME PRODUCT from both passing the `< 3` check. Options: (1) lock the product row via `Product::where('id', $productId)->lockForUpdate()` or (2) use `SELECT ... FOR UPDATE` on the `sale_items` rows for this product+date. **Recommend (1):** lock the product rows at the start of the transaction for all products in the sale. Simple, fast, and correct for this scale.

---

### Rule (c): Service availability depends on `required_product_id` stock

**What:** If a service has `required_product_id` set, that product's current `stock` must be > 0 at the time of sale creation.

**Interpretation question (FLAG for propose):** The rule says stock > 0 for the required product. But the sale line item might have a quantity of 3 — should we check `stock >= quantity` (ordered quantity) or just `stock > 0` (at least one unit)? Two interpretations:
- **`stock > 0`**: simpler; the service is "available" if there's any stock of the required product. The service itself has a separate price; the product's stock is just a dependency gate.
- **`stock >= quantity`**: stricter; ensures the required product can physically fulfil the ordered quantity. But the sale is for a SERVICE, not the product itself — the product is a prerequisite (like "this maintenance service requires at least one widget in stock"). The quantity on the service line item refers to instances of the service, not units of the product.

**Recommendation:** `stock > 0`. Rationale: the service's required product is an enablement dependency, not a consumed item (the product itself is not being sold in the service line — it's a prerequisite). The wording in the challenge ("availability depends on stock") implies gating, not consumption. This needs a confirm in the propose phase.

**Where it lives:** `SaleService::create()` — inside the DB transaction, per service line item that has `required_product_id`, BEFORE the sale insert.

**How:**
```php
foreach ($serviceLineItems as $line) {
    $service = Service::find($line['service_id']);
    if ($service->required_product_id !== null) {
        $product = Product::where('id', $service->required_product_id)
                          ->lockForUpdate()
                          ->first();
        if ($product === null || $product->stock < 1) {
            throw new SaleValidationException(
                "Service {$service->id} requires product {$service->required_product_id} to have stock > 0."
            );
        }
    }
}
```

---

### Rule (d): Atomic stock decrement

**What:** Every product line item in the sale decrements `products.stock` by `quantity` inside the same transaction as the sale insert. If stock would go negative, the whole sale rolls back.

**Where it lives:** `SaleService::create()` — inside the DB transaction, AFTER business rule checks, during the insert phase.

**How:**
```php
// Stock already locked via lockForUpdate() from Rule (b)/(c)
foreach ($productLineItems as $line) {
    $product = Product::where('id', $line['product_id'])
                      ->lockForUpdate()
                      ->firstOrFail();

    if ($product->stock < $line['quantity']) {
        throw new SaleValidationException(
            "Insufficient stock for product {$product->id}: available {$product->stock}, requested {$line['quantity']}."
        );
    }

    $product->decrement('stock', $line['quantity']);
}
```

**Why inside the transaction:** If the sale insert fails after the decrement, the transaction rollback restores the stock. This guarantees no phantom stock loss.

**Note on locking order:** Lock products first (in consistent `id` order to prevent deadlocks), then check rules and decrement. This is a critical implementation detail to document in the design.

---

## 5. Tradeoffs Investigated

### Tradeoff 1: `sale_items` — polymorphic `(saleable_type, saleable_id)` vs two nullable FKs `(product_id, service_id)`

| | Polymorphic | Two nullable FKs |
|--|-------------|-----------------|
| FK constraints | None possible (no single-table FK on polymorphic) | Yes — ON DELETE SET NULL on each |
| Query to filter by product | `WHERE saleable_type = 'App\Models\Product' AND saleable_id = ?` | `WHERE product_id = ?` |
| Readable in SQL/DB tool | Hard — type is class namespace string | Clear — explicit column names |
| Adding a 3rd line-item type | Add new string constant | Add a new nullable FK column + migration |
| Defensibility | "Polymorphic is a Laravel pattern for shared behavior" — true but overkill here | "Two types (product vs service), explicit FKs, referential integrity enforced at DB level" |
| **Verdict** | Reject | **RECOMMENDED** |

Two nullable FKs win here because: (a) referential integrity is enforced at the DB level, (b) the query for Rule (b) is a clean join on `product_id`, (c) there are only two line-item types (not N), and (d) it's easier to defend in the interview.

---

### Tradeoff 2: JSON line items in a single `sales` table vs `sales` + `sale_items`

| | JSON column | Header-detail |
|--|-------------|---------------|
| Schema | One table, `items JSON` column | Two tables with FK |
| Query for Rule (b) | Requires JSON unpack (Postgres `jsonb_array_elements`) | Clean join |
| Data integrity | No FK on product/service IDs inside JSON | FK enforced |
| AG Grid display | Need to deserialize JSON for sub-rows | Natural nested structure |
| Normalization | Denormalized — violates 1NF | Normalized |
| Complexity | Low migration | Standard relational pattern |
| **Verdict** | Reject | **RECOMMENDED** |

---

### Tradeoff 3: `SaleService` class vs fat controller

| | Fat controller | `SaleService` class |
|--|---------------|---------------------|
| Transaction boundary | `DB::transaction()` in controller — works, but mixes HTTP and domain concerns | `SaleService::create()` owns the transaction — clean separation |
| Testability | Must instantiate HTTP Request to test | Unit-testable with plain arrays |
| Re-use | Only from HTTP layer | Can be called from artisan commands, queues, tests |
| Where it lives | `app/Http/Controllers/Api/SaleController.php` | `app/Domain/Sales/Services/SaleService.php` or simpler: `app/Services/SaleService.php` |
| Complexity | Low — everything in one file | Two files, one extra class |
| Interview defense | "Why is this in the controller?" — hard to defend | "4 business rules, 3 locks, 1 transaction — this belongs in a Service" — trivially defensible |
| **Verdict** | Reject | **RECOMMENDED** |

This is the FIRST place in the project where a Service layer is actually justified. In entity-crud, ADR-B1 explicitly said "no Service layer — thin controllers — reserved for sales-engine where R1-R5 live." The distinction is now clear and defensible: simple CRUD = thin controller. Sales = Service class because it requires a transactional boundary with multi-step domain logic.

**Simple path for class placement:** `app/Services/SaleService.php` — no deep domain folder hierarchy needed. One class, one responsibility.

---

### Tradeoff 4: Pessimistic (`lockForUpdate`) vs optimistic locking for concurrency

| | Optimistic (version counter) | Pessimistic (`lockForUpdate`) |
|--|------------------------------|-------------------------------|
| Stock decrement race | Retry on version mismatch — extra reads | Lock at start — one round-trip |
| `daily_sequence` race | Hard to implement with version counter | `lockForUpdate()` on the sequence query naturally serializes |
| Complexity | Version column on models, retry loop | One Eloquent method call |
| Performance | Better under low contention | Better under high contention (no retries) |
| Challenge scale | No real contention | Same |
| **Verdict** | Overkill for this scale | **RECOMMENDED** |

Pessimistic wins for this challenge: simpler code, directly demonstrates understanding of transactional correctness, and is the idiomatic pattern for "read-modify-write" operations in Laravel (standard docs example for stock systems).

---

### Tradeoff 5: DB-level enforcement (constraints/triggers) vs application-level (Service + transaction)

| | DB constraints / triggers | Application-level (Service) |
|--|--------------------------|----------------------------|
| daily_sequence uniqueness | Partial unique index: `UNIQUE (client_id, sale_date, daily_seq)` | `MAX() + 1` inside transaction |
| 3-clients-per-day | Not expressible as a simple constraint (requires COUNT across join) | `COUNT(DISTINCT client_id)` in Service |
| Stock non-negative | `CHECK (stock >= 0)` column | Guard in Service before decrement |
| Testability | Must test at DB level — no unit test | Unit-testable with mocks |
| Error messages | Generic constraint violation | Custom, user-friendly messages |
| Migrations | Requires raw SQL in migration | No extra migration code |
| **Verdict** | Partial use (unique index as safety net) | **RECOMMENDED as primary enforcement** |

Application-level is primary. The partial unique index on `(client_id, sale_date, daily_seq)` is added as a DB-level safety net (belt-and-suspenders) against any bug in the Service, not as the primary enforcement mechanism.

---

### Tradeoff 6: Frontend create-sale UX — single-page form vs multi-step wizard

| | Multi-step wizard | Single-page form |
|--|-------------------|-----------------|
| UX complexity | High — Vue Router between steps or component state machine | Low — single component |
| Demo time | Longer to navigate | Instant |
| Line item management | Must persist state across steps | All in one `ref<LineItem[]>` |
| Implementation time | ~2x | Standard |
| Interview defense | "Why wizard if there's no need?" | "All data on one screen — clear, fast, demostrable" |
| **Verdict** | Reject | **RECOMMENDED** |

---

## 6. Frontend Approach

### Component structure

```
SalesView.vue                  — route /sales, AG Grid list + toolbar
  SaleCreateSheet.vue          — slide-over Sheet for creating a sale
  SaleDetailDialog.vue         — Dialog showing sale + line items read-only
```

**Pattern alignment:** Follows the exact same pattern as `ClientsView.vue` / `ProductsView.vue` / `ServicesView.vue`:
- AG Grid with native sort + filter
- "New Sale" button opens a Sheet
- Row click opens a read-only Dialog (no edit — sales are append-only)
- No delete action (sales are permanent records)

**AG Grid columns for sales list:**
- Client name (from `sale.client.name`)
- Date (`sale.sale_date`)
- Daily Seq (`sale.daily_seq`)
- Total (`sale.total`)
- Items count (computed: `sale.items.length`)
- Actions column (view detail only)

**Create form (Sheet) fields:**
- Client (select dropdown — from `useClientsStore`)
- Date (date input — defaults to today)
- Line items (dynamic rows):
  - Type: "Product" or "Service" (select)
  - Item: select from products or services list (conditional on type)
  - Quantity: integer input
  - Unit price: auto-filled from selected item's `price`, read-only
  - Subtotal: computed display (quantity × unit price)
- Grand total: sum of subtotals, read-only

**State management:** `useSalesStore.ts` — same interface as other stores:
- `items: Ref<Sale[]>`
- `loading: Ref<boolean>`
- `error: Ref<string | null>`
- `list(params?): Promise<void>` — accepts filter params
- `create(payload): Promise<void>`
- `current: Ref<Sale | null>` — for detail dialog
- `fetch(id): Promise<void>`

**Zod schema:** `apps/web/src/schemas/sale.ts` — mirrors the backend `StoreSaleRequest` for UX-layer validation.

**No edit / no delete on the frontend:** Sales are append-only. No edit action in the grid. No delete confirmation dialog. This is an explicit scope call, defensible as "commercial records are immutable once committed — standard accounting practice."

---

## 7. Open Questions for Propose Phase

1. **Should `sale_items.product_id` and `sale_items.service_id` be SET NULL on soft-delete of the referenced entity, or RESTRICT?** — Recommend SET NULL (preserves history, consistent with `services.required_product_id` pattern). But this means line items with a deleted product show `product_id = null` — the `SaleItemResource` must handle this and include a `product_name` snapshot at creation time. FLAG: consider storing `product_name` / `service_name` denormalized on the line item for display resilience.

2. **Stock check for required_product (Rule c): `stock > 0` or `stock >= quantity`?** — Proposed: `stock > 0`. Needs explicit confirm in propose.

3. **Can a client with existing sales be soft-deleted?** — Recommend: yes, allow soft-delete of client (sales reference `client_id` via FK, which is NOT SET NULL — so the client row must remain in the DB; soft-delete only hides it from the clients list). The `SaleResource` should eager-load the client with `withTrashed()` to still display the name. FLAG for propose.

4. **Is `daily_seq` scoped per client (per-client serial per day) or global per day?** — Re-reading the rule: "every sale gets a per-client, per-day sequential number (client X on 2026-06-29 → sale #1, #2, #3...)". Confirmed: per-client per day. `MAX(daily_seq) WHERE client_id = ? AND sale_date = ?`.

5. **Should a sale be allowed with zero line items?** — Obviously not, but the FormRequest `StoreSaleRequest` must enforce `items` is required and has at least one element. Flag to spec explicitly.

6. **Should we store `product_name` / `service_name` as a snapshot on `sale_items`?** — Recommended yes (see Q1). Makes the sale detail display resilient to soft-deletes of products/services after the sale was recorded. Adds `item_name varchar(255)` column to `sale_items`.

7. **`client_id` FK delete behavior in `sales` — RESTRICT or cascade?** — Recommend RESTRICT at DB level. But since clients use soft-delete (not hard-delete), the FK is never violated in practice. Worth documenting in design.

---

## 8. Affected Files — New

### Backend
- `apps/api/database/migrations/2026_06_29_230000_create_sales_table.php`
- `apps/api/database/migrations/2026_06_29_240000_create_sale_items_table.php`
- `apps/api/app/Models/Sale.php`
- `apps/api/app/Models/SaleItem.php`
- `apps/api/app/Services/SaleService.php` (NEW — first Service class in project)
- `apps/api/app/Http/Controllers/Api/SaleController.php`
- `apps/api/app/Http/Requests/StoreSaleRequest.php`
- `apps/api/app/Http/Resources/SaleResource.php`
- `apps/api/app/Http/Resources/SaleItemResource.php`
- `apps/api/database/factories/SaleFactory.php`
- `apps/api/database/factories/SaleItemFactory.php`
- `apps/api/database/seeders/SaleSeeder.php`
- `apps/api/tests/Feature/SaleControllerTest.php`

### Backend — modified
- `apps/api/routes/api.php` — add `Route::apiResource('sales', SaleController::class)->only(['index', 'store', 'show'])`
- `apps/api/database/seeders/DatabaseSeeder.php` — add `SaleSeeder::class` AFTER ServiceSeeder
- `apps/api/app/Models/Client.php` — add `hasMany(Sale::class)` relation
- `apps/api/app/Models/Product.php` — add `hasMany(SaleItem::class)` relation

### Frontend — new
- `apps/web/src/views/SalesView.vue`
- `apps/web/src/views/SalesView.spec.ts`
- `apps/web/src/stores/sales.ts`
- `apps/web/src/schemas/sale.ts`
- `apps/web/src/components/entities/SaleCreateSheet.vue` (or inline in SalesView)
- `apps/web/src/components/entities/SaleDetailDialog.vue` (or inline in SalesView)

### Frontend — modified
- `apps/web/src/router/index.ts` — add `{ path: 'sales', name: 'sales', component: () => import('@/views/SalesView.vue') }`
- `apps/web/src/components/layout/AppSidebar.vue` — add Sales nav item (5th item)

---

## 9. Recommendation

Build `sales-engine` following the header-detail schema (`sales` + `sale_items`), with two nullable FKs per line item (no polymorphic), a single `SaleService` class owning the DB transaction + all 4 business rules, pessimistic locking via `lockForUpdate()`, and a single-page create form in the frontend using the same Sheet pattern established in entity-crud.

The Service class is the architectural centrepiece of this change — it's the first and only place in the project where a Service layer is genuinely justified. This distinction is the most important thing to defend in the interview: "entity-crud is simple CRUD, sales has 4 transactional business rules — the Service layer earns its keep here and only here."

---

## 10. Risks

| Risk | Severity | Notes |
|------|----------|-------|
| `stock > 0` vs `stock >= quantity` interpretation | HIGH | Ambiguous from the challenge text. Must be decided in propose. |
| `client_id` FK behavior when client is soft-deleted | MEDIUM | Soft-delete doesn't violate FK — but the SaleResource must use `withTrashed()` to load client name |
| Deadlock risk if locking order is inconsistent | MEDIUM | Must lock products in consistent `id ASC` order across all transactions |
| Postgres `unsignedInteger` doesn't enforce non-negative at DB level | LOW | Application-level guard in SaleService is sufficient; optionally add `CHECK` via raw migration |
| `daily_seq` collisions under concurrent load | LOW | `lockForUpdate()` on the MAX query prevents this; documented for interview |
| Sale with a mix of products and services sharing the same `required_product_id` | LOW | Two rules could fire on the same product (Rule b and Rule c check); implementation must handle without double-locking |

---

## Ready for Proposal

YES. All schema decisions are clear, business rule enforcement points are mapped, tradeoffs are documented with defensible rationale. The main open question is the stock interpretation for Rule (c) — propose phase must call it.

Next: `sdd-propose sales-engine`
