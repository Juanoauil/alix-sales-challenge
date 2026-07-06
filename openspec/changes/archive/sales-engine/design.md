# Design — sales-engine

## 1. Context

This change materializes the Sales bounded context — the central commercial workflow of the AlixPartners challenge. After `entity-crud` shipped Clients, Products, and Services as **plumbing** (thin controllers, zero business rules), `sales-engine` is the **domain**: it owns the four PDF business rules (R1 `daily_sequence`, R2 3-clients-per-day cap, R3 service-required-product stock availability, R4 atomic stock decrement) and is the FIRST and ONLY place in the app where a Service layer with `DB::transaction` + `Product::lockForUpdate()` is justified.

The architectural posture is unchanged from `entity-crud`: **boring, explicit, defensible**. Where entity-crud picked thin-controllers because there was nothing to defend, sales-engine picks `SaleService` because there is a transaction to own, three row locks to acquire, four rules to enforce, and a multi-step read-modify-write to keep correct under concurrency. The contrast IS the interview argument: simple things stay simple; complex things get the structure they require.

Three architectural splits recur through the ADRs and frame every decision:

1. **Header-detail schema, not single-table-with-JSON.** Relational integrity is non-negotiable for an immutable financial record (ADR-1, ADR-2).
2. **`SaleService` owns the transaction, the locks, and all four rules.** The controller is a one-liner. The Service is unit-testable with plain arrays. The lock order is deterministic. The rule violations bubble up as typed exceptions that map to HTTP 422 (ADR-3, ADR-4, ADR-6, ADR-7).
3. **Append-only and snapshot-resilient.** Sales never edit, never delete; `item_name` + `unit_price` are frozen at sale time; `withTrashed()` everywhere a sale references a soft-deletable entity (ADR-5, ADR-8, ADR-9).

The frontend follows the patterns `entity-crud` established (Pinia store per entity, Sheet for create, Dialog for detail, AG Grid Community client-side row model) — with two deliberate divergences: server-side filtering on the list endpoint (sales is the only monotonically-growing entity in the app — ADR-11) and a read-only Detail Dialog instead of an Edit Sheet (sales are immutable — ADR-12).

---

## 2. Architecture Decisions

### ADR-1 — Header-detail schema (`sales` + `sale_items`), NOT single-table-with-JSON

- **Decision**: Two tables. `sales` holds header data (one row per sale); `sale_items` holds line items (N rows per sale, FK back to `sales.id`).
- **Context**: The challenge brief frames "a sale" as one Client buying one-or-more Products and/or Services on a date. Items have variable cardinality per sale. The schema must enforce FK integrity to `products` / `services` and support the Rule (b) "3 distinct clients per product per day" query.
- **Alternatives considered**:
  - **(a) Single `sales` table with a `jsonb items` column** holding an array of `{type, id, qty, price}` per sale. One row per sale, no second table.
  - **(b) Header-detail with two FK tables.**
  - **(c) EAV (Entity-Attribute-Value)** with a `sale_attributes` table keyed by `(sale_id, attr_name, attr_value)`. Maximum flexibility, minimum query ergonomics.
- **Chosen because**:
  - **Rule (b) becomes a clean JOIN.** `SELECT COUNT(DISTINCT s.client_id) FROM sales s JOIN sale_items si ON si.sale_id = s.id WHERE si.product_id = ? AND DATE(s.sale_date) = ?` reads naturally and uses indexes. The JSON variant requires `jsonb_array_elements()` and forfeits indexes for the per-product extraction.
  - **FK integrity at DB level.** `sale_items.product_id REFERENCES products(id)` is a real constraint. A soft-deleted product is still referentially valid; a hard-deleted product gets `SET NULL` per ADR-2. With JSON, the `product_id` inside the blob is a dangling number — no constraint, no integrity, no warning.
  - **Eager-loading is one line.** `Sale::with('items.product', 'items.service')` is the Laravel-canonical pattern; the AG Grid Detail Dialog renders nested items naturally. JSON requires a custom accessor + manual hydration.
  - **EAV is over-engineering** for two known item types (product, service). Pays a JOIN cost on every read for flexibility that will never be exercised.
- **Consequences**:
  - **Positive**: idiomatic relational design, instantly recognizable to any reviewer; native indexing on `sale_items.product_id` and `sale_items.service_id`; eager-loading works out of the box.
  - **Negative**: two migrations and two Eloquent models instead of one. Trivial cost.

---

### ADR-2 — Two nullable FKs on `sale_items` (`product_id` + `service_id`), NOT polymorphic

- **Decision**: `sale_items` has `product_id BIGINT NULL REFERENCES products(id) ON DELETE SET NULL` AND `service_id BIGINT NULL REFERENCES services(id) ON DELETE SET NULL`. A row-level CHECK constraint enforces "exactly one of the two is non-null". The `StoreSaleRequest` FormRequest also enforces this XOR at the application boundary.
- **Context**: Sale items are heterogeneous: a line can be a product (decrement stock) or a service (validate required_product stock, do NOT decrement service). The classic Laravel answer is polymorphism (`saleable_type` + `saleable_id`).
- **Alternatives considered**:
  - **(a) Polymorphic** `(saleable_type, saleable_id)` with a single nullable FK — no DB-level integrity (target table is a string).
  - **(b) Two nullable FKs + CHECK constraint.**
  - **(c) Two separate tables** `sale_product_items` + `sale_service_items`. Maximum explicit; maximum JOIN cost on read.
- **Chosen because**:
  - **FK integrity preserved on both sides.** Postgres enforces the references; soft-deletes don't break anything (Eloquent excludes trashed from default queries; `withTrashed()` resolves them when needed); hard-deletes trigger SET NULL on the line item (the snapshot columns from ADR-5 keep the line readable).
  - **Polymorphism cannot be FK-constrained.** `saleable_id` references a column whose target table is `saleable_type` — a runtime string. No DB engine on earth enforces this. Orphan rows are silent.
  - **Only two item types exist.** The "extensibility" argument for polymorphism (add a third type without a migration) is theoretical. If we ever add subscriptions or bundles, we add a column. Migrations are cheap.
  - **Two separate tables forfeit list-detail ergonomics.** Rendering "all line items for sale #5 in order" requires UNION + ORDER BY. With two columns in one table, it's `WHERE sale_id = ? ORDER BY id`.
- **Consequences**:
  - **Positive**: full FK integrity; queries stay simple; the discriminator (which column is non-null) is self-documenting in SQL.
  - **Negative**: the CHECK constraint must be added explicitly in the migration (Laravel's schema builder doesn't have a fluent helper — use `DB::statement('ALTER TABLE sale_items ADD CONSTRAINT ...')`). Documented in the migration.

---

### ADR-3 — `SaleService` class — NOT fat controller, NOT Action-per-verb

- **Decision**: `app/Services/SaleService.php` owns `create(array $input): Sale` — the one method that runs the entire transaction, acquires locks, validates the four business rules, computes `daily_sequence`, persists `sales` + `sale_items`, decrements product stock. `SaleController::store()` is literally `return new SaleResource($this->saleService->create($request->validated()));`.
- **Context**: This is the architectural inflection point of the project. `entity-crud` ADR-B1 explicitly REJECTED a Service layer for the CRUD entities on grounds that there was nothing to encapsulate. Sales is the inverse case.
- **Alternatives considered**:
  - **(a) Fat controller** — put `DB::transaction()` and all 4 rules inside `SaleController::store()`.
  - **(b) `SaleService` class** with `create()` method.
  - **(c) Action class per verb** (`CreateSale` invokable class — Spatie / Laravel-Actions pattern).
  - **(d) Domain Event sourcing** — emit `SaleCreated` event, handlers do stock decrement, etc.
- **Chosen because**:
  - **The transaction owns four business rules, three row locks, two reads, three writes.** That is domain logic. Domain logic in a controller mixes HTTP concerns with business concerns and makes unit-testing painful (must instantiate a Request, must mock validation, must mock auth).
  - **`SaleService` is unit-testable with plain arrays.** `$service->create(['client_id' => 1, 'items' => [...]])` is a one-liner in a test; no HTTP context required.
  - **The controller becomes a one-liner.** `SaleResource` wraps the returned model; HTTP status set via `response()->setStatusCode(201)`; no logic, just routing.
  - **Action classes are over-decomposed for one verb.** `CreateSale` as an invokable class adds zero behavior over a single `SaleService::create()` method and forces dependency injection into the controller for a class that has one method. A Service class can grow (`createFromQuote()`, `cancel()` later) without restructuring.
  - **Event sourcing is grossly disproportionate.** No event bus exists in the app, no event store, no projections; rebuilding state from events for a demo CRUD app is the textbook anti-pattern. We'd be talking past the interviewer.
  - **The contrast with `entity-crud` ADR-B1 is the interview argument.** "Why no Service for clients/products/services but a Service for sales?" → "Because Service layers earn their keep with transactions and business rules; entity-crud has neither, sales-engine has both."
- **Consequences**:
  - **Positive**: clean separation of concerns; trivially testable; the controller stays thin; the Service can be reused from artisan commands or queue jobs without refactoring.
  - **Negative**: one extra class file. Negligible.

---

### ADR-4 — Pessimistic locking (`lockForUpdate()`) — NOT optimistic, NOT DB-constraints-only

- **Decision**: Inside `SaleService::create()`, products are loaded with `Product::whereIn('id', $sortedIds)->orderBy('id')->lockForUpdate()->get()` before any rule check. The `daily_sequence` computation queries `Sale::where('client_id', $cid)->whereDate('sale_date', $today)->lockForUpdate()->count() + 1` (or `MAX(daily_sequence)+1` — equivalent under the sequential invariant). A partial unique index `(client_id, sale_date, daily_sequence)` on `sales` serves as a DB-level safety net.
- **Context**: Three concurrent writes can race on the same product row (stock decrement) and on the same `(client_id, sale_date)` sequence. The transaction must serialize them or detect collisions.
- **Alternatives considered**:
  - **(a) Optimistic locking** with a `version` column on `products`; transaction reads version, increments on update; if conflict, retries.
  - **(b) Pessimistic `SELECT ... FOR UPDATE`** on the affected rows; transaction holds row locks until commit.
  - **(c) DB constraints + retry** — let Postgres enforce uniqueness via constraint, catch the violation, retry the transaction with backoff.
  - **(d) Application-level mutex** (Redis SETNX or `Cache::lock`) per `(client_id, sale_date)` and per `product_id`.
- **Chosen because**:
  - **Pessimistic is the idiomatic Laravel pattern** for read-modify-write on counters and stock. `lockForUpdate()` is the documented API; every Laravel reviewer recognizes it instantly.
  - **No retry loop required.** Concurrent writers serialize naturally on the lock; the second writer waits, then reads post-commit state and acts on it. No explicit retry, no exponential backoff, no max-attempt cap.
  - **Optimistic versioning requires explicit retry logic** AND doesn't naturally express `MAX(daily_sequence) + 1` (the version pattern fits "update X if version unchanged"; the sequence pattern is "read max, write max+1"). Forcing the latter into a version column is contrived.
  - **DB-constraint-only forfeits Rule (b).** The 3-clients-per-day rule is a COUNT across a JOIN — not expressible as a single-table constraint. Pessimistic locking lets the Service read the count under a lock, decide, and write atomically.
  - **Application-level mutex is an external dependency** (Redis) that adds zero correctness over `lockForUpdate()` and one more failure mode.
  - **The DB unique index `(client_id, sale_date, daily_sequence)` is defense-in-depth.** If a bug or a future code path bypasses the Service and inserts a sale without locking, the constraint catches the collision at commit and surfaces a 23505 unique-violation. It is NOT the primary correctness mechanism — the Service-level lock is — but it guarantees we cannot corrupt the invariant even by accident. The unique constraint costs one index on a small table; trivial price for a backstop.
- **Consequences**:
  - **Positive**: textbook concurrency control; one Laravel idiom (`lockForUpdate`); no retry plumbing; safety net catches bypasses.
  - **Negative**: under hypothetical high contention (10+ concurrent sales/sec touching the same products), lock waits reduce throughput. At demo scale (1 user, sequential clicks), this is irrelevant; documented in Risks.

---

### ADR-5 — Snapshot `item_name` + `unit_price` on `sale_items`

- **Decision**: `sale_items` has `item_name VARCHAR(255) NOT NULL` and `unit_price DECIMAL(10,2) NOT NULL` columns, populated at sale-creation time from the referenced Product or Service. Reads of historical sales display these snapshot values; the FK is used only for "drill into the current product/service" affordances.
- **Context**: The classic invoicing question: what happens when a product's name or price changes (or the product is soft-deleted) AFTER it appeared on a historical sale? The sale row must remain a faithful record of what happened.
- **Alternatives considered**:
  - **(a) No snapshot** — always JOIN through `sale_items.product_id` → `products.name` / `products.price` at read time. Sale becomes a "live" view of current product state.
  - **(b) Snapshot `item_name` + `unit_price` only** (no other denormalized fields).
  - **(c) Full row snapshot** — clone the entire Product/Service row into `sale_items` (every column). Maximum denormalization.
- **Chosen because**:
  - **A sale is a historical financial record.** Renaming a product 6 months after a sale must NOT silently rewrite the sale's history. The textbook answer in every invoicing/POS system in the world is "snapshot at transaction time".
  - **Survives soft-delete and hard-delete.** If the product is soft-deleted, the FK still resolves (with `withTrashed()`) but the snapshot is the source of truth for display. If the product is hard-deleted (only possible via direct DB), the FK is SET NULL and the snapshot remains the entire record of what was sold.
  - **Two columns is the minimum sufficient denormalization** — name (display) and unit price (financial). Description, stock, etc., are NOT needed for sale display. Full-row snapshot is wasteful and entangles the schemas.
  - **Subtotal `quantity * unit_price` is stored separately** (a `subtotal` column on `sale_items`) so the line total is also frozen at sale time, decoupled from any unit-price reinterpretation later.
- **Consequences**:
  - **Positive**: sales render correctly forever; no historical revisionism; soft/hard-delete of products/services does not corrupt sales; `total` on `sales` is computable from the line snapshots without joining.
  - **Negative**: ~30 bytes of denormalized data per line item. Negligible. Also: snapshot is taken inside the Service; if the Service is bypassed, snapshot can drift — mitigated by ADR-3 (Service is the only legitimate sale-creation path) and the fact that `item_name` and `unit_price` are NOT NULL.

---

### ADR-6 — Strict stock check `stock >= sum(quantity)` — NOT `stock > 0`

- **Decision**: Inside the locked Service block, for every Product referenced (either directly via a Product line OR transitively via a Service line whose `required_product_id` matches), the Service computes `total_demand = sum(quantity)` across all matching lines AND validates `product.stock >= total_demand`. Violation throws a domain exception that maps to HTTP 422 with field-targeted errors.
- **Context**: The PDF rule reads "no se puede vender un producto sin stock". `stock > 0` (any stock is enough) is one interpretation; `stock >= sum(quantity)` (enough stock for everything being sold) is the other.
- **Alternatives considered**:
  - **(a) `stock > 0`** — short-circuit, "is the product in stock at all?"
  - **(b) `stock >= sum(quantity)` across all lines referencing the product** (direct Product lines + indirect Service lines whose required_product_id matches).
- **Chosen because**:
  - **`stock > 0` is plainly wrong.** A sale of 5 units against a stock of 1 must fail BEFORE we even try the decrement. The rule's intent is "you cannot sell what you do not have"; satisfying that with "well, you have at least one" violates the spirit and breaks the decrement (ADR-4 won't let stock go negative; the transaction would abort messily mid-flight instead of failing fast and clean at validation).
  - **Aggregation across lines is the correct unit of demand.** A single sale CAN contain both a Product line for Product X (quantity 2) AND a Service line whose required_product_id = X (quantity 3). Both consume the same physical stock. Demand for X in this sale is 5; if `product.stock < 5`, the sale must fail.
  - **The check happens INSIDE the lock.** No TOCTOU (time-of-check / time-of-use) race: the row is locked when we read stock, locked when we decide, locked when we decrement.
  - **Fails fast, fails clean.** Validation rejection at this point throws `InsufficientStockException` BEFORE any write happens. HTTP 422 with field name and human message; product stock untouched; no partial state.
- **Consequences**:
  - **Positive**: matches the spirit of the rule; pre-empts the interview "what if quantity > 1?" follow-up; clean error surface; testable with a one-line scenario (`stock = 1, quantity = 2 → 422`).
  - **Negative**: slightly more aggregation logic than the short-circuit. Worth it.

---

### ADR-7 — Lock products in `id ASC` order — deadlock prevention

- **Decision**: Before issuing `Product::whereIn('id', $ids)->lockForUpdate()->get()`, the Service sorts `$ids = sort(unique($productIds + $serviceRequiredProductIds))` in ascending order. Every transaction in the app acquires product row locks in the same global order.
- **Context**: Two concurrent transactions touching overlapping product sets in DIFFERENT orders can deadlock at the row-lock level. T1 locks product 3 then asks for product 5; T2 locks product 5 then asks for product 3 — Postgres detects the cycle and aborts one of them with a `40P01` deadlock error.
- **Alternatives considered**:
  - **(a) Lock in payload order** (whatever the user submitted) — non-deterministic; deadlocks possible.
  - **(b) Lock in deterministic `id ASC` order** — single global ordering; deadlocks impossible.
  - **(c) Catch deadlock exception and retry** — defensive but reactive; treats the symptom not the cause.
- **Chosen because**:
  - **Single global lock order eliminates the deadlock class entirely.** Deadlocks happen when two transactions hold lock A and need lock B in opposite orders. If EVERY transaction acquires `(3, 5)` in `(3, 5)` order, never `(5, 3)`, there's no cycle to form. This is the textbook concurrency hygiene rule.
  - **One `sort()` call before the lock query is free.** PHP sorts an array of 5–10 integers in microseconds.
  - **Retry-on-deadlock is reactive** and adds complexity (max-attempts, backoff, error mapping) for a problem we can prevent at zero cost.
  - **Pre-empts the senior interviewer's question.** "What about deadlocks under concurrent sales?" → "Always lock products in `id ASC` order; the deadlock vector is structurally impossible."
- **Consequences**:
  - **Positive**: no deadlocks possible from the Sale write path; one explicit `sort()` line in the Service makes the contract visible.
  - **Negative**: must remember the convention if/when other write paths touch product rows (none exist today; documented in `SaleService` doc-block).

---

### ADR-8 — `SaleResource` eager-loads with `withTrashed()` everywhere

- **Decision**: `SaleController::index()` calls `Sale::with(['client' => fn($q) => $q->withTrashed(), 'items.product' => fn($q) => $q->withTrashed(), 'items.service' => fn($q) => $q->withTrashed()])`. `SaleResource` (and `SaleItemResource`) read from these eager-loaded relations and tolerate `null` or trashed values gracefully (rendering `(archived)` markers in the UI if desired).
- **Context**: Sales reference Client, Product, Service — all soft-deletable. Default Eloquent eager-load EXCLUDES trashed rows, returning `null` for the FK relation. A historical sale whose client got soft-deleted would render with `client = null` and become unattributable.
- **Alternatives considered**:
  - **(a) Default eager-load** — sales referencing trashed entities show `null` for those relations.
  - **(b) `withTrashed()` on every eager-load.**
  - **(c) Force-include trashed in the global scope of Sale relations** — modify the model relations to always include trashed.
- **Chosen because**:
  - **Sales MUST survive entity soft-deletes.** A sale recorded today, with the client soft-deleted tomorrow, must STILL show "Sale to Juan Pérez on 2026-06-29" forever. Snapshot columns (ADR-5) cover the line items; `withTrashed()` on the client relation covers the header.
  - **Per-controller `withTrashed()` keeps the global scope clean.** Modifying the `Sale::client()` relation to always include trashed would leak into any future code path that loads sales; per-controller is explicit and surgical.
  - **The relations chain.** `'items.product'` with `withTrashed()` on the inner relation means: load the items (always), and for each item load the product including trashed. Standard Eloquent nested-eager-load syntax.
- **Consequences**:
  - **Positive**: sales render correctly regardless of downstream lifecycle; resource is self-documenting (the `withTrashed()` closures are visible in the controller).
  - **Negative**: must remember to write `withTrashed()` on every relation. Documented in `SaleController` doc-block and enforced by the feature test (scenario: "soft-delete a referenced client, list sales, assert client.name renders").

---

### ADR-9 — Sales are append-only (no edit, no delete, no soft-delete)

- **Decision**: `sales` and `sale_items` have NO `deleted_at` column, NO `SoftDeletes` trait, NO update endpoint, NO destroy endpoint. `SaleController` exposes ONLY `index`, `store`, `show`. The frontend has NO edit affordance and NO delete affordance — clicking a row opens a read-only Detail Dialog.
- **Context**: CRUD instinct says every entity needs all five HTTP verbs. Financial records say otherwise.
- **Alternatives considered**:
  - **(a) Full CRUD on sales** — PATCH allows editing the date or items; DELETE soft-deletes the sale.
  - **(b) Append-only.**
  - **(c) Append-only + explicit `cancel()` endpoint** that emits a "reversal sale" — accounting-correct full ledger model.
- **Chosen because**:
  - **Sales are immutable financial records.** Accounting has handled this for centuries with append-only ledgers; corrections are NEW transactions, never edits of old ones. Editing a sale silently rewrites history (and breaks the snapshot logic from ADR-5: if I edit the quantity, do I also re-decrement stock? Re-validate Rule (b)? Re-compute daily_sequence? The combinatorics explode).
  - **Append-only is dramatically simpler.** No reversal-entry table, no audit log, no version chain, no "edit re-runs stock decrement" gymnastics. The MVP fits the demo timeline.
  - **The `cancel` endpoint (option c) is deferred, NOT denied.** It's the right next step beyond this MVP — a `POST /api/sales/{id}/cancel` that inserts a reversal sale referencing the original. Out of scope here; ADR-1 in a hypothetical future change.
  - **Defensible in the interview.** "Why no edit?" → "Sales are immutable; this is the textbook accounting pattern; cancellations would be a follow-up `cancel` endpoint emitting a reversal sale, not an in-place edit."
- **Consequences**:
  - **Positive**: trivial concurrency model (no concurrent edits); no audit table needed; financial integrity guaranteed; UI surface is smaller.
  - **Negative**: cannot fix a typo on a submitted sale. Acceptable for a demo; the production answer is "issue a corrective sale", not "edit the original".

---

### ADR-10 — `daily_sequence` scope: per-(client_id, sale_date)

- **Decision**: `sales` has a `daily_sequence INTEGER NOT NULL` column. The Service computes it inside the locked transaction as `Sale::where('client_id', $cid)->whereDate('sale_date', $today)->lockForUpdate()->count() + 1`. A unique index `(client_id, sale_date, daily_sequence)` enforces the invariant at DB level.
- **Context**: The PDF rule reads "cada venta de un cliente en un día tiene un número secuencial — cliente X, día Y → venta #1, #2, #3...".
- **Alternatives considered**:
  - **(a) Per-day global sequence** — sale #1, #2, #3 of the day across ALL clients.
  - **(b) Per-(client, day) sequence** — sale #1, #2, #3 of CLIENT X today.
  - **(c) Per-client global sequence** — sale #1, #2, #3 of CLIENT X across all time.
- **Chosen because**:
  - **The PDF rule is per-(client, day).** Reading the rule literally: each client's sales for each day get their own numbering, starting at 1. That's option (b).
  - **Per-client-per-day enables per-client invoice numbering.** "Client Juan's third purchase on 2026-06-29" is human-readable and aligns with how SMBs talk about sales.
  - **Per-day global** confuses the meaning (what is "sale #5 of the day"? Whose sale?).
  - **Per-client global** loses the daily structure (and grows monotonically forever per client — `sale #1247 of client Juan` becomes meaningless).
  - **Computed inside the lock** (ADR-4) — no race window, no double-assignment.
- **Consequences**:
  - **Positive**: matches the literal rule; enables natural invoice-like display ("Sale 2026-06-29 / Juan Pérez / #3"); DB-enforced uniqueness as safety net.
  - **Negative**: cannot reuse a `daily_sequence` if a sale is "cancelled" later — but ADR-9 forbids cancellation in this MVP, so no conflict.

---

### ADR-11 — Server-side filtering on the list endpoint, NOT client-side

- **Decision**: `SaleController::index()` accepts `?client_id=`, `?date_from=`, `?date_to=` query params and applies them via `when()` clauses before `paginate(15)`. The frontend `SalesView.vue` exposes three filter inputs (Client select + date range pickers) that debounce and call `salesStore.list({client_id, date_from, date_to})`.
- **Context**: `entity-crud` ADR-F3 picked AG Grid Community client-side row model for Clients/Products/Services because demo data is 10–15 rows that fit in memory. Sales is different: it's the only entity that grows monotonically with usage (every transaction adds a row; nothing is ever deleted per ADR-9).
- **Alternatives considered**:
  - **(a) Client-side filtering** (load all sales, filter in AG Grid memory) — consistent with the other 3 entities.
  - **(b) Server-side filtering** via query params.
  - **(c) AG Grid Enterprise server-side row model** — cursor-based, paginated server-side, infinite scroll.
- **Chosen because**:
  - **Sales is the only entity that grows monotonically.** After a few months of demo use, the sales table will have hundreds or thousands of rows; client-side filtering breaks down. CRUD entities stay bounded (~10–50 rows realistic).
  - **Server-side filtering is cheap to add.** Three `when()` clauses in the controller + three query params on the frontend. Same `paginate(15)` already in use. No new infrastructure.
  - **AG Grid Enterprise is overkill** for demo data and costs license fees we don't have.
  - **Pattern divergence is intentional.** "Why client-side for the others, server-side for sales?" → "Other entities are bounded reference data; sales is a transaction log that grows. The strategy follows the data shape." Defensible answer.
- **Consequences**:
  - **Positive**: scalable from day one; cheap implementation; consistent `paginate(15)` per-page convention.
  - **Negative**: slightly more frontend wiring (debounced filter inputs hitting the API) than the client-side variant. Worth it.

---

### ADR-12 — Frontend: single-page Sheet form for create + read-only Dialog for detail, NOT wizard, NOT edit Sheet

- **Decision**: `SalesView.vue` has a "New Sale" button that opens `SaleCreateSheet.vue` — a slide-over panel with client select, date input (defaults today), a dynamic line-items section (`v-for` over a reactive array), a grand-total readout, and submit. Clicking a grid row opens `SaleDetailDialog.vue` — a centered modal with the header + line items, read-only. NO edit Sheet, NO multi-step wizard.
- **Context**: `entity-crud` ADR-F2 picked Sheet for create/edit. Sales is append-only (ADR-9) so there's no edit; detail-view is the substitute. The dynamic line-item section is the new UI challenge.
- **Alternatives considered**:
  - **(a) Multi-step wizard** — step 1: client; step 2: date; step 3: line items; step 4: review/submit.
  - **(b) Single-page Sheet form for create + Dialog for detail.**
  - **(c) Dedicated routes** (`/sales/new`, `/sales/:id`) like a Rails scaffold.
  - **(d) AG Grid master-detail expansion** — click a row, expand inline to show line items.
- **Chosen because**:
  - **Pattern alignment with `entity-crud`.** Every other entity uses Sheet for create; introducing a wizard just for sales adds a UX paradigm in a 5-minute demo. Hard to defend.
  - **All fields fit comfortably on one screen.** Client select + date + dynamic line items (each a row of: type radio | item select | quantity input | subtotal readout) + grand total. Sheet scrolls if many lines; that's acceptable.
  - **Read-only Dialog for detail is the natural counterpart.** Sales are immutable; the detail view is informational. Centered Dialog is the shadcn-vue idiom for non-editing modals.
  - **Dedicated routes add URL surface** (`/sales/42`) but no UX value at this scale; the list-with-modal pattern is the enterprise admin convention.
  - **Master-detail expansion is an AG Grid Enterprise feature.** Not available in Community.
- **Consequences**:
  - **Positive**: pattern consistency; minimal new UI surface; line-items section is plain Vue (reactive array + `v-for`); detail dialog is one component.
  - **Negative**: long sales (>10 line items) require scrolling inside the Sheet. Acceptable — typical sale is 1–5 lines.

---

## 3. Data Model

### Migrations (Postgres, Laravel `Schema::create`)

#### `sales` table

| Column           | Type                  | Constraints                                                  |
|------------------|-----------------------|--------------------------------------------------------------|
| id               | bigInteger PK         | auto-increment                                               |
| client_id        | bigInteger            | NOT NULL — FK → clients(id) ON DELETE RESTRICT               |
| sale_date        | date                  | NOT NULL                                                     |
| daily_sequence   | integer (unsigned)    | NOT NULL — per ADR-10                                        |
| total            | decimal(10,2)         | NOT NULL — sum of line subtotals (snapshot)                  |
| created_at       | timestamp             | NULL                                                         |
| updated_at       | timestamp             | NULL                                                         |

**Indexes**:
- PRIMARY KEY (`id`)
- INDEX (`client_id`) — for FK lookup + per-client filter (ADR-11)
- INDEX (`sale_date`) — for date-range filter (ADR-11)
- UNIQUE INDEX (`client_id`, `sale_date`, `daily_sequence`) — defense-in-depth backstop to the Service-level guard (ADR-4 + ADR-10). Why: if a bug, an artisan command, or a future code path inserts a sale without going through `SaleService` (i.e., without the `lockForUpdate()` on the sales rows for that `(client, day)`), the Service-level guarantee that `daily_sequence` is unique per `(client, day)` could be violated. The unique index makes it impossible at the DB level — the offending INSERT raises `23505` and the transaction aborts. The Service-level lock is the primary mechanism (no contention, no spurious failures); the index is the seatbelt that catches anything that bypasses it.

**FK behavior**:
- `client_id ON DELETE RESTRICT` — a Client soft-deleted via the API stays referentially valid (Eloquent default scope hides trashed but FK is intact). A Client HARD-deleted (only possible via direct DB) would orphan sales; RESTRICT blocks the hard-delete and forces an explicit data migration first. The API path NEVER hard-deletes (entity-crud uses SoftDeletes), so RESTRICT is invisible in normal operation.

**No `deleted_at`** — ADR-9 (append-only).

#### `sale_items` table

| Column     | Type                  | Constraints                                                          |
|------------|-----------------------|----------------------------------------------------------------------|
| id         | bigInteger PK         | auto-increment                                                       |
| sale_id    | bigInteger            | NOT NULL — FK → sales(id) ON DELETE CASCADE                          |
| product_id | bigInteger            | NULL — FK → products(id) ON DELETE SET NULL                          |
| service_id | bigInteger            | NULL — FK → services(id) ON DELETE SET NULL                          |
| item_name  | varchar(255)          | NOT NULL — snapshot at sale time (ADR-5)                             |
| quantity   | integer (unsigned)    | NOT NULL — CHECK (quantity >= 1)                                     |
| unit_price | decimal(10,2)         | NOT NULL — snapshot at sale time (ADR-5)                             |
| subtotal   | decimal(10,2)         | NOT NULL — quantity * unit_price (snapshot)                          |
| created_at | timestamp             | NULL                                                                 |
| updated_at | timestamp             | NULL                                                                 |

**Indexes**:
- PRIMARY KEY (`id`)
- INDEX (`sale_id`) — for nested eager-load (ADR-8)
- INDEX (`product_id`) — for Rule (b) JOIN query (count distinct clients per product per day)
- INDEX (`service_id`) — symmetric to product_id for service-line lookups

**CHECK constraint** (added via raw SQL in the migration — Laravel schema builder doesn't have a fluent helper):
```sql
ALTER TABLE sale_items
ADD CONSTRAINT sale_items_xor_product_service
CHECK (
  (product_id IS NOT NULL AND service_id IS NULL) OR
  (product_id IS NULL AND service_id IS NOT NULL)
);
```

**Why dual FK + CHECK and not polymorphism**: ADR-2 long form. Summary: FK integrity is preserved on both sides; polymorphism cannot be FK-constrained. The CHECK enforces the XOR at DB level as defense-in-depth; the `StoreSaleRequest` FormRequest enforces it at the application boundary so users get a friendly 422 instead of a 500 from a CHECK violation.

**FK behavior**:
- `sale_id ON DELETE CASCADE` — a sale cannot exist without its items; if a sale row is hard-deleted (never via the API per ADR-9, but possible via direct DB), the items go with it. Logical: items are subordinate.
- `product_id ON DELETE SET NULL` / `service_id ON DELETE SET NULL` — a Product/Service hard-deleted (again, never via API) nulls the FK; the snapshot columns `item_name` + `unit_price` keep the line readable forever. ADR-5 + ADR-8.

**No `deleted_at`** — ADR-9 (append-only; line items live and die with their parent sale).

### Relationship diagram

```
┌────────────┐               ┌────────────┐                 ┌────────────┐
│  clients   │               │   sales    │                 │ sale_items │
│────────────│               │────────────│                 │────────────│
│ id         │ ◄── restrict ─│ client_id  │ ◄── cascade ────│ sale_id    │
│ name       │               │ sale_date  │                 │ product_id │── set null ──► products
│ deleted_at │               │ daily_seq  │                 │ service_id │── set null ──► services
└────────────┘               │ total      │                 │ item_name  │   (snapshot)
                             └────────────┘                 │ quantity   │
                                                            │ unit_price │   (snapshot)
                                                            │ subtotal   │   (snapshot)
                                                            └────────────┘
```

### Eloquent relations

- `Sale::client()` → `belongsTo(Client::class)`
- `Sale::items()` → `hasMany(SaleItem::class)`
- `SaleItem::sale()` → `belongsTo(Sale::class)`
- `SaleItem::product()` → `belongsTo(Product::class)`
- `SaleItem::service()` → `belongsTo(Service::class)`
- `Client::sales()` → `hasMany(Sale::class)` — added to existing `Client` model
- `Product::saleItems()` → `hasMany(SaleItem::class)` — added to existing `Product` model
- `Service::saleItems()` → `hasMany(SaleItem::class)` — added to existing `Service` model

---

## 4. API Surface

All routes are inside the existing `auth:sanctum` middleware group. CORS, session, and CSRF inherit from auth-sanctum.

| Method | Path                | Auth    | Request                  | Response                                           | Notes |
|--------|---------------------|---------|--------------------------|----------------------------------------------------|-------|
| GET    | `/api/sales`        | sanctum | `?client_id=&date_from=&date_to=&per_page=` | 200 `{data: [Sale], meta, links}`     | Paginated. Server-side filtering per ADR-11. Default `per_page=15`. |
| POST   | `/api/sales`        | sanctum | `StoreSaleRequest` JSON  | 201 `Sale` (with `items[]` eager-loaded)           | All business rule failures return 422 per Error Matrix. |
| GET    | `/api/sales/{id}`   | sanctum | —                        | 200 `Sale` (with `items[]` + `client` `withTrashed`) | 404 if not found. ADR-8. |

**Excluded verbs** (per ADR-9): no PATCH, no PUT, no DELETE. `Route::apiResource('sales', SaleController::class)->only(['index', 'store', 'show'])`.

### Request shapes

**`StoreSaleRequest`** — payload-shape validation only. Business rules belong to the Service (ADR-3).

```php
return [
    'client_id'              => ['required', 'integer', 'exists:clients,id'],
    'sale_date'              => ['required', 'date', 'before_or_equal:today'],
    'items'                  => ['required', 'array', 'min:1'],
    'items.*.product_id'     => ['nullable', 'integer', 'exists:products,id', 'required_without:items.*.service_id'],
    'items.*.service_id'     => ['nullable', 'integer', 'exists:services,id', 'required_without:items.*.product_id'],
    'items.*.quantity'       => ['required', 'integer', 'min:1'],
];
```

**XOR constraint** between `product_id` / `service_id` per line is enforced via `required_without`. The DB-level CHECK from the data model is the backstop; the FormRequest is the primary user-facing validation.

**Note**: NO `unit_price` in the request. The Service reads `unit_price` from the live Product/Service row at sale time and snapshots it onto `sale_items`. Clients cannot inject prices.

### Response shapes

**Single Sale** (bare JSON per `withoutWrapping()` from entity-crud ADR-B7):

```json
{
  "id": 42,
  "client_id": 7,
  "client": { "id": 7, "name": "Juan Pérez", "email": "juan@example.com", "deleted_at": null },
  "sale_date": "2026-06-29",
  "daily_sequence": 3,
  "total": "127.50",
  "items": [
    {
      "id": 100,
      "product_id": 5,
      "service_id": null,
      "item_name": "Widget Pro",
      "quantity": 2,
      "unit_price": "25.00",
      "subtotal": "50.00"
    },
    {
      "id": 101,
      "product_id": null,
      "service_id": 3,
      "item_name": "Installation Service",
      "quantity": 1,
      "unit_price": "77.50",
      "subtotal": "77.50"
    }
  ],
  "created_at": "2026-06-29T14:32:11.000000Z",
  "updated_at": "2026-06-29T14:32:11.000000Z"
}
```

**Paginated index** (Laravel paginator envelope; `data` key here is the paginator's own, not from JsonResource wrap):

```json
{
  "data": [ /* Sale objects, no `items` eager-loaded on index for payload size */ ],
  "meta": { "current_page": 1, "per_page": 15, "total": 47, "last_page": 4 },
  "links": { "first": "...", "last": "...", "prev": null, "next": "..." }
}
```

The index endpoint does NOT eager-load `items` (each row may have many items; payload bloat on list). The show endpoint DOES eager-load `items` (single-row drill-in; full detail expected). The frontend Detail Dialog calls `salesStore.fetch(id)` to get the full record.

---

## 5. `SaleService::create()` Internal Algorithm

The Service is the architectural centerpiece. Pseudocode below; every step labeled with the rule it enforces.

```
function SaleService::create(array $input): Sale
{
    return DB::transaction(function () use ($input) {

        // --- 1. Collect product IDs (direct lines + service-required products) ---
        $directProductIds   = collect($input['items'])
            ->whereNotNull('product_id')
            ->pluck('product_id');
        $serviceIds         = collect($input['items'])
            ->whereNotNull('service_id')
            ->pluck('service_id');
        $services           = Service::whereIn('id', $serviceIds)->get()->keyBy('id');
        $indirectProductIds = $services->pluck('required_product_id')->filter();
        $allProductIds      = $directProductIds
            ->merge($indirectProductIds)
            ->unique()
            ->sort()
            ->values();
        // ADR-7: $allProductIds is sorted ASCENDING before locking.

        // --- 2. Lock products in id ASC (ADR-4, ADR-7) ---
        $products = Product::whereIn('id', $allProductIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        // --- 3. Validate Rule (c): stock >= sum(quantity) per product (ADR-6) ---
        //     Aggregates direct Product-line demand + indirect Service-line demand
        //     for each product, in ONE pass.
        $demandPerProduct = [];
        foreach ($input['items'] as $line) {
            if ($line['product_id'] !== null) {
                $demandPerProduct[$line['product_id']] =
                    ($demandPerProduct[$line['product_id']] ?? 0) + $line['quantity'];
            } elseif ($line['service_id'] !== null) {
                $service = $services[$line['service_id']];
                if ($service->required_product_id !== null) {
                    $demandPerProduct[$service->required_product_id] =
                        ($demandPerProduct[$service->required_product_id] ?? 0) + $line['quantity'];
                }
            }
        }
        foreach ($demandPerProduct as $productId => $demand) {
            $product = $products[$productId];
            if ($product->stock < $demand) {
                throw new InsufficientStockException($product, $demand);
                // Maps to 422 with field-targeted error per Error Matrix.
            }
        }

        // --- 4. Validate Rule (b): 3 distinct clients per product per day ---
        //     For each product touched by this sale, count distinct OTHER clients
        //     who bought this product on this sale_date. If count >= 3 AND this
        //     client is not already in that set, reject.
        $saleDate = $input['sale_date'];
        $clientId = $input['client_id'];
        foreach ($demandPerProduct as $productId => $_) {
            $distinctClients = SaleItem::query()
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sale_items.product_id', $productId)
                ->whereDate('sales.sale_date', $saleDate)
                ->distinct()
                ->pluck('sales.client_id');
            $clientAlreadyIn = $distinctClients->contains($clientId);
            if ($distinctClients->count() >= 3 && ! $clientAlreadyIn) {
                throw new ThreeClientsCapExceededException($product, $distinctClients);
                // Maps to 422.
            }
        }

        // --- 5. Compute daily_sequence (Rule a — ADR-10) ---
        $dailySequence = Sale::where('client_id', $clientId)
            ->whereDate('sale_date', $saleDate)
            ->lockForUpdate()
            ->count() + 1;
        // The lockForUpdate on sales here serialises any other concurrent
        // create() for the same (client_id, sale_date), preventing
        // duplicate daily_sequence. ADR-4.

        // --- 6. Snapshot + persist sale + sale_items (ADR-5) ---
        $itemsToInsert = collect($input['items'])->map(function ($line) use ($products, $services) {
            if ($line['product_id'] !== null) {
                $product = $products[$line['product_id']];
                return [
                    'product_id' => $product->id,
                    'service_id' => null,
                    'item_name'  => $product->name,
                    'unit_price' => $product->price,
                    'quantity'   => $line['quantity'],
                    'subtotal'   => bcmul($product->price, $line['quantity'], 2),
                ];
            } else {
                $service = $services[$line['service_id']];
                return [
                    'product_id' => null,
                    'service_id' => $service->id,
                    'item_name'  => $service->name,
                    'unit_price' => $service->price,
                    'quantity'   => $line['quantity'],
                    'subtotal'   => bcmul($service->price, $line['quantity'], 2),
                ];
            }
        });
        $total = $itemsToInsert->sum('subtotal');

        $sale = Sale::create([
            'client_id'      => $clientId,
            'sale_date'      => $saleDate,
            'daily_sequence' => $dailySequence,
            'total'          => $total,
        ]);
        $sale->items()->createMany($itemsToInsert->toArray());

        // --- 7. Decrement product stock (Rule d — atomic, inside the lock) ---
        foreach ($demandPerProduct as $productId => $demand) {
            $products[$productId]->decrement('stock', $demand);
            // Eloquent's decrement issues UPDATE ... SET stock = stock - $demand
            // on the locked row. Cannot go below zero because Rule (c) was
            // pre-checked under the same lock.
        }

        // --- 8. Eager-load relations for the response + return ---
        return $sale->fresh([
            'client'          => fn ($q) => $q->withTrashed(),  // ADR-8
            'items.product'   => fn ($q) => $q->withTrashed(),
            'items.service'   => fn ($q) => $q->withTrashed(),
        ]);

        // Implicit COMMIT on closure return. Any exception (including the
        // domain exceptions from steps 3, 4) triggers automatic ROLLBACK —
        // no partial state, no orphan rows, no leaked stock decrement.
    });
}
```

### Domain exceptions

| Exception                            | HTTP | Field-targeted message                                                  |
|--------------------------------------|------|-------------------------------------------------------------------------|
| `InsufficientStockException`         | 422  | `items.{idx}.quantity`: `"Insufficient stock for {product_name} (have N, need M)"` |
| `ThreeClientsCapExceededException`   | 422  | `items.{idx}.product_id`: `"Product {name} already sold to 3 distinct clients today"` |
| `ServiceRequiredProductMissingException` | 422 | `items.{idx}.service_id`: `"Service requires product X which is no longer available"` (edge case: service.required_product was hard-deleted) |

These exceptions are caught by an exception handler (or by Laravel's default if they implement `Renderable`) and rendered as standard Laravel 422 JSON: `{"message": "...", "errors": {"field": ["message"]}}`. The frontend Vee-Validate `setErrors()` consumes this directly.

---

## 6. Frontend Component Tree

```
main.ts
└── App.vue
    └── / (AppLayout — meta: { requiresAuth: true })
        ├── <AppSidebar />
        │   └── navItems += { label: 'Sales', to: '/sales', icon: '...' }  ← ADD (5th item)
        │       (NOTE: discovery — AppSidebar currently has 4 items, NO Sales
        │        placeholder. Proposal/explore claimed a "reserved slot" but the
        │        code shows it must be ADDED, not enabled. Tasks phase reflects this.)
        │
        └── <main><RouterView /></main>
            ├── /clients, /products, /services       ← from entity-crud
            │
            └── /sales                                ← NEW
                └── SalesView.vue                     ← NEW
                    ├── <header>: title + filter inputs + "New Sale" button
                    │   ├── Client <Select> (filter by client)
                    │   ├── <Input type="date"> date_from
                    │   ├── <Input type="date"> date_to
                    │   └── <Button @click="openCreate">New Sale</Button>
                    ├── <AgGridVue>                   ← rows from salesStore.items
                    │   ├── columns: sale_date, client.name, daily_sequence, total
                    │   ├── row click → openDetail(sale)
                    │   └── (no edit/delete actions — ADR-9)
                    ├── <Sheet> (create only)
                    │   └── SaleCreateSheet.vue       ← NEW
                    │       ├── client <Select>
                    │       ├── <Input type="date" v-model="form.sale_date">
                    │       ├── <section> Line Items (v-for over reactive array)
                    │       │   └── per row:
                    │       │       ├── type radio: Product | Service
                    │       │       ├── item <Select> (filtered to products OR services)
                    │       │       ├── <Input type="number" min="1" v-model="row.quantity">
                    │       │       ├── unit price (read-only display, from selected item)
                    │       │       ├── subtotal (computed: quantity × unit price)
                    │       │       └── <Button @click="removeRow">Remove</Button>
                    │       ├── <Button @click="addRow">Add line item</Button>
                    │       ├── grand total (computed: sum of subtotals)
                    │       └── <Button type="submit">Create Sale</Button>
                    └── <Dialog> (read-only detail)
                        └── SaleDetailDialog.vue      ← NEW
                            ├── header: client name + sale_date + daily_sequence + grand total
                            └── line items table (read-only)
```

### Component responsibilities

- **`SalesView.vue`** — owns grid state, filter state, opens Sheet/Dialog, calls `salesStore.list(filters)` on mount and on filter change (debounced 300ms).
- **`SaleCreateSheet.vue`** — owns the form state (Vee-Validate + Zod), manages the dynamic line-items array, computes per-line subtotals and grand total reactively, submits via `salesStore.create(payload)`, on success emits `success` → parent closes Sheet → `salesStore.list()` refreshes the grid.
- **`SaleDetailDialog.vue`** — receives a `saleId` prop, calls `salesStore.fetch(id)` on open (full eager-loaded sale), renders read-only header + items table.

### UI components reused from entity-crud

`sheet`, `dialog`, `badge`, `select`, `form`, `separator`, `tooltip` — all built manually per `entity-crud` ADR-F6. **No new shadcn-vue components required.** This is a deliberate scope tightening: sales-engine ships features, not infrastructure.

### Sidebar correction (discovered during design)

The proposal (and the explore phase) claimed `entity-crud` had "reserved" a disabled "Sales (coming soon)" slot in `AppSidebar.vue`. **Verification failed**: `AppSidebar.vue` currently exposes ONLY 4 nav items (Dashboard, Clients, Products, Services). There is NO Sales placeholder. The design corrects this: sales-engine ADDS Sales as the 5th nav item (a new entry in the `navItems` array). Tasks phase will reflect "add" not "enable".

---

## 7. Store Shape

```ts
// apps/web/src/stores/sales.ts
import { defineStore } from 'pinia'
import { ref } from 'vue'
import client from '@/api/client'
import type { Sale, SalePayload, SaleListParams } from '@/types/sale'

// ADR-11: server-side filtering — list() accepts query params and forwards to API.
// ADR-9: no update, no remove. Append-only.
// entity-crud ADR-F5: re-fetch after mutation (no optimistic).

export const useSalesStore = defineStore('sales', () => {
  const items   = ref<Sale[]>([])
  const current = ref<Sale | null>(null)
  const loading = ref(false)
  const error   = ref<string | null>(null)

  async function list(params: SaleListParams = {}): Promise<void> {
    loading.value = true
    error.value = null
    try {
      const response = await client.get<{ data: Sale[] }>('/api/sales', {
        params: { per_page: 50, ...params }, // ADR-11: server-side filter params forwarded
      })
      items.value = response.data.data
    } catch (e) {
      error.value = 'Failed to load sales'
      throw e
    } finally {
      loading.value = false
    }
  }

  async function fetch(id: number): Promise<Sale> {
    loading.value = true
    try {
      const response = await client.get<Sale>(`/api/sales/${id}`)
      current.value = response.data
      return response.data
    } finally {
      loading.value = false
    }
  }

  async function create(payload: SalePayload): Promise<Sale> {
    const response = await client.post<Sale>('/api/sales', payload)
    await list() // re-fetch after success
    return response.data
  }

  return { items, current, loading, error, list, fetch, create }
})
```

### Types

```ts
// apps/web/src/types/sale.ts
import type { Client } from './client'
import type { Product } from './product'
import type { Service } from './service'

export interface SaleItem {
  id: number
  product_id: number | null
  service_id: number | null
  item_name: string         // ADR-5: snapshot
  quantity: number
  unit_price: string        // decimal serialised as string
  subtotal: string
  product?: Product | null  // populated on show via eager-load (withTrashed)
  service?: Service | null
}

export interface Sale {
  id: number
  client_id: number
  client?: Client | null   // populated via withTrashed eager-load (ADR-8)
  sale_date: string         // ISO date (YYYY-MM-DD)
  daily_sequence: number
  total: string             // decimal as string
  items?: SaleItem[]        // populated on show, NOT on index
  created_at: string
  updated_at: string
}

export interface SaleLineItemPayload {
  product_id: number | null
  service_id: number | null
  quantity: number
}

export interface SalePayload {
  client_id: number
  sale_date: string         // YYYY-MM-DD
  items: SaleLineItemPayload[]
}

export interface SaleListParams {
  client_id?: number
  date_from?: string
  date_to?: string
  per_page?: number
}
```

### Zod schema

```ts
// apps/web/src/schemas/sale.ts
import { z } from 'zod'

// Mirrors StoreSaleRequest. XOR product_id/service_id enforced via .refine().
const lineItemSchema = z.object({
  product_id: z.coerce.number().int().positive().nullable(),
  service_id: z.coerce.number().int().positive().nullable(),
  quantity:   z.coerce.number().int().min(1, { message: 'Quantity must be at least 1' }),
}).refine(
  (v) => (v.product_id !== null) !== (v.service_id !== null),
  { message: 'Each line must be either a product or a service' }
)

export const saleSchema = z.object({
  client_id: z.coerce.number().int().positive({ message: 'Client is required' }),
  sale_date: z.string().min(1, { message: 'Sale date is required' }),
  items:     z.array(lineItemSchema).min(1, { message: 'At least one line item is required' }),
})

export type SaleFormValues = z.infer<typeof saleSchema>
```

---

## 8. Error Matrix

| Status | Origin                                          | Response body                                                                                                              | Frontend handling                                                                                                                                                                                                                              |
|--------|-------------------------------------------------|----------------------------------------------------------------------------------------------------------------------------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| 401    | Any endpoint                                    | `{"message":"Unauthenticated."}`                                                                                           | axios interceptor (from auth-sanctum) clears `auth.user`, redirects to `/login`. No toast.                                                                                                                                                     |
| 404    | GET `/api/sales/{id}`                           | `{"message":"No query results for model [App\\Models\\Sale] 42"}`                                                          | Detail Dialog `fetch()` rejects; show inline "Sale not found" message inside the Dialog; user closes; `list()` re-runs to refresh stale rows.                                                                                                  |
| 422    | POST — `StoreSaleRequest` validation failure    | `{"message":"The given data was invalid.","errors":{"client_id":["..."],"items.0.quantity":["..."]}}`                      | `SaleCreateSheet` Vee-Validate `setErrors(error.response.data.errors)` paints per-field inline errors. Top-level `submitError` for the general message.                                                                                        |
| 422    | POST — `InsufficientStockException` (Rule c)    | `{"message":"...","errors":{"items.0.quantity":["Insufficient stock for Widget Pro (have 1, need 2)"]}}`                  | Same as above — the line-item-targeted error highlights the offending quantity input in the dynamic line-items section. The user changes quantity or removes the line.                                                                         |
| 422    | POST — `ThreeClientsCapExceededException` (b)   | `{"message":"...","errors":{"items.0.product_id":["Product Widget Pro already sold to 3 distinct clients today"]}}`        | Per-field error on the product selector of the offending line. The user must remove that product line (or wait a day, or choose a different product).                                                                                          |
| 422    | POST — service.required_product missing         | `{"message":"...","errors":{"items.1.service_id":["Service requires product Widget Pro which is no longer available"]}}`   | Per-field error on the service selector. Edge case: the service's required product was hard-deleted between page load and submit. User removes the service line.                                                                               |
| 422    | POST — `client_id` references soft-deleted client | `{"message":"...","errors":{"client_id":["The selected client is invalid."]}}`                                            | Default `exists:clients,id` rule (without `withTrashed`) rejects soft-deleted clients at the input layer. Per-field error on the client select. Frontend re-fetches clients dropdown to drop the stale entry.                                  |
| 500    | POST — DB deadlock, lock timeout, anything unexpected | `{"message":"Server Error"}`                                                                                          | Top-level `submitError` in SaleCreateSheet: "Could not create sale. Please try again." User clicks Submit again. The next attempt acquires fresh locks (per ADR-7, no deadlocks expected; if they happen, retry succeeds).                     |
| 500    | GET — DB connection dropped, etc.               | `{"message":"Server Error"}`                                                                                          | `salesStore.error = 'Failed to load sales'`. SalesView shows the top-level error banner above the grid with a Retry button (same pattern as entity-crud ProductsView).                                                                         |

---

## 9. Risks

| # | Risk                                                                                              | Severity   | Mitigation                                                                                                                                                                  |
|---|---------------------------------------------------------------------------------------------------|------------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| 1 | Deadlocks under concurrent sales with overlapping product sets                                    | LOW        | ADR-7: always lock products in `id ASC` order. Structurally eliminates the deadlock vector.                                                                                 |
| 2 | High concurrency contention (10+ concurrent sales/sec)                                            | OUT OF SCOPE | Demo scale = 1 user, sequential clicks. Documented as future scalability concern. Mitigation if it arrives: shard locks per (client, product) and consider optimistic retry. |
| 3 | N+1 query on list endpoint (eager-loading `items` for every row)                                  | LOW        | The index endpoint does NOT eager-load `items` — only the show endpoint does. Index payload is small (header data only). Frontend Detail Dialog calls `show` for full record. |
| 4 | Large line-item count UX (sale with 20+ items in a Sheet — scroll fatigue)                        | LOW        | Typical sale is 1–5 items. Acceptable; if a future demo needs 50+ items, consider a master-detail UX. Out of scope.                                                          |
| 5 | `decimal(10,2)` arithmetic drift (floating-point subtotal computation)                            | MEDIUM     | Service uses `bcmul()` for subtotal computation (BCMath, arbitrary precision). Stored as `decimal(10,2)`. Frontend computes display-only totals via `parseFloat`; submit sends nothing computed (Service is authoritative). |
| 6 | TOCTOU race on `daily_sequence` if two concurrent sales for same (client, day)                    | LOW        | ADR-4: `lockForUpdate()` on the count query serialises writers. DB unique index `(client_id, sale_date, daily_sequence)` is the backstop.                                   |
| 7 | Soft-deleted client/product/service breaks historical sale rendering                              | MEDIUM     | ADR-8 (`withTrashed()` eager-loads) + ADR-5 (snapshot columns). Tested in the feature suite.                                                                                |
| 8 | Domain exceptions not rendered as 422 (default exception handler returns 500)                     | MEDIUM     | Each domain exception implements `Renderable` and returns a `JsonResponse` with status 422 + Laravel-shaped `{message, errors}` body. Alternative: register handlers in `bootstrap/app.php`. |
| 9 | Frontend submits stale product list (product was soft-deleted between page load and submit)       | LOW        | `client_id`/`product_id`/`service_id` `exists` rules in `StoreSaleRequest` reject. Frontend refreshes dropdown on Sheet open.                                              |
| 10 | Sidebar discovery: AppSidebar has NO Sales placeholder; design must ADD nav item, not enable     | INFO       | Documented in section 6. Tasks phase will say "ADD navItems entry", not "enable existing entry". Trivial 1-line code change.                                                |

---

## 10. Out of Scope

Explicit list of what `sales-engine` does NOT cover. Each excluded item has a defensible WHY recorded in the proposal:

- **Sale edit / update / PATCH endpoint** — sales are immutable (ADR-9).
- **Sale cancellation / refund / reversal sale** — defer to a follow-up `sales-cancellation` change that introduces a `POST /api/sales/{id}/cancel` emitting a reversal entry. Out of scope here.
- **Sale soft-delete (DELETE endpoint)** — sales are append-only (ADR-9).
- **Discounts, promotions, coupon codes** — not in brief; pricing engine is its own concern.
- **Tax computation (VAT, sales tax, multi-jurisdiction)** — not in brief.
- **Multi-currency, currency conversion** — not in brief; `decimal(10,2)` assumed single-currency.
- **PDF / CSV / Excel export** — not in brief; pure UI feature.
- **Dashboard charts, sales analytics, KPI cards** — belongs to a separate `dashboard` change that consumes sales data.
- **Real-time stock notifications (websockets, SSE)** — overkill for demo.
- **Retry queues for high-contention failures** — pessimistic locking is sufficient at demo scale (ADR-4).
- **Audit log of who created each sale (user_id)** — out of scope; the `users` table exists but sales don't carry a creator FK in this MVP. Could be added later with one column.
- **Inventory adjustments outside of sales (manual stock increment / decrement endpoint)** — products already have a CRUD endpoint that allows direct stock edits via PATCH; that is sufficient.
- **Bulk sale import (CSV upload of historical sales)** — not in brief.
- **Sale templates / recurring sales** — not in brief.
- **Per-sale shipping address, billing address, fulfilment status** — out of scope; sales are point-in-time transactions, not orders.
- **AG Grid master-detail expansion for line items** — requires AG Grid Enterprise; the Detail Dialog covers the use case (ADR-12).

---

## 11. Open Questions

- [ ] **None blocking.** All 12 ADRs are closed; all 4 business rules are specified end-to-end (where they live, how they fail, what HTTP they return); the data model is complete with FK behavior, indexes, and CHECK constraints; the Service algorithm is pseudocoded step-by-step; the frontend tree is laid out with reused vs. new components; the error matrix covers 401/404/422/500. Specs and tasks phases can proceed.
