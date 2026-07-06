# Explore — entity-crud

## User Decisions (CLOSED 2026-06-29)

These decisions are **final** and were closed by the user after reading the official challenge PDF and reviewing the tradeoffs below. The original options analysis is preserved for traceability and interview defense.

| # | Decision | Choice |
|---|----------|--------|
| 1 | **Entity scope** | 3 entities only: **Clients, Products, Services**. Sales is FULLY OUT — deferred to `sales-engine` (both read and write). |
| 2 | **Backend approach** | Laravel acts as the "Mocked API" per PDF. **Thin controllers + Eloquent direct**. NO Service layer, NO transactions, NO `lockForUpdate()` in entity-crud. (Service layer is reserved for `sales-engine`, where R1–R5 business rules live.) |
| 3 | **API path naming** | `/api/clients` (NOT `/api/customers`) — preserves domain language ("3 clients per day" rule). Model stays `Client`, table `clients`. |
| 4 | **Form presentation** | shadcn-vue **`Sheet`** (slide-over panel). NOT dedicated routes — AG Grid stays visible behind the sheet. |
| 5 | **Navigation** | Build **`AppSidebar`** (280px ↔ 64px collapsible per `DESIGN.md`) inside entity-crud. NOT deferred to `dashboard`. |
| 6 | **Delete strategy** | **Soft delete** (`SoftDeletes` trait on all 3 models). |
| 7 | **State management** | **Pinia store per entity** — `useClientsStore`, `useProductsStore`, `useServicesStore`. NOT a generic CRUD composable/store. |
| 8 | **Demo data** | **10–15 records per entity** (enough to demonstrate AG Grid sort/filter/pagination). |
| 9 | **Auth** | All CRUD endpoints behind `auth:sanctum` (wiring already in place from `auth-sanctum`). |
| 10 | **No optimistic UI** | Wait for server response on every CRUD operation. Server-confirmed only. |
| 11 | **Validation** | Zod on the SPA (UX layer) + FormRequest on the API (business layer). Independent; no schema sharing. |
| 12 | **AG Grid** | Community, client-side row model. NO custom column renderers beyond what AG Grid ships natively. |

**Interview-defense posture**: choices favor *explicit over clever* and *simple over generic*. Every decision must answer "why this, not that?" with a concrete reason — see Options Considered below.

---

## Current State

### What `auth-sanctum` (completed 2026-06-29) delivered

The following already exists and entity-crud sits ON TOP of it:

**Backend (`apps/api/`)**
- `app/Http/Controllers/Api/AuthController.php` — 3-method thin controller (login, logout, user). Established the controller convention: `app/Http/Controllers/Api/` namespace, thin methods, FormRequest injection.
- `app/Http/Requests/LoginRequest.php` — established FormRequest pattern.
- `bootstrap/app.php` — `$middleware->statefulApi()` already set; ALL future `/api/*` routes are stateful by default.
- `config/cors.php` — `supports_credentials: true`, `allowed_origins: ['http://localhost:5173']`. Entity-crud endpoints inherit this CORS config automatically.
- `routes/api.php` — has `GET /health` (open), `POST /login` (open), `GET /user` and `POST /logout` (auth:sanctum group). Entity-crud adds new route groups here.
- `database/migrations/` — only `users`, `sessions`, `cache`, `jobs`, and `personal_access_tokens` tables exist. **No entity tables yet**.
- `app/Models/User.php` — standard model. `$hidden = ['password', 'remember_token']`.
- `composer.json` — Laravel 11, Sanctum 4, PHP 8.2, PHPUnit 11. **No additional packages needed for CRUD**.

**Frontend (`apps/web/src/`)**
- `api/client.ts` — single axios instance, `baseURL: ''` (relative — Vite proxies to api), `withCredentials: true`, 401 interceptor, `silent` flag for guard probe.
- `stores/auth.ts` — `useAuthStore` (user, login, logout, fetchUser). Entity stores will follow the same Pinia composition-style pattern.
- `router/index.ts` — 3 routes: `/` (redirect), `/login` (public), `/dashboard` (auth-required). Entity-crud adds `/clients`, `/products`, `/services`, `/sales` routes here.
- `types/user.ts` — `User { id, name, email }`. Entity-crud adds 4 more type files.
- `schemas/login.ts` — Zod schema. Entity-crud adds per-entity Zod schemas.
- `views/DashboardView.vue` — placeholder. `dashboard` change replaces it later.
- `components/ui/` — `button/`, `card/`, `input/`, `label/` installed. More shadcn-vue components will be needed (dialog, data-table, form, select, badge, etc.).
- `package.json` — already has `ag-grid-vue3 ^36`, `ag-charts-vue3 ^14`, `vee-validate`, `@vee-validate/zod`, `zod`, `axios`, `vitest`, `@testing-library/vue`. **All critical dependencies for entity-crud are already installed**.

**Design system** (`app.css`) — Tailwind v4 `@theme` with all MD3 tokens: colors, typography, spacing, rounded. Classes like `text-on-surface`, `bg-surface-container`, `text-error`, `gap-md`, `p-lg` are available for entity views.

---

## Scope (RECONCILED with User Decisions 2026-06-29)

### What entity-crud covers

1. **Clients** — CRUD (list, show, create, edit, soft-delete). Soft-delete via `SoftDeletes`.
2. **Products** — CRUD (list, show, create, edit, soft-delete) + `stock` integer field. Soft-delete via `SoftDeletes`.
3. **Services** — CRUD (list, show, create, edit, soft-delete) + nullable FK `required_product_id`. Soft-delete via `SoftDeletes`.
4. **Navigation shell** — `AppLayout.vue` + `AppSidebar.vue` (280px ↔ 64px collapsible per `DESIGN.md`). Links: Dashboard (placeholder), Clients, Products, Services.

> **Sales is FULLY OUT** of entity-crud (decision #1). No Sale migration, no Sale model, no `/api/sales` route, no `SalesView.vue`. The entire Sale entity — including its read-only listing — moves to `sales-engine`. Rationale: cleaner change boundary (Sales is the domain where transactional business rules live, so its schema, model, controller, and views all belong together in `sales-engine`).

### What entity-crud does NOT cover (deferred)

| Concern | Deferred to |
|---------|-------------|
| Sales schema (migration, model, FK, polymorphic `saleable`) | `sales-engine` |
| `GET /api/sales` read endpoint and `SalesView.vue` | `sales-engine` |
| `POST/PUT/DELETE /api/sales` + business rule enforcement | `sales-engine` |
| `daily_sequence` computation, 3-client/day rule, stock decrement | `sales-engine` |
| **Domain Service layer** (`app/Domain/.../Services/`) | `sales-engine` (entity-crud is thin controllers + Eloquent direct — decision #2) |
| **DB transactions, `lockForUpdate()`** | `sales-engine` (no concurrency hazards in simple CRUD) |
| Dashboard KPI cards, charts (AG Charts), summary metrics | `dashboard` |
| Reporting, export (CSV/PDF) | `reporting` (if planned) |
| Role-based access control beyond "must be authenticated" | Not in scope |
| Soft-delete restore UI / `withTrashed` admin view | Not in scope (`deleted_at` column exists; UI is reserved for a future polish change) |
| Multi-tenant/multi-user data isolation | Not in scope (single-user demo) |
| Server-side AG Grid pagination | Out of scope (client-side only — decision #12) |
| Generic CRUD composable / base store abstraction | Out of scope (3 explicit stores — decision #7) |
| Optimistic UI updates | Out of scope (server-confirmed only — decision #10) |

---

## Entity Shape (RECONCILED 2026-06-29)

> Per decision #3, the API path, model name, table name, and FK column all use **`client(s)`** — not `customer`. Decision #6 adds `SoftDeletes` (`deleted_at` nullable timestamp) on all 3 tables.

### 1. Clients (`clients` table, `Client` model)

| Field | Type | Notes |
|-------|------|-------|
| id | bigint PK | auto-increment |
| name | string | required, 2–100 chars |
| email | string nullable | optional contact |
| phone | string nullable | optional |
| created_at | timestamp | auto |
| updated_at | timestamp | auto |
| deleted_at | timestamp nullable | `SoftDeletes` |

Minimal viable — the challenge doesn't specify client fields explicitly. Name is required; contact info is optional. No address needed for sales demo.

### 2. Products (`products` table, `Product` model)

| Field | Type | Notes |
|-------|------|-------|
| id | bigint PK | auto-increment |
| name | string | required |
| description | text nullable | optional |
| price | decimal(10,2) | required, ≥ 0 |
| stock | integer | required, ≥ 0; decremented on sale by `sales-engine` |
| created_at | timestamp | auto |
| updated_at | timestamp | auto |
| deleted_at | timestamp nullable | `SoftDeletes` |

`stock` is the critical field — `sales-engine` will decrement it atomically inside a transaction. Entity-crud allows admins to SET initial stock via create/edit forms.

### 3. Services (`services` table, `Service` model)

| Field | Type | Notes |
|-------|------|-------|
| id | bigint PK | auto-increment |
| name | string | required |
| description | text nullable | optional |
| price | decimal(10,2) | required, ≥ 0 |
| required_product_id | bigint nullable FK → products | nullable; `onDelete('set null')`; if set, service requires that product's stock (enforced by `sales-engine`) |
| created_at | timestamp | auto |
| updated_at | timestamp | auto |
| deleted_at | timestamp nullable | `SoftDeletes` |

`required_product_id` is the cross-entity dependency. When `sales-engine` processes a service sale, it checks `service.required_product_id` and decrements that product's stock.

### Sales (NOT in entity-crud — deferred to `sales-engine`)

The Sales schema, model, FK to `clients`, polymorphic `saleable` relationship, `daily_sequence` column, and `sold_at` date column are all defined and owned by the `sales-engine` change. Entity-crud does not create any sales-related table, model, route, or view.

---

## Relationships (defined in this change)

```
clients
  └─ (will be referenced by sales — defined in sales-engine)

products
  └─ has many services (as required_product — inverse: service.required_product_id)
  └─ (will be referenced by sales — defined in sales-engine)

services
  └─ belongs to product (optional, via required_product_id)
  └─ (will be referenced by sales — defined in sales-engine)
```

---

## Options Considered

### Option A: Polymorphic vs Separate FK Columns for Sales

**Context**: A sale is either for a Product OR a Service. How to model this in the DB?

#### Option A1: Polymorphic (`saleable_type` + `saleable_id`)

```sql
-- sales table
saleable_type VARCHAR  -- 'App\Models\Product' | 'App\Models\Service'
saleable_id   BIGINT
```

- Pros: one sales table handles any "sellable" type; adding a 3rd type (e.g. `Subscription`) in the future requires no migration; Laravel Eloquent has first-class `morphTo()` / `morphMany()` support.
- Cons: `saleable_type` stores a PHP class string — brittle across refactors (renaming the model breaks historical data); can't use a proper DB-level FK constraint on polymorphic columns (Postgres doesn't support it); querying "all sales with their product/service info" requires a UNION or eager-load — slightly more complex SQL.
- Effort: Low (Eloquent handles most of it)

#### Option A2: Separate nullable FK columns

```sql
-- sales table
product_id  BIGINT NULL FK → products
service_id  BIGINT NULL FK → services
-- constraint: exactly one of (product_id, service_id) must be non-null
```

- Pros: real DB-level FK constraints with cascades; simpler JOIN queries; no PHP class strings in DB; type-safe at the DB layer.
- Cons: violates open/closed — adding a 3rd type requires a new nullable column and a DB migration; CHECK constraint `((product_id IS NULL) != (service_id IS NULL))` is needed but some ORMs don't generate it automatically; Eloquent doesn't have a built-in abstraction for "exactly one of".
- Effort: Low (straightforward migration + model)

#### Recommended: Option A1 (Polymorphic)

Rationale: Laravel is designed around polymorphic relationships — `morphTo`/`morphMany` are idiomatic and well-documented. The "PHP class string" concern is addressed by registering morph aliases in `AppServiceProvider` (e.g. `Relation::morphMap(['product' => Product::class, 'service' => Service::class])`), which decouples the stored string from the class name. This is the defensible interview answer: "we used Laravel's polymorphic association with a morph map so refactors don't break historical data."

---

### Option B: AG Grid Pagination Strategy

**Context**: AG Grid is already installed. The question is whether to use client-side or server-side pagination for the four entity list views.

#### Option B1: Client-side pagination (load all rows at once)

- Pros: simplest backend (no pagination params needed); sorting and filtering handled entirely in AG Grid without extra API calls; no UX flicker on sort/filter change; appropriate when row counts are small (< 1,000).
- Cons: not scalable to large datasets; bad UX if thousands of rows; memory pressure on large result sets.
- Effort: Very Low (just return `response()->json($collection)`)

#### Option B2: Server-side pagination (AG Grid `infinite` or `serverSide` row model)

- Pros: scales to millions of rows; backend controls data access; proper separation of concerns.
- Cons: requires implementing offset/limit (or cursor) params on every API endpoint; AG Grid `serverSide` row model requires AG Grid Enterprise license (infinite scroll/row model is Community but requires specific datasource config); more backend code per entity.
- Effort: Medium

#### Option B3: Client-side pagination ONLY for demo, with pagination-ready API

- A middle path: implement `GET /api/products?per_page=100` support at API layer (Laravel's `paginate()`) returning a `LengthAwarePaginator` JSON, but the AG Grid in the frontend loads ALL records (ignores pagination, treats it as client-side). This means the API is ready for server-side if needed without frontend complexity now.
- Effort: Low (Laravel `paginate()` is one line)

#### Recommended: Option B3 for this change

Rationale: The challenge has 4 entities that will have demo-scale data (tens, maybe hundreds of rows). Client-side handling in AG Grid is perfectly appropriate and far simpler to implement. However, using Laravel's `paginate()` in the API (which returns `data`, `meta.total`, `links`) is low-overhead and demonstrates awareness of scalability — it's a defensible interview point: "the API supports server-side pagination but the SPA loads all demo data client-side, and switching to serverSide row model is a frontend-only change." Recommended `per_page` default: 200 (enough to hold all demo data).

---

### Option C: Eloquent vs Query Builder vs Raw SQL for Read Endpoints

**Context**: AG Grid list views need all rows with related data (e.g., Sales needs customer name + product/service name).

#### Option C1: Eloquent with eager loading (`with()`)

```php
Product::with('sales')->paginate(200);
Sale::with(['customer', 'saleable'])->paginate(200);
```

- Pros: idiomatic Laravel; models enforce `$hidden`, `$casts`, custom accessors; `with()` prevents N+1; easy to extend with scopes.
- Cons: slightly more memory overhead than raw SQL; `with('saleable')` on a polymorphic relation creates two queries internally (one per morph type).
- Effort: Very Low

#### Option C2: Query Builder (`DB::table('products')->...`)

- Pros: more control over JOINs; can produce a flatter result set; faster than Eloquent for simple reads.
- Cons: loses model `$hidden` / `$casts` / accessors; Laravel Resources don't work without models; harder to maintain as schema evolves.
- Effort: Low

#### Option C3: Raw SQL

- Pros: maximum control; optimal queries.
- Cons: completely non-idiomatic for a Laravel challenge; no ORM benefits.
- Effort: Medium (writing + maintaining SQL strings)

#### Recommended: Option C1 (Eloquent with eager loading)

Rationale: The challenge is a frontend engineer assessment — the backend is supporting infrastructure. Eloquent is the correct tool for a Laravel app of this scale. The N+1 problem is avoided with `with()`. Interview defense: "Eloquent with eager loading is the right abstraction here — we'd only drop to query builder if we hit a profiling bottleneck, which won't happen at demo data scale."

---

### Option D: API Response Format — Resource Collections vs Plain JSON

**Context**: Should API responses use Laravel API Resources (`JsonResource`, `ResourceCollection`) or plain `response()->json($collection)`?

#### Option D1: Plain `response()->json($model->toArray())`

- Pros: zero boilerplate; works for demos.
- Cons: no control over which fields are exposed (respects `$hidden` but doesn't allow per-endpoint projection); no transformation layer (e.g. formatting `price` as decimal string vs float); adding fields later requires controller changes.
- Effort: Very Low

#### Option D2: Laravel API Resources (`JsonResource` + `ResourceCollection`)

```php
// app/Http/Resources/ProductResource.php
class ProductResource extends JsonResource {
  public function toArray($request): array {
    return [
      'id' => $this->id,
      'name' => $this->name,
      'price' => number_format($this->price, 2), // explicit formatting
      'stock' => $this->stock,
    ];
  }
}
```

- Pros: explicit control over shape; transformation layer between DB and API; consistent with project standards (proposal says "API responses via Resources in `app/Http/Resources/`"); easier to add conditional fields (`$this->when(...)`) without changing controller code; Resource wraps responses in `{"data": ...}` by default.
- Cons: more files (1 Resource per entity); `{"data": [...]}` wrapper requires frontend to destructure `response.data.data` which is slightly awkward.
- Effort: Low (but 4× files)

#### Recommended: Option D2 (API Resources) — but with `withoutWrapping()`

Rationale: the project standards config (`openspec/config.yaml`) explicitly says "API responses via Resources in `app/Http/Resources/`". We follow that. To avoid the double-`data` nesting, call `JsonResource::withoutWrapping()` in `AppServiceProvider`, so the response is `response()->json(ProductResource::collection($products))` and the frontend receives a JSON array directly. This satisfies both the standard and the DX requirement.

---

### Option E: Optimistic UI Updates vs Server-Confirmed

**Context**: When a user creates, edits, or deletes a Customer/Product/Service, does the UI update immediately (optimistic) or wait for the server response?

#### Option E1: Optimistic Updates

- Pros: feels instant; good UX on high-latency connections.
- Cons: requires rollback logic on server error; complex with Pinia (must track "pending" state); AG Grid row data must be locally mutated then reconciled.
- Effort: High

#### Option E2: Server-Confirmed Updates

- Submit → wait for 200/201/204 → refresh list data → update UI.
- Pros: always consistent with server state; simpler code; no rollback needed; AG Grid `api.setRowData()` or `api.applyTransaction()` updates cleanly.
- Cons: 100–300ms perceived delay on successful operations.
- Effort: Low

#### Recommended: Option E2 (Server-Confirmed)

Rationale: The business rules (stock decrement, 3-client/day check) happen server-side. An optimistic update for "create sale" would succeed locally then fail server-side (e.g., stock = 0) — requiring a rollback. For consistency across all four entities, server-confirmed is the correct default. Interview defense: "Optimistic updates make sense when you can guarantee idempotency and instant rollback UX. Sales creation can fail after client-side 'success' (stock-out, business rule violation) — we can't optimistically lie to the user about a sale that might not persist."

---

### Option F: Form Presentation — Modal/Drawer vs Dedicated Route

**Context**: Where do create/edit forms live — in an inline modal/drawer on the list page, or on a separate route (e.g., `/products/new`, `/products/:id/edit`)?

#### Option F1: Modal/Drawer (inline)

- Pros: list context stays visible; fewer route transitions; common pattern in enterprise data tools; AG Grid can open a drawer without unmounting the grid.
- Cons: more complex state management (modal open/close, which row is being edited); AG Grid's cell editing conflicts with external modals if not configured carefully; harder to deep-link to "edit product 42".
- Effort: Medium

#### Option F2: Dedicated Routes (`/products/new`, `/products/:id/edit`)

- Pros: deep-linkable; clean separation of concerns; easy to implement with Vue Router; back button works correctly; easier to implement full-page form without worrying about AG Grid interaction.
- Cons: full page navigation feels heavy for quick edits; loses list context.
- Effort: Low

#### Option F3: Slide-over Panel (drawer/side-sheet) via shadcn-vue `Sheet`

- A specific modal variant: a side panel slides in over the list. The list remains visible in the background. Sheet is available in shadcn-vue.
- Pros: enterprise-standard pattern (similar to Salesforce, HubSpot, LinearDB); list context visible; AG Grid grid not unmounted.
- Cons: shadcn-vue `Sheet` component not yet installed (needs `pnpm dlx shadcn-vue@latest add sheet`); slightly more component plumbing than a dedicated route.
- Effort: Low-Medium

#### Recommended: Option F3 (Slide-over/Sheet) — but user confirmation needed

This is one of the **blocking open questions** (see §7). The interview panel will see the UI; it must look intentional. A slide-over is the most "enterprise SPA" presentation, consistent with the DESIGN.md "enterprise sales tool" aesthetic. If the user prefers dedicated routes (simpler, faster), that's defensible too. We cannot pick silently here.

---

### Option G: One Composable Per Resource vs Generic CRUD Composable

**Context**: Each entity (Customer, Product, Service, Sale) needs list/create/update/delete operations. How to organize the Vue 3 composable layer?

#### Option G1: One composable per resource (`useCustomers.ts`, `useProducts.ts`, etc.)

```typescript
// src/composables/useProducts.ts
export function useProducts() {
  const products = ref<Product[]>([])
  async function list() { ... }
  async function create(data: ProductInput) { ... }
  // ...
  return { products, list, create }
}
```

- Pros: explicit typing per entity; easy to add entity-specific logic (e.g., Products needs stock-aware filtering); straightforward to test; no abstraction overhead.
- Cons: 4× repeated boilerplate; if the fetch-list pattern changes, must update 4 files.
- Effort: Low (but repetitive)

#### Option G2: Generic CRUD composable

```typescript
// src/composables/useCrud.ts
export function useCrud<T>(endpoint: string) {
  const items = ref<T[]>([])
  async function list() { const res = await client.get(endpoint); items.value = res.data }
  async function create(data: Partial<T>) { ... }
  // ...
  return { items, list, create }
}

// usage
const { items: products, list, create } = useCrud<Product>('/api/products')
```

- Pros: DRY; single place to update if the API contract changes.
- Cons: generic composables lose entity-specific type safety without careful typing; harder to add entity-specific methods (e.g., `Products` might need `updateStock(id, qty)`); abstraction can obscure what's happening — interviewers may see it as over-engineering for 4 entities.
- Effort: Medium (getting generics right with TS strict)

#### Recommended: Option G1 (per-resource composables) — with a shared base pattern

Use one composable per entity, but follow a consistent internal structure (list, get, create, update, remove). If they all look similar, a reviewer sees "they know the pattern" without the over-abstraction risk. If there's a 5th entity later, the pattern is clear. Interview defense: "Four entities with potentially divergent logic (sales has business rules, products have stock) don't benefit from premature generalization — we favored explicit over clever."

---

### Option H: Pinia Store Per Entity vs One Shared Resources Store

**Context**: Where does entity state live in Pinia?

#### Option H1: Pinia store per entity

```typescript
// stores/customers.ts — useCustomersStore
// stores/products.ts — useProductsStore
// stores/services.ts — useServicesStore
// stores/sales.ts — useSalesStore
```

- Pros: clear boundaries; each store manages its own `loading`, `error`, `items` state; consistent with how `useAuthStore` is structured.
- Cons: 4 stores × similar structure; no shared cache invalidation across stores.
- Effort: Low

#### Option H2: One `useEntitiesStore` with namespaced slices

- Pros: shared cache management; easier cross-entity queries.
- Cons: monolithic Pinia store grows unwieldy; TypeScript type inference for dynamic keys is messy.
- Effort: Medium

#### Recommended: Option H1 (store per entity)

Rationale: follows the same pattern as `useAuthStore`. Pinia in composition style is lightweight — 4 stores is not overhead, it's organization. Cross-store access (`useSalesStore` calling `useProductsStore()` for dropdowns) works natively in Pinia. Interview defense: "Pinia's design encourages granular stores — it's not Redux where one giant store is the pattern. One store per bounded domain is idiomatic."

---

### Option I: Zod Schemas — Client-Only vs Shared via JSON Schema

**Context**: Validation schemas exist on both client (Zod) and backend (FormRequest rules). Should they be kept separate, or should we generate Zod from JSON Schema shared from the backend?

#### Option I1: Client-only Zod, backend FormRequest independently

- Both independently declare the same rules (`required`, `email`, `min`, etc.).
- Pros: zero build complexity; each layer has its own validation language (Zod vs Laravel's validation rules are syntactically incompatible anyway).
- Cons: rule drift is possible — someone adds `unique:products,name` to the backend and forgets the frontend; but the frontend will catch the backend 422 response and show it as a server error.
- Effort: Very Low

#### Option I2: JSON Schema as source of truth, generate Zod

- Backend exposes a JSON Schema endpoint; frontend generates Zod schemas via `zod-from-json-schema` or similar.
- Pros: single source of truth for rules.
- Cons: requires a JSON Schema endpoint on Laravel; requires a code-gen step or runtime generation; added complexity for 4 entities in a demo.
- Effort: High

#### Recommended: Option I1 (independent schemas, server errors as fallback)

Rationale: the Vee-Validate + Zod client schema handles UX-level validation (required, format). The FormRequest handles business-level validation (uniqueness, stock availability). They serve different purposes. The frontend's Zod schema is a first line of defense, not a contract mirror. Server 422 responses display via the `submitError` pattern established in `LoginView`. Interview defense: "Shared schema generation adds a build pipeline for a rule that's better stated: client validates UX, server validates business logic. They're complementary, not redundant."

---

### Option J: Soft Delete vs Hard Delete

**Context**: When an admin deletes a Customer/Product/Service, should it be physically removed or soft-deleted?

#### Option J1: Hard delete

- `DELETE /api/products/1` → `$product->delete()` → row is gone.
- Pros: simpler; no `SoftDeletes` trait needed; no `withTrashed()` queries.
- Cons: if a Product has historical Sales, deleting it orphans those sales records; the Sales table's FK would cascade-delete or fail (depending on constraint); no audit trail.
- Effort: Very Low

#### Option J2: Soft delete (Laravel `SoftDeletes` trait)

- Adds `deleted_at` column to each entity table; `delete()` sets `deleted_at`; Eloquent auto-excludes soft-deleted rows from queries.
- Pros: historical sales remain intact (Product still exists, just hidden from the active list); audit trail; easy to restore.
- Cons: more complex queries (must remember `withTrashed()` when needed); 4 more columns in migrations; `DELETE /api/products/1` needs to handle "can't delete a product with active sales" logic (or soft-delete it).
- Effort: Low (trait + migration column)

#### Option J3: Restrict delete (prevent deletion if referenced)

- Attempt delete → check for related Sales → if any, return 422 with "Cannot delete: referenced by sales."
- Pros: data integrity without soft delete complexity; simpler schema.
- Cons: restrictive UX; must implement the check manually (or rely on DB FK constraint violation).
- Effort: Low

#### Recommended: Option J2 (Soft Delete) — but requires user confirmation

This is another **blocking open question** (§6). The choice affects 4 migrations, 4 models, query behavior, and the frontend list UI (show/hide a "deleted" badge, or just don't show deleted records). The "safest" default is soft delete for any entity that is FK-referenced by sales. But hard delete with restrict is simpler and also defensible. We cannot pick silently.

---

## Business Rules (per entity)

### Where rules live (RECONCILED 2026-06-29)

Per **decision #2**, entity-crud has **NO Service layer**. Controllers are thin and call Eloquent directly. The Service layer (and the rules it enforces) belongs entirely to `sales-engine`, where R1–R5 live.

| Rule | Entity | Lives in | Layer |
|------|--------|----------|-------|
| `daily_sequence` — auto-increment per client per day | Sale | `sales-engine` | `SaleService::create()` — `DB::transaction` + `lockForUpdate()` |
| ≤ 3 distinct clients per product per day | Sale | `sales-engine` | `SaleService::create()` — counts distinct `client_id` for the product on that date |
| Service availability requires product stock | Sale | `sales-engine` | `SaleService::create()` — checks `service.required_product_id` → `product.stock > 0` |
| Atomic stock decrement | Sale | `sales-engine` | `SaleService::create()` — `Product::lockForUpdate()->decrement('stock', $qty)` |

**Entity-crud's ONLY validations** (all at the FormRequest layer):
- Client: `name` required (2–100 chars); `email` optional + `email` rule; `phone` optional + string.
- Product: `name` required; `description` optional; `price` required + numeric + ≥ 0; `stock` required + integer + ≥ 0.
- Service: `name` required; `description` optional; `price` required + numeric + ≥ 0; `required_product_id` nullable + `exists:products,id`.
- No rule blocks soft-deleting an entity that is referenced by Sales (Sales lives in `sales-engine`; cross-change FK behavior is `sales-engine`'s concern). Soft-delete (`deleted_at` set) preserves historical Sale rows that reference the now-hidden Product/Service/Client.

---

## API Surface (RECONCILED 2026-06-29)

### Proposed endpoints

All endpoints behind `auth:sanctum`. Per decision #3, the URL segment is `/clients` (domain language); the model is `Client`, table is `clients`. Per decision #6, `DELETE` performs soft-delete (`deleted_at` set; row excluded from default queries).

```
# Clients
GET    /api/clients          → paginated list (per_page=200 default)
POST   /api/clients          → create
GET    /api/clients/{id}     → show (for edit-form pre-fill)
PATCH  /api/clients/{id}     → update (PATCH, not PUT — partial updates idiomatic)
DELETE /api/clients/{id}     → soft-delete

# Products
GET    /api/products         → paginated list
POST   /api/products         → create
GET    /api/products/{id}    → show
PATCH  /api/products/{id}    → update
DELETE /api/products/{id}    → soft-delete

# Services
GET    /api/services         → paginated list (eager-load required_product name)
POST   /api/services         → create
GET    /api/services/{id}    → show
PATCH  /api/services/{id}    → update
DELETE /api/services/{id}    → soft-delete
```

> Sales endpoints (read or write) are NOT defined here — they belong to `sales-engine`.

### Filtering and sorting

- AG Grid handles client-side sorting and filtering for all three entities (decision #12).
- The API does NOT accept sort/filter query params in this change.
- Only `per_page` query param supported (default 200 — enough for demo data).

---

## Frontend Surface (RECONCILED 2026-06-29)

### Router additions

```typescript
// Protected routes (requiresAuth: true by default — guard already wired in auth-sanctum)
{ path: '/clients',  name: 'clients',  component: () => import('@/views/ClientsView.vue') },
{ path: '/products', name: 'products', component: () => import('@/views/ProductsView.vue') },
{ path: '/services', name: 'services', component: () => import('@/views/ServicesView.vue') },
```

`/sales` is added by `sales-engine`. The `AppSidebar` reserves a "Sales" nav slot pointing to a future `/sales` route, but the route itself is not registered in entity-crud.

### Per-entity view structure

Each entity follows this layout pattern:
1. **List View** (e.g., `CustomersView.vue`) — AG Grid Community row data, client-side pagination. Toolbar with "New Customer" button. Row actions: edit (pencil), delete (trash).
2. **Form component** (e.g., `CustomerForm.vue`) — Vee-Validate + Zod. Presented in a Sheet (slide-over) OR dedicated route (see Open Q §3).
3. **Composable** (e.g., `useCustomers.ts`) — handles API calls, exposes `customers`, `loading`, `error`, CRUD methods.
4. **Pinia store** (e.g., `useCustomersStore`) — optional; composable may be sufficient if state doesn't need to be shared across views. This is an **open question** (see Q §4).

### shadcn-vue components needed (not yet installed)

- `sheet` — slide-over panel for create/edit forms
- `dialog` — confirmation dialog for delete
- `badge` — status badges (e.g. product stock level)
- `select` — for `required_product_id` dropdown in Service form
- `form` — wrapper component for Vee-Validate integration (shadcn-vue has a `Form` component that wraps `useForm`)
- `table` — alternative to AG Grid for simpler lists (but AG Grid is already installed and specifically called out in the stack)
- `separator` — layout utility
- `tooltip` — for AG Grid column header explanations

These must be installed via `pnpm dlx shadcn-vue@latest add sheet dialog badge select form separator tooltip` before view development.

### AG Grid configuration notes

AG Grid Community (already installed) supports:
- Client-side sorting and filtering (`filter: true`, `sortable: true` on column defs)
- Row selection (single row click to open edit sheet)
- Column pinning, resizing
- Custom cell renderers (for price formatting, stock level badge, actions column)

AG Grid **does NOT** need `rowModelType: 'serverSide'` for this change (client-side mode is default and sufficient).

---

## Auth Integration

All entity endpoints use `auth:sanctum` middleware. No per-entity authorization (admin-only) — the application is single-user (one seeded admin from `auth-sanctum`). Every authenticated request is authorized to perform all CRUD operations.

The existing `beforeEach` router guard already protects ALL routes where `meta.requiresAuth !== false`. Adding `/clients`, `/products`, `/services` routes without `meta.requiresAuth: false` means they are automatically protected.

---

## Affected Files (RECONCILED 2026-06-29)

**Backend (new)** — 3 entities only:
- `database/migrations/XXXX_create_clients_table.php`
- `database/migrations/XXXX_create_products_table.php`
- `database/migrations/XXXX_create_services_table.php`
- `app/Models/Client.php`
- `app/Models/Product.php`
- `app/Models/Service.php`
- `app/Http/Controllers/Api/ClientController.php`
- `app/Http/Controllers/Api/ProductController.php`
- `app/Http/Controllers/Api/ServiceController.php`
- `app/Http/Requests/StoreClientRequest.php`, `UpdateClientRequest.php`
- `app/Http/Requests/StoreProductRequest.php`, `UpdateProductRequest.php`
- `app/Http/Requests/StoreServiceRequest.php`, `UpdateServiceRequest.php`
- `app/Http/Resources/ClientResource.php`, `ProductResource.php`, `ServiceResource.php`
- `routes/api.php` (modified — add 3 route groups)
- `database/seeders/DatabaseSeeder.php` (modified — seed 10–15 records per entity)
- `tests/Feature/ClientControllerTest.php`, `ProductControllerTest.php`, `ServiceControllerTest.php`

**Frontend (new)** — 3 entities + nav shell:
- `src/types/client.ts`, `product.ts`, `service.ts`
- `src/schemas/client.ts`, `product.ts`, `service.ts` (Zod)
- `src/stores/clients.ts`, `products.ts`, `services.ts` (Pinia)
- `src/views/ClientsView.vue`, `ProductsView.vue`, `ServicesView.vue`
- `src/components/entities/ClientForm.vue`, `ProductForm.vue`, `ServiceForm.vue`
- `src/components/layout/AppSidebar.vue`, `AppLayout.vue` (navigation shell)
- `src/components/ui/sheet/`, `dialog/`, `badge/`, `select/`, `form/`, `separator/`, `tooltip/` (manually created — shadcn-vue CLI does not support Tailwind v4)
- `src/router/index.ts` (modified — 3 new routes, AppLayout wrap)

**No composables** — Pinia stores own all CRUD methods directly (decision #7: explicit > clever; no extra `useClients.ts` indirection layer).

---

## Open Questions (RESOLVED 2026-06-29)

> All blocking questions below were CLOSED by the user. Recorded here for traceability; see the **User Decisions** table at the top for the consolidated answer set.

**1. Sales write scope in entity-crud**
Does `entity-crud` include `POST /api/sales` (sale creation) as a stub endpoint (no business rules, just an insert), OR does ALL sales write logic (including the stub) stay in `sales-engine`?
- If YES (include stub): the Sales form and sale creation flow are in entity-crud; business rules are added later in sales-engine. Risk: the stub may create data that violates business rules once sales-engine enforces them.
- If NO (sales-engine only): entity-crud ships only `GET /api/sales` (read list). A Sales creation UI is deferred. The interviewer will see a read-only Sales grid in entity-crud.
- **Default recommendation**: NO — keep Sale creation in sales-engine, only the list view in entity-crud.

**2. API path naming: `/clients` or `/customers`?**
The domain language says "clients" (see project scope: "3 clients per day"). The proposal downstream changes reference "clients". But the data object in most ORM contexts is a Customer. Which URL is canonical?
- `/api/clients` — matches domain language and downstream change refs
- `/api/customers` — standard CRUD naming, matches the `Customer` model
- **This choice affects migrations, models, routes, composables, and frontend routes**.
- **Default recommendation**: `/api/clients` (matching domain language used in business rules and README) with `Customer` model internally.

**3. Form presentation: Modal/Sheet vs Dedicated Route**
See Option F above. User must confirm whether create/edit forms open as:
- A shadcn-vue `Sheet` (slide-over panel) — enterprise look, AG Grid stays visible
- A dedicated route (`/products/new`, `/products/:id/edit`) — simpler, back button works

**4. Pinia store vs composable only for entity state**
Is a Pinia store needed per entity, or is a local composable (`useProducts.ts`) sufficient?
- Pinia store: entity lists are cached across component mounts (navigating away and back doesn't re-fetch). Better for cross-component state sharing.
- Composable only: list is re-fetched on every view mount. Simpler, but might cause visible flicker on navigation.
- **Default recommendation**: Pinia stores for all 4 entities.

**5. Navigation structure: sidebar vs top nav**
Does the app have:
- A sidebar (fixed 280px, collapsible to 64px — per DESIGN.md) with nav links for Customers, Products, Services, Sales, Dashboard?
- A top navigation bar?
- The answer drives `AppLayout.vue` and `AppSidebar.vue` creation.
- **DESIGN.md explicitly specifies**: "Sidebar: Fixed at 280px ... collapsible to 64px (icon-only)".
- **Default recommendation**: Sidebar layout per DESIGN.md. BUT this is significant new UI work (AppLayout + AppSidebar components). Should this be in entity-crud or in `dashboard`? Another scope question.

**6. Soft delete vs hard delete**
See Option J above. Affects 4 migrations, 4 models, and potentially the AG Grid list UI (show "deleted" badge or hide deleted rows entirely).
- **Default recommendation**: Soft delete (safer for demo data integrity, especially since products are FK-referenced by sales).

**7. Demo data seeding**
How many demo records per entity should the seeder create?
- Minimal (2–3 per entity): faster, less noise.
- Realistic (10–20 per entity): demonstrates AG Grid sorting/filtering better in the interview.
- **Default recommendation**: 10–15 per entity to showcase AG Grid behavior.

---

## Recommended Approach (FINAL 2026-06-29 — confirmed)

**Backend** (3 entities, thin controllers + Eloquent direct, NO Service layer):
- 3 Eloquent models (`Client`, `Product`, `Service`) with `SoftDeletes` trait.
- 3 migrations (`clients`, `products`, `services`), each with `deleted_at` nullable timestamp.
- Thin controllers in `app/Http/Controllers/Api/` — 5 RESTful methods per entity (15 routes total).
- FormRequests for store + update per entity (6 FormRequest classes).
- API Resources for all 3 entities (`withoutWrapping()` in `AppServiceProvider`).
- Laravel `paginate(200)` on list endpoints (interview talking point: API ready for server-side, SPA uses client-side).
- **No Domain Service layer, no transactions, no `lockForUpdate()`** — those belong to `sales-engine`.
- PHPUnit Feature tests per controller (happy paths + auth check + validation errors).
- Seed 10–15 realistic demo records per entity.

**Frontend** (3 entity views + nav shell):
- AG Grid Community client-side for all 3 list views.
- Per-entity Pinia stores (3 stores; each owns `items`, `loading`, `error`, `list`, `get`, `create`, `update`, `remove`).
- **No separate composables layer** — stores call axios directly. Reduces indirection for 3 simple entities.
- Slide-over `Sheet` for create/edit forms (shadcn-vue `Sheet`, manually created).
- `Dialog` for delete confirmation (shadcn-vue `Dialog`, manually created).
- `AppLayout.vue` + `AppSidebar.vue` per `DESIGN.md` (280px ↔ 64px collapsible).
- 3 new router routes added to `src/router/index.ts`.
- Per-entity Zod schemas for form validation.

**Interview defense points**:
- `/api/clients` (domain language) with `Client` model → matches business vocabulary in the PDF ("3 clients per day").
- Thin controllers + Eloquent direct → respects "Mocked API" framing in PDF; Service layer is reserved for `sales-engine` where business rules live (separation of concerns by complexity, not by convention).
- Soft-delete → preserves historical Sales rows (`sales-engine`) that reference soft-deleted Products/Clients/Services.
- API Resources with `withoutWrapping()` → "explicit contract between API and SPA".
- Client-side AG Grid + `paginate(200)` on API → scalability awareness without premature complexity.
- Pinia store per entity → idiomatic Vue 3/Pinia; "Pinia is designed around granular stores, unlike Redux".
- No generic `BaseCrud` composable → "premature abstraction for 3 entities; explicit beats clever in an interview defense".
- No optimistic UI → "demo correctness over perceived speed; consistent UX across all 3 entities; trivial to swap later".
- Sheet over dedicated routes → "AG Grid stays mounted; enterprise SPA pattern (Linear, HubSpot, Salesforce)".

---

## Risks (RECONCILED 2026-06-29)

1. **shadcn-vue CLI Tailwind v4 incompatibility** (confirmed in `auth-sanctum`): the CLI does NOT work on Tailwind v4 projects. All needed shadcn-vue components (`sheet`, `dialog`, `badge`, `select`, `form`, `separator`, `tooltip`) MUST be created manually following the Card/Input/Label/Button pattern established in `auth-sanctum`. Plan: copy the component shells from shadcn-vue's GitHub source and adapt the Tailwind v4 class names by hand.

2. **Service → Product FK constraint**: `services.required_product_id` FK must be nullable with `onDelete('set null')`. If a Product is soft-deleted, the Service row remains valid (Service still exists, just without its required Product link via that FK). Since soft-delete sets `deleted_at` without removing the row, the FK is never actually violated — but the application read path must still tolerate `required_product_id` pointing to a soft-deleted Product (filter trashed in eager-load, or surface in the UI).

3. **AG Grid Community license**: already installed (`ag-grid-vue3 ^36`). Client-side row model is Community (what we need). Server-side row model requires Enterprise. No license issue.

4. **Sidebar collapse persistence**: deciding whether the 280px ↔ 64px state should persist across reloads (localStorage) or reset on each page load is a small UX call to make in `sdd-design`. Default in design: persist via `localStorage`.

5. **PATCH vs PUT**: chose `PATCH` for updates to allow partial payloads. Vue Router/axios handle PATCH natively; FormRequests use `sometimes|` rule prefixes for non-required fields on update.

---

## Ready for Proposal

**YES — all blocking questions are resolved.** The proposal can now be authored with concrete scope, approach, and tradeoffs without further user input.
