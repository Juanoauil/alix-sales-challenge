# Proposal — entity-crud

## Problem

The repository currently has an authenticated Sanctum SPA shell (`auth-sanctum` ✅) — a reviewer can log in as `admin@alix.com` and land on a placeholder `/dashboard`. That's it. The Vue app has no navigation chrome (no sidebar, no app layout), no entity views, no data layer beyond the auth store. The Laravel API exposes only `/api/login`, `/api/logout`, `/api/user` — there are no domain tables, no Eloquent models for the business entities, no CRUD endpoints. AG Grid is installed but unused. Vee-Validate is installed but only the login schema exists.

The PDF challenge requires a working sales tool with **CRUD screens for Clients, Products, and Services**, backed by a "Mocked API". Without those screens — and without the navigation shell that hosts them — the reviewer cannot do anything meaningful with the demo: there is nowhere to click after login. Sales (the central business workflow) cannot be built either, because Sales references Clients, Products, and Services as FKs; the entire transactional layer depends on these three entities existing first.

This change builds the **three core CRUD surfaces** end-to-end: Postgres migrations, Eloquent models, thin Laravel controllers + FormRequests + API Resources, Pinia stores, Vue Router routes, AG Grid list views, slide-over Sheet create/edit forms, and the `AppLayout` + `AppSidebar` navigation shell. After this change, an authenticated user can:

1. Navigate from a collapsible sidebar to `/clients`, `/products`, `/services`.
2. See a populated AG Grid (10–15 seeded rows per entity) with native sort, filter, pagination.
3. Click **New** to open a slide-over Sheet form (Vee-Validate + Zod) and create a record.
4. Click a row to edit it in the same Sheet, pre-filled.
5. Soft-delete a record via a `Dialog` confirmation; the row disappears from the grid (still in DB with `deleted_at` set).

Sales is intentionally OUT — it lives in `sales-engine`, where the transactional business rules (R1–R5: `daily_sequence`, 3-client/day cap, service↔product stock dependency, atomic stock decrement) require a real **Service layer with `DB::transaction` + `lockForUpdate()`**. Entity-crud is the **Mocked API surface** per the PDF: thin controllers + Eloquent direct, no business rules, no transactions. The architectural split mirrors complexity: simple CRUD stays simple; the complex domain gets the heavyweight machinery in its own change.

## Scope

### Backend (`apps/api/`)

- **`database/migrations/XXXX_create_clients_table.php`** (CREATED) — `id`, `name` (string), `email` (string nullable), `phone` (string nullable), `timestamps`, `softDeletes`.
- **`database/migrations/XXXX_create_products_table.php`** (CREATED) — `id`, `name`, `description` (text nullable), `price` (decimal 10,2), `stock` (unsignedInteger), `timestamps`, `softDeletes`.
- **`database/migrations/XXXX_create_services_table.php`** (CREATED) — `id`, `name`, `description` (text nullable), `price` (decimal 10,2), `required_product_id` (foreignId nullable constrained `products` `onDelete('set null')`), `timestamps`, `softDeletes`.
- **`app/Models/Client.php`** (CREATED) — `SoftDeletes` trait; `$fillable = ['name','email','phone']`; `$casts` includes `deleted_at => 'datetime'`.
- **`app/Models/Product.php`** (CREATED) — `SoftDeletes`; `$fillable = ['name','description','price','stock']`; `$casts = ['price' => 'decimal:2', 'stock' => 'integer']`.
- **`app/Models/Service.php`** (CREATED) — `SoftDeletes`; `$fillable = ['name','description','price','required_product_id']`; `belongsTo(Product::class, 'required_product_id')` relation named `requiredProduct`.
- **`app/Http/Controllers/Api/ClientController.php`** (CREATED) — RESTful resource controller (5 methods: `index`, `store`, `show`, `update`, `destroy`). All methods 8–15 lines. Eloquent direct: `Client::paginate(200)`, `Client::create($validated)`, `$client->update($validated)`, `$client->delete()`.
- **`app/Http/Controllers/Api/ProductController.php`** (CREATED) — same shape as `ClientController`.
- **`app/Http/Controllers/Api/ServiceController.php`** (CREATED) — same shape; `index` eager-loads `requiredProduct` to avoid N+1 in the AG Grid.
- **`app/Http/Requests/StoreClientRequest.php`**, **`UpdateClientRequest.php`** (CREATED) — validation rules. Store: `name` required, `email` email|nullable, `phone` string|nullable. Update mirrors with `sometimes|` prefix.
- **`app/Http/Requests/StoreProductRequest.php`**, **`UpdateProductRequest.php`** (CREATED) — Store: `name` required, `description` nullable|string, `price` required|numeric|min:0, `stock` required|integer|min:0.
- **`app/Http/Requests/StoreServiceRequest.php`**, **`UpdateServiceRequest.php`** (CREATED) — Store: `name` required, `description` nullable|string, `price` required|numeric|min:0, `required_product_id` nullable|exists:products,id.
- **`app/Http/Resources/ClientResource.php`**, **`ProductResource.php`**, **`ServiceResource.php`** (CREATED) — explicit `toArray` mappings; `ServiceResource` whenLoaded(`requiredProduct`) shape.
- **`app/Providers/AppServiceProvider.php`** (MODIFIED) — call `JsonResource::withoutWrapping()` in `boot()` so resources don't double-nest under `data`.
- **`routes/api.php`** (MODIFIED) — inside the existing `auth:sanctum` group, register `Route::apiResource('clients', ClientController::class)`, `apiResource('products', ProductController::class)`, `apiResource('services', ServiceController::class)`. Three lines.
- **`database/seeders/DatabaseSeeder.php`** (MODIFIED) — append seed calls: 12 clients via `Client::factory()->count(12)->create()` style (factory) OR direct `Client::create()` arrays; 10 products; 10 services (5 with `required_product_id`, 5 without).
- **`database/factories/ClientFactory.php`**, **`ProductFactory.php`**, **`ServiceFactory.php`** (CREATED) — Faker-backed for reproducible demo data.
- **`tests/Feature/ClientControllerTest.php`**, **`ProductControllerTest.php`**, **`ServiceControllerTest.php`** (CREATED) — per entity: index returns 200 + paginated shape, store creates + returns 201, show returns 200, update mutates + returns 200, destroy soft-deletes + returns 204, all 5 routes return 401 without auth, store/update validation errors return 422.

### Frontend (`apps/web/`)

- **Manual shadcn-vue component creation** (under `apps/web/src/components/ui/`) — `sheet/`, `dialog/`, `badge/`, `select/`, `form/`, `separator/`, `tooltip/`. shadcn-vue CLI does NOT support Tailwind v4 (confirmed in `auth-sanctum`); each component shell is copied from the shadcn-vue GitHub source and adapted to v4 utilities by hand.
- **`src/types/client.ts`**, **`product.ts`**, **`service.ts`** (CREATED) — `Client`, `Product`, `Service` TS interfaces matching the API Resource shape.
- **`src/schemas/client.ts`**, **`product.ts`**, **`service.ts`** (CREATED) — Zod schemas: `clientCreateSchema`, `clientUpdateSchema`, etc. UX-layer validation (required, min/max length, email format, numeric ≥ 0).
- **`src/stores/clients.ts`**, **`products.ts`**, **`services.ts`** (CREATED) — Pinia composition-style stores. Each exposes `items: Ref<Entity[]>`, `loading: Ref<boolean>`, `error: Ref<string|null>`, and async methods `list()`, `get(id)`, `create(payload)`, `update(id, payload)`, `remove(id)`. No separate composable layer — the store IS the data layer.
- **`src/views/ClientsView.vue`**, **`ProductsView.vue`**, **`ServicesView.vue`** (CREATED) — each: page header with title + "New" button; AG Grid with entity-specific column defs; row click opens the Sheet in edit mode; "New" opens the Sheet in create mode; row "Delete" action opens the confirmation Dialog.
- **`src/components/entities/ClientForm.vue`**, **`ProductForm.vue`**, **`ServiceForm.vue`** (CREATED) — Vee-Validate `useForm` wired to the per-entity Zod schema; reused by both create and edit flows (mode-aware via prop); submission calls the store's `create()` or `update()` and emits `success` to close the Sheet.
- **`src/components/layout/AppLayout.vue`** (CREATED) — top-level layout component: `<AppSidebar />` + `<main><RouterView /></main>`. Used by all authenticated routes.
- **`src/components/layout/AppSidebar.vue`** (CREATED) — 280px expanded ↔ 64px collapsed; collapse state persisted via `localStorage`; nav links: Dashboard (`/dashboard`), Clients (`/clients`), Products (`/products`), Services (`/services`), Sales (`/sales` — disabled/grayed out, "coming in sales-engine"); user identity footer; logout action.
- **`src/router/index.ts`** (MODIFIED) — wrap authenticated routes with `AppLayout` as parent route. Add three child routes: `/clients`, `/products`, `/services` (all `requiresAuth: true` by default).
- **`src/views/DashboardView.vue`** (MODIFIED) — minimal — keeps the existing "Welcome, {name}" placeholder; full dashboard is the `dashboard` change. The layout wrap moves nav out of this view.
- **`src/views/ClientsView.spec.ts`** (CREATED) — one Vitest + Vue Testing Library component test per view (3 total): renders grid with mocked items, opens Sheet on "New" click, submits form → calls store's `create()` with correct payload.

### Config / Infrastructure

- **No Docker changes.** Stack stands from `setup-monorepo-docker`.
- **No new runtime dependencies.** AG Grid, Vee-Validate, Zod, axios all installed in `auth-sanctum`. shadcn-vue components are manual (no install step).
- **`README.md`** (MODIFIED) — add **Entities** section: list of CRUD URLs, brief seed-data overview, how to run the migrations + seeders inside Docker (`docker compose exec api php artisan migrate:fresh --seed`).

## Out of Scope

The following are intentionally deferred — flagged so reviewers don't expect them in this change:

- **Sales entity (full)** — `sales-engine`. NO migration, NO model, NO `/api/sales` endpoint, NO `SalesView.vue`. Even read-only Sales listing is `sales-engine`'s job.
- **R1–R5 business rules** — `sales-engine`. `daily_sequence`, 3-client/day cap, service↔product stock dependency, atomic stock decrement. All require `DB::transaction` + `lockForUpdate()`.
- **Domain Service layer** (`app/Domain/.../Services/`) — `sales-engine`. Entity-crud is thin controllers + Eloquent direct (per PDF "Mocked API" framing).
- **Dashboard KPI cards, AG Charts** — `dashboard` change. Sidebar links to `/dashboard` but the page itself stays the auth-sanctum placeholder.
- **Reporting, CSV/PDF export** — out of scope entirely.
- **RBAC, roles, policies** — single-user app; admin sees everything.
- **Soft-delete restore UI / "Show deleted" toggle** — `deleted_at` column exists, but no UI to view/restore trashed records. Future polish change.
- **Optimistic UI updates** — server-confirmed only. After mutation, refetch the list before closing the Sheet.
- **Server-side AG Grid row model** — client-side only. Demo data fits comfortably.
- **Generic `BaseCrud` composable / abstract store factory** — three explicit stores (decision #7).
- **Cross-entity bulk actions** — out of scope.
- **AG Grid custom cell renderers beyond defaults** — out of scope (decision #12). Numeric/currency formatting uses default valueFormatter only.
- **Strict TDD** — `config.yaml` `strict_tdd: false`. Tests written alongside implementation, not before.
- **Sale FK constraints from Client/Product/Service tables** — defined in `sales-engine`'s migration (which adds the `sales` table with FKs pointing INTO `clients`/`products`/`services`). Entity-crud's migrations stand alone.

## Affected Areas

| Area | Files | Type of change |
|------|-------|----------------|
| Backend migrations | `apps/api/database/migrations/*_create_clients_table.php`, `*_create_products_table.php`, `*_create_services_table.php` | created |
| Backend models | `apps/api/app/Models/Client.php`, `Product.php`, `Service.php` | created |
| Backend controllers | `apps/api/app/Http/Controllers/Api/ClientController.php`, `ProductController.php`, `ServiceController.php` | created |
| Backend FormRequests | `apps/api/app/Http/Requests/{Store,Update}{Client,Product,Service}Request.php` (6 files) | created |
| Backend API Resources | `apps/api/app/Http/Resources/ClientResource.php`, `ProductResource.php`, `ServiceResource.php` | created |
| Backend service provider | `apps/api/app/Providers/AppServiceProvider.php` | modified |
| Backend routes | `apps/api/routes/api.php` | modified |
| Backend factories | `apps/api/database/factories/ClientFactory.php`, `ProductFactory.php`, `ServiceFactory.php` | created |
| Backend seeder | `apps/api/database/seeders/DatabaseSeeder.php` | modified |
| Backend feature tests | `apps/api/tests/Feature/ClientControllerTest.php`, `ProductControllerTest.php`, `ServiceControllerTest.php` | created |
| Frontend types | `apps/web/src/types/client.ts`, `product.ts`, `service.ts` | created |
| Frontend Zod schemas | `apps/web/src/schemas/client.ts`, `product.ts`, `service.ts` | created |
| Frontend Pinia stores | `apps/web/src/stores/clients.ts`, `products.ts`, `services.ts` | created |
| Frontend list views | `apps/web/src/views/ClientsView.vue`, `ProductsView.vue`, `ServicesView.vue` | created |
| Frontend forms | `apps/web/src/components/entities/ClientForm.vue`, `ProductForm.vue`, `ServiceForm.vue` | created |
| Frontend layout shell | `apps/web/src/components/layout/AppLayout.vue`, `AppSidebar.vue` | created |
| Frontend router | `apps/web/src/router/index.ts` | modified |
| Frontend dashboard placeholder | `apps/web/src/views/DashboardView.vue` | modified (layout wrap) |
| Frontend shadcn-vue components (manual) | `apps/web/src/components/ui/{sheet,dialog,badge,select,form,separator,tooltip}/` | created (hand-built, NOT CLI) |
| Frontend component tests | `apps/web/src/views/ClientsView.spec.ts`, `ProductsView.spec.ts`, `ServicesView.spec.ts` | created |
| Docs | `README.md` | modified |

## Capabilities

### New Capabilities

- **`entity-clients`**: CRUD over Clients (`name`, `email?`, `phone?`) with soft-delete. Backend: REST API at `/api/clients` (auth:sanctum). Frontend: `/clients` AG Grid view + slide-over Sheet form + delete confirmation Dialog.
- **`entity-products`**: CRUD over Products (`name`, `description?`, `price`, `stock`) with soft-delete. Backend: REST API at `/api/products`. Frontend: `/products` AG Grid view + Sheet form + Dialog.
- **`entity-services`**: CRUD over Services (`name`, `description?`, `price`, `required_product_id?` FK to Products) with soft-delete. Backend: REST API at `/api/services`. Frontend: `/services` AG Grid view + Sheet form (with Product dropdown) + Dialog.
- **`app-shell`**: Authenticated application chrome — `AppLayout` + collapsible `AppSidebar` (280px ↔ 64px per `DESIGN.md`), shared by all post-login views. Sidebar nav: Dashboard, Clients, Products, Services, Sales (disabled). Collapse state persists in `localStorage`.

### Modified Capabilities

- None. Auth capability stays as-is (entity routes reuse the existing `auth:sanctum` middleware and Vue Router guard).

## Confirmed Tradeoffs

### A. `/api/clients` (domain language) — not `/api/customers` (model convention)

**Decision**: URL segment, model name, table name, FK column all use `client`. NOT `customer`.

**Reasoning**:
- The PDF business rules say "**3 clients per day**". Naming the URL `/customers` while the rule text says "clients" creates a translation tax every time someone reads the rule, opens DevTools, and sees `/api/customers` — they have to mentally map domain → code.
- "Customer" is the ORM/SaaS-template default, not a domain term in THIS problem. Defaulting to the ORM convention here would be cargo-cult naming.
- DDD / ubiquitous-language principle: code uses the same noun the business uses. The business says "clients" → the table is `clients`, the model is `Client`, the URL is `/clients`, the Pinia store is `useClientsStore`, the form is `ClientForm`. Zero translation cost.

**Alternative considered — `Customer` model + `/api/customers` URL**: Rejected. Matches Laravel/Rails tutorial defaults but mismatches the actual domain language of the challenge. The interviewer reads the rule sheet, then reads the code, then sees a naming disconnect — bad signal.

**Alternative considered — `Customer` model + `/api/clients` URL alias**: Rejected. Two names for the same concept doubles the cognitive surface (Eloquent says Customer, route says clients, frontend type says…what?). One name everywhere is cheaper.

### B. Thin controllers + Eloquent direct — NO Service layer in entity-crud

**Decision**: `ClientController::store(StoreClientRequest $r)` is literally `return new ClientResource(Client::create($r->validated()));`. No `ClientService::create()` wrapper. No `app/Domain/Clients/Services/` directory.

**Reasoning**:
- The PDF explicitly frames the backend as a **"Mocked API"**. A mocked API is plumbing, not a domain layer. Adding a Service layer here would be ceremony with no payoff — the controller would just delegate to a one-line service method that calls `Client::create()`.
- A Service layer's value is **business rules + transactions + locks**. Entity-crud has NONE of those: no rule like "max 5 clients per company", no atomic multi-table writes, no `lockForUpdate`. Adding a Service layer for `$client = Client::create($data)` is **abstraction without substance**.
- **`sales-engine` HAS those concerns** (R1–R5: `daily_sequence` per-client-per-day requires a transaction-scoped MAX query + insert + lock; 3-client/day cap is a distinct-count query inside the same transaction; stock decrement is `Product::lockForUpdate()->decrement('stock', $qty)`). That's where the Service layer earns its keep.
- This is **architectural honesty**: use the heavy machinery only where it solves a real problem. The interviewer will see: simple CRUD = simple controllers; complex transactional flow = Service layer. The split is informed, not dogmatic.

**Alternative considered — Service layer for all 3 entities for "consistency"**: Rejected. "Consistency" is the weakest reason to add a layer. The right consistency is "complexity matches the problem". Wrapping `Client::create()` in `ClientService::create()` is the exact pattern people mock as "Enterprise Java in Laravel".

**Alternative considered — Service layer only for Services entity (because of FK to Products)**: Rejected. The FK relationship is a single Eloquent line (`belongsTo(Product::class, 'required_product_id')`) — no transactional concern. The check that `required_product_id` exists is a FormRequest rule (`exists:products,id`), not a service-level guard.

### C. shadcn-vue `Sheet` (slide-over) — NOT dedicated routes (`/clients/new`, `/clients/:id/edit`)

**Decision**: Create/edit forms open in a slide-over `Sheet` (right-aligned panel) over the AG Grid list. No `/clients/new` or `/clients/:id/edit` routes.

**Reasoning**:
- **AG Grid stays visible.** The user sees the list of clients in the background while editing one. Visual context matters — the user knows "I'm editing client #4 in this list of 12".
- **Enterprise SPA pattern.** Linear, HubSpot, Salesforce, Notion — every modern enterprise data tool uses slide-overs for inline edits. Dedicated routes for edit forms are the 2014 Rails-scaffold pattern.
- **AG Grid is the centerpiece** of this interview. Unmounting it on every edit (which a route transition would do) is visually wasteful and breaks any in-grid selection/filter state.
- **Sheet is a built-in shadcn-vue component** — same pattern as the Card/Input/Label/Button we already manually built in `auth-sanctum`. Marginal extra cost.

**Alternative considered — dedicated routes (`/clients/new`, `/clients/:id/edit`)**: Rejected. Deep-linkable (which is the only real advantage), but loses list context, full unmount on every edit, full-page back-button flicker. For an admin dashboard, deep-linking edit forms is a non-feature; admins navigate via the list.

**Alternative considered — Modal/Dialog (centered)**: Rejected. Smaller surface area than Sheet; covers the list; doesn't scale to forms with 5+ fields without ugly scroll. Sheet (vertical, full-height) is the right shape for entity forms.

### D. Pinia store per entity — NOT generic `useCrud<T>(endpoint)` composable

**Decision**: Three explicit Pinia stores: `useClientsStore`, `useProductsStore`, `useServicesStore`. No `useCrud<T>`, no `createEntityStore(endpoint)` factory.

**Reasoning**:
- **Explicit beats clever in interview defense.** When asked "show me how a row is created", I open `clients.ts` and the answer is right there in 15 lines. No type-parameter inference, no factory function, no shared abstraction to dig through.
- **Three is too few for generalization.** Generic CRUD composables earn their keep around 5–8 entities. With three, the duplication is 3 copies of `~50 lines` — totally readable.
- **Each entity may diverge.** Today they look identical. Tomorrow `ProductsStore` needs `lowStockCount: ComputedRef<number>`. With three independent stores, that's a one-file change. With a generic factory, every divergent need pushes against the abstraction.
- **Idiomatic Pinia.** Pinia's design literally encourages granular composition-style stores. The auth store from `auth-sanctum` is the precedent — entity stores mirror it.
- **No separate composables layer.** Stores call axios directly (`stores/clients.ts` imports `api/client.ts`). Adding `composables/useClients.ts` between view and store would be a thin pass-through with no value at this scope.

**Alternative considered — `useCrud<T>(endpoint: string)` generic composable**: Rejected. Type inference for generic CRUD composables in TS strict is messy (variants for create payload vs read shape vs update partial). Saves ~30 lines, costs significant complexity. Worth it at scale; not at 3.

**Alternative considered — One `useEntitiesStore` with namespaced slices (`store.clients.items`, `store.products.items`)**: Rejected. Monolithic Pinia stores are an anti-pattern; cross-slice TS inference is awkward. Pinia is not Redux — granular stores are the design intent.

### E. Soft delete (`SoftDeletes` trait) — NOT hard delete or restrict-on-FK

**Decision**: All 3 models use Laravel's `SoftDeletes` trait. `DELETE /api/clients/1` sets `deleted_at = now()`; row hidden from default Eloquent queries.

**Reasoning**:
- **`sales-engine` will reference these entities via FK.** When a Sale exists pointing to Client #4, and an admin "deletes" Client #4, hard-deleting orphans the Sale (or cascade-deletes historical records — destroying audit data). Soft-delete preserves the Sale's reference; the Client row still exists, just hidden.
- **One-line addition to migrations** (`$table->softDeletes()`) and models (`use SoftDeletes;`). Cost is near-zero.
- **Eloquent handles the read-side automatically.** Default queries exclude soft-deleted rows — no `where('deleted_at')` to remember.
- **Reversible.** If a delete was a mistake, `Client::withTrashed()->find(4)->restore()` un-deletes. Hard delete is permanent.

**Alternative considered — Hard delete**: Rejected. Sales rows in `sales-engine` would either FK-fail or cascade-orphan. Loss of historical data is unacceptable even for a demo (the interviewer might delete a client mid-demo and ruin their own sales chart).

**Alternative considered — Restrict-on-FK (block delete if any Sale references the entity)**: Rejected. Worse UX (admin can't "remove" a stale client without manually deleting all their old sales first); requires a check inside `destroy()` (`if ($client->sales()->exists()) abort(422)`); the FK constraint lives in `sales-engine`'s migration, so entity-crud would need a forward-reference to a table that doesn't exist yet.

### F. Manual shadcn-vue components — NOT CLI-installed

**Decision**: Hand-build all needed shadcn-vue components (`sheet`, `dialog`, `badge`, `select`, `form`, `separator`, `tooltip`) by copying from shadcn-vue GitHub source and adapting Tailwind v4 class names.

**Reasoning**:
- **shadcn-vue CLI is broken on Tailwind v4.** Confirmed in `auth-sanctum`: the CLI tooling assumes Tailwind v3 config patterns (JS `tailwind.config.ts`, `@layer` patterns) that don't apply to v4 (CSS-first, `@theme` directive). Running the CLI errors or produces files that don't compile.
- **Manual creation is a known cost.** auth-sanctum already paid this cost for Card, Input, Label, Button. The pattern is established: copy `.vue` shells from upstream, swap class names, drop into `components/ui/{component}/`.
- **No alternative library matches the design.** shadcn-vue is what `DESIGN.md` implicitly assumes (the design tokens are MD3-aligned, but the component shells are shadcn). Switching to PrimeVue / Naive UI / Vuetify means re-styling every component to match the M3 tokens — orders of magnitude more work.

**Alternative considered — Wait for shadcn-vue v4 support**: Rejected. No public timeline. Blocking the challenge on upstream tooling is unacceptable.

**Alternative considered — Roll our own Sheet/Dialog from scratch**: Rejected. shadcn-vue's Reka UI (`radix-vue` successor) primitives handle focus trap, escape-to-close, ARIA, click-outside — all correctly. Rebuilding that is months of work.

### G. `PATCH` for updates — NOT `PUT`

**Decision**: Update routes use `PATCH /api/clients/{id}`. FormRequest `UpdateClientRequest` uses `sometimes|` rule prefixes.

**Reasoning**:
- **PATCH = partial update**, PUT = full replacement. Updating just `client.phone` shouldn't require resending `name` and `email`. PATCH semantics match the intent.
- **`Route::apiResource` registers both** — we use `PATCH` in our frontend axios calls; the `PUT` route is also exposed but unused.
- **Frontend simpler:** the form can send `{ phone: '+54...' }` rather than `{ name, email, phone }`. With Vue forms this is a non-issue (always send all fields), but PATCH leaves the door open for "edit one cell" interactions later (e.g., AG Grid in-line cell edit).

**Alternative considered — `PUT` only**: Rejected. PUT semantically requires the full resource representation; partial updates with PUT violate REST. Frontends often send partial payloads anyway; PATCH legitimizes it.

### H. Zod (frontend) + FormRequest (backend) independent — NOT shared schema generation

**Decision**: Zod schemas in `apps/web/src/schemas/` and Laravel FormRequests in `apps/api/app/Http/Requests/` declare validation rules independently. No JSON Schema source-of-truth, no codegen.

**Reasoning**:
- **They validate different things.** Zod = UX validation (required, format, range). FormRequest = authoritative + business validation (`exists:products,id`, uniqueness, server-side constraints).
- **No build complexity.** Codegen requires a JSON Schema endpoint on Laravel, a TS codegen step, CI integration. For 3 entities × ~5 fields each, this is 100x ROI-negative.
- **Server is the source of truth.** Frontend Zod is a "fast-fail" UX layer; the 422 from FormRequest is the contract. If they drift, the worst case is "frontend lets through a value the backend rejects → user sees server error" — recoverable, displayed via the established `submitError` pattern from `LoginView`.

**Alternative considered — JSON Schema codegen → Zod**: Rejected. Pipeline complexity for a demo. Justified at scale (100+ entities, multi-team) — not for 3 entities, 1 dev, 1 week.

### I. AG Grid Community client-side row model — NOT server-side, no custom renderers

**Decision**: AG Grid Community with `rowModelType: 'clientSide'` (default). Backend `paginate(200)`, but frontend loads all rows in one go. No custom cell renderers — use default valueFormatter only.

**Reasoning**:
- **Demo data is tiny** (10–15 rows per entity × 3 entities = 45 rows total). Client-side is correct for this volume; server-side would be ceremony.
- **API ready for scale.** Using Laravel's `paginate(200)` (instead of raw `get()`) returns `{ data: [], meta: { total, per_page, ... } }` — the frontend just reads `data`. If we ever need server-side, switching the row model is a frontend-only change.
- **Custom renderers are out** because every additional renderer is a small `*.vue` file that adds review surface for a feature reviewers won't actually use. AG Grid's defaults (currency formatter, date formatter, boolean badge) cover demo needs.

**Alternative considered — Server-side row model (AG Grid serverSide)**: Rejected. Requires AG Grid Enterprise license for full features (infinite scroll, server-side filtering). Way overkill for 45 rows.

### J. No optimistic UI updates

**Decision**: Mutations call the API, await the response, then re-fetch the list, then close the Sheet. No local-first state updates with rollback.

**Reasoning**:
- **Consistent UX across all 3 entities.** Optimistic would need separate rollback logic for each store. Server-confirmed is one pattern, three times.
- **Pre-empts an interview question** ("did you consider optimistic UI?" — yes, and here's why server-confirmed is right for this demo).
- **No real latency cost.** Same-host Docker = sub-50ms round trip. The user perceives instant.

**Alternative considered — Optimistic UI with rollback**: Rejected at this scope. Real value when latency is high (cross-region) or operations are FK-dependent (sales) — neither applies in entity-crud. Trivial to swap into a future polish change.

## Risks

### CRITICAL

1. **shadcn-vue CLI does NOT work on Tailwind v4** (carried over from `auth-sanctum` bug list)
   `pnpm dlx shadcn-vue@latest add sheet dialog badge select form separator tooltip` errors out or produces incompatible files. Without these components, none of the entity views can render.
   **Mitigation**: First frontend task is **manually create each component** by copying the upstream `.vue` shell from `https://github.com/unovue/shadcn-vue/tree/main/apps/www/src/lib/registry/new-york/ui/<component>` and adapting class names for Tailwind v4. Pattern is established from auth-sanctum (Card, Input, Label, Button). This is acknowledged process overhead, not a blocker.

### WARNING

2. **`JsonResource::withoutWrapping()` must be called in `AppServiceProvider::boot()` BEFORE any resource is instantiated**
   If forgotten, all API responses get a `{ "data": [...] }` envelope, breaking the frontend's `response.data` (already an axios envelope) into `response.data.data` — painful and inconsistent.
   **Mitigation**: First backend task modifies `AppServiceProvider.php` to add the call. Verify with `curl -H "Accept: application/json" -b laravel_session=... http://localhost:8000/api/clients` — response must be a bare JSON array, NOT `{"data": [...]}`.

3. **Soft-delete + FK from `sales-engine` later — ordering matters**
   `sales-engine` will add a `sales` table with `foreignId('client_id')->constrained('clients')`. Postgres's FK constraint matches `id`, not "id where deleted_at is null". So a soft-deleted Client still satisfies the FK — that's correct, but the application read-side must explicitly `with('client')` and tolerate `client.deleted_at !== null` when displaying historical Sales.
   **Mitigation**: Document this in the `entity-crud` design phase as a contract note for `sales-engine`. Entity-crud itself isn't affected.

4. **`Service` model FK `required_product_id` references a soft-deletable Product**
   If Product is soft-deleted, `Service::with('requiredProduct')` returns null for that relation (default Eloquent excludes trashed). `ServiceResource` must tolerate `requiredProduct === null` and render gracefully (e.g., "Product no longer available" or empty).
   **Mitigation**: `ServiceResource::toArray()` uses `whenLoaded('requiredProduct')` and the frontend Service type marks `requiredProduct` as optional. `ServiceForm` Product dropdown only shows non-trashed products.

5. **AG Grid + Sheet interaction: focus trap conflict**
   AG Grid manages keyboard focus inside the grid. shadcn-vue `Sheet` (Reka UI primitive) traps focus inside the sheet when open. If both try to capture focus simultaneously, keyboard nav breaks. Common symptom: opening the Sheet while a grid cell is selected leaves focus in the grid; closing the Sheet sometimes loses focus entirely.
   **Mitigation**: Sheet's `@open` handler explicitly blurs the active grid cell (`(document.activeElement as HTMLElement)?.blur()`) before Reka UI takes over. Sheet's `@close` returns focus to the row that was being edited (via row ID lookup).

### INFO

6. **Pinia store re-fetches on every view mount**
   `onMounted` calls `store.list()`. Navigating away from `/clients` and back triggers a re-fetch. Acceptable for demo scale (200ms perceived latency on local Docker). Future optimization: timestamp the last fetch and skip if within N seconds.
   **Mitigation**: None needed for this change. Note in design phase as a future optimization point.

7. **Soft-deleted rows accumulate in DB**
   No cleanup job. For a demo, this is fine. For production, a cron `clients:purge --older-than=90d` would be added. Out of scope here.

8. **Sidebar collapse `localStorage` key may collide on shared dev environments**
   Key: `alix:sidebar-collapsed`. Single-user demo, low risk. Documented in `AppSidebar.vue` source comment.

9. **AG Grid default theme assumes Tailwind preflight is present**
   Tailwind v4 preflight is enabled by default; AG Grid CSS imports `ag-grid-community/styles/ag-grid.css` + `ag-theme-quartz.css` from `node_modules`. Order matters: AG Grid CSS imports must come AFTER `app.css` in `main.ts` so AG Grid theme overrides land last.
   **Mitigation**: `main.ts` import order: `app.css` first, then AG Grid theme CSS. Document in the design phase.

10. **Factory + seeder data correlation**
    Service seeds reference `required_product_id`. Seeder must seed Products BEFORE Services, then pick valid Product IDs for the half of Services that have a required Product. Foreign-key violation if order is wrong.
    **Mitigation**: `DatabaseSeeder::run()` calls factories in strict order: Clients → Products → Services. Service factory accepts a `requiredProductId` parameter; seeder passes it explicitly for half the records, `null` for the other half.

## Success Criteria

1. `docker compose exec api php artisan migrate:fresh --seed` runs cleanly, populates `clients` (12 rows), `products` (10), `services` (10).
2. `curl -H "Accept: application/json" -b "laravel_session=..." http://localhost:8000/api/clients` returns 200 + a JSON array (NOT `{data: [...]}`), 12 rows.
3. Same for `/api/products` and `/api/services`.
4. `POST /api/clients` with valid payload returns 201 + the created resource as a bare JSON object.
5. `POST /api/clients` with invalid payload (missing `name`) returns 422 with a `{ errors: { name: [...] } }` shape (Laravel default).
6. `PATCH /api/products/1` with `{ stock: 99 }` updates only `stock`, returns 200.
7. `DELETE /api/services/1` returns 204; subsequent `GET /api/services` does NOT include service #1; `Service::withTrashed()->find(1)` finds it with `deleted_at` set.
8. All endpoints return 401 without a valid session.
9. `php artisan test --filter=ClientControllerTest` passes 5+ tests covering index/store/show/update/destroy + 401 + 422.
10. Same for `ProductControllerTest` and `ServiceControllerTest`.
11. Browser: log in → land on `/dashboard` → see the `AppSidebar` with nav links.
12. Browser: click "Clients" in sidebar → land on `/clients` → see AG Grid with 12 rows.
13. Browser: click "New Client" button → Sheet slides in from right → fill form → submit → Sheet closes → AG Grid shows 13 rows.
14. Browser: click a row in AG Grid → Sheet opens pre-filled in edit mode → modify `name` → submit → Sheet closes → AG Grid shows updated name.
15. Browser: click the row's delete action → Dialog confirms → confirm → AG Grid shows 12 rows again.
16. Browser: collapse sidebar (click chevron) → reload → sidebar stays collapsed (localStorage persisted).
17. Browser: same flows work for Products (with `stock` field) and Services (with `required_product_id` dropdown).
18. `pnpm vitest run` — `ClientsView.spec.ts`, `ProductsView.spec.ts`, `ServicesView.spec.ts` all pass.
19. AG Grid sort + filter work natively on every column (no extra config needed beyond `sortable: true, filter: true` in column defs).
20. README documents the 3 CRUD URLs and the seed command.

## Alternatives Ruled Out (Architecture)

### Service layer for entity-crud (e.g., `app/Domain/Clients/Services/ClientService.php`)
Covered in tradeoff B. Summary: ceremony without substance for simple CRUD. The interviewer sees `ClientService::create($data) { return Client::create($data); }` and the reasonable question is "why does this exist?". `sales-engine` is where Services earn their keep — that's the architectural honesty being defended.

### Single mega-resource (`/api/resources/clients`, `/api/resources/products`)
Considered briefly as a generic CRUD endpoint pattern. Rejected: RESTful per-resource URLs (`/api/clients`, `/api/products`) are the universal convention. A single `/api/resources/:type` endpoint adds dynamic dispatch with no benefit at 3 entities.

### Form generation from schema (e.g., `<FormFromSchema :schema="clientSchema" />`)
Rejected: gold-plating. With 3 forms × ~5 fields each, hand-authoring `ClientForm.vue` is faster to write, faster to read, and fully type-safe without inference gymnastics. Form generation pays off at 20+ forms with high field-count variance — not here.

### Headless UI / Reka UI directly (without shadcn-vue shells)
Considered for the Sheet/Dialog primitives. Rejected: shadcn-vue components are pre-styled with class hooks that match `DESIGN.md` tokens. Using Reka UI primitives directly means re-authoring all the styling, which is exactly the value-add shadcn-vue provides. The shadcn-vue manual build is annoying but it's a one-time cost paying for a styled component library.

### Inertia.js (server-driven Vue)
Out of scope by project architecture. The project is a true SPA with its own router + Pinia + axios. Inertia would invert the architecture (server controls navigation, props are server-rendered). Not compatible with the existing Sanctum SPA cookie auth pattern — would require ripping out the auth-sanctum work.

### Putting Sales (read-only or write) in this change
Rejected per decision #1. Sales has transactional business rules that require a Service layer, transactions, and `lockForUpdate()`. Splitting Sales across two changes (read here, write in sales-engine) would mean two Sale models / two Sale tables — confusing. Cleaner to put the whole entity in one change (sales-engine).

### Generic CRUD composable (`useCrud<T>(endpoint)`)
Covered in tradeoff D. Summary: generic abstraction pays off at scale; at 3 entities it's premature.

### `PUT` instead of `PATCH` for updates
Covered in tradeoff G. Summary: PATCH matches the partial-update intent; PUT semantically requires the full resource.

## Dependencies

**Upstream** (must be complete first):
- `setup-monorepo-docker` ✅ — Docker stack, AG Grid, Vee-Validate, Zod, Pinia, Tailwind v4 + tokens.
- `auth-sanctum` ✅ — `auth:sanctum` middleware wired, Vue Router guard wired, axios client wired, seeded admin user.

**Downstream** (this change unblocks):
- `sales-engine` — creates `sales` table with FKs to `clients`, `products`, `services`. Adds `SaleService` with transactional business rules R1–R5. Adds `/sales` view that reuses the `AppLayout` + `AppSidebar` from this change.
- `dashboard` — uses the seeded `clients`, `products`, `services` data + (eventually) `sales` data to render KPI cards and AG Charts. Replaces the placeholder `DashboardView`.

## Estimated Complexity

- **Backend**: MEDIUM — 3 migrations, 3 models, 3 controllers (5 methods each), 6 FormRequests, 3 API Resources, 1 provider change, 1 route change, 3 factories, 1 seeder change, 3 feature test classes (5+ tests each). All mechanical, no novel logic.
- **Frontend**: LARGE — 7 manually-built shadcn-vue components, 3 stores, 3 views, 3 forms, AppLayout, AppSidebar, router rewire, 3 component test files. The shadcn-vue manual-build cost dominates.
- **Tests**: MEDIUM — ~15 PHPUnit feature tests + 3 Vitest component tests.
- **Infrastructure**: NONE.

**Total**: 2–3 focused implementation sessions (each 4–6 hours).
