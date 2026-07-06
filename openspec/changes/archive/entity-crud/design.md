# Design — entity-crud

## 1. Overview

This design materializes the entity-crud proposal into a concrete, interview-defensible architecture for the three CRUD surfaces (Clients, Products, Services) and the authenticated navigation shell that hosts them. It sits on top of the auth-sanctum foundation — every endpoint reuses the `auth:sanctum` group, every protected view reuses the router guard, every fetch goes through the single `client` axios instance (ADR-007 in `auth-sanctum/design.md`).

The architectural posture is the same as auth-sanctum: **boring, explicit, defensible**. Every backend decision favors the Laravel-documented happy path (`apiResource`, FormRequest, JsonResource, `paginate`); every frontend decision favors explicit-per-entity code over premature abstraction. Where two reasonable patterns exist, this design picks one and writes the rationale — so the interviewer's "why this, not that?" question has a pre-baked answer.

Three architectural splits are load-bearing for the change as a whole and recur throughout the ADRs:

1. **Entity-crud is plumbing; sales-engine is the domain.** Entity-crud has zero business rules — no transactions, no `lockForUpdate()`, no Service layer. The PDF frames this layer as the "Mocked API". Heavy machinery is reserved for sales-engine where R1–R5 actually demand it (decision: ADR-B1).
2. **Three entities is too few for generalization.** Pinia store per entity, hand-authored form per entity, hand-built shadcn-vue components per entity. Generic abstractions (`useCrud<T>`, `<FormFromSchema>`, base store factories) are rejected — the duplication is small, the abstraction cost is real (ADR-F1).
3. **AG Grid is the visual centerpiece.** Every UX choice protects it: Sheet over routes (ADR-F2), no row unmount on edit, client-side row model for native sort/filter/pagination (ADR-F3).

---

## 2. Architecture Decisions

### ADR-B1 — No Service layer for entity-crud (thin controllers + Eloquent direct)

- **Decision**: Controllers in `app/Http/Controllers/Api/` call Eloquent directly. `ClientController::store(StoreClientRequest $r)` is literally `return new ClientResource(Client::create($r->validated()));`. NO `ClientService`, NO `app/Domain/Clients/Services/` directory.
- **Context**: The proposal (`auth-sanctum/design.md` ADR-001 precedent) keeps controllers thin; entity-crud has to decide whether to introduce a Service layer for "consistency with sales-engine" or skip it here.
- **Alternatives considered**:
  - **(a) Service layer for all 3 entities** (`ClientService`, `ProductService`, `ServiceService`) — mirrors the planned sales-engine architecture for "consistency".
  - **(b) Action class per use case** (`CreateClient`, `UpdateClient`, `DeleteClient`, etc., one invokable class per verb) — the Spatie / Laravel-Actions pattern.
- **Chosen because**:
  - **The PDF explicitly frames the backend as a "Mocked API".** A mocked API is plumbing, not a domain layer. A Service layer wrapping `Client::create($data)` in `ClientService::create($data)` is ceremony with no payoff.
  - **Service layers earn their keep with transactions, locks, and multi-step rules.** Entity-crud has NONE. sales-engine has ALL (R1: `daily_sequence` per-client-per-day requires `MAX(daily_sequence) + 1` inside a transaction; R3: 3-client/day cap is a distinct-count query inside the same transaction; R5: stock decrement is `Product::lockForUpdate()->decrement('stock', $qty)`). That's where the Service layer is honest architecture.
  - **Architectural honesty signals seniority in the interview.** The reviewer sees: simple CRUD → simple controllers; complex transactional flow → Service layer with `DB::transaction`. The split is informed, not dogmatic.
- **Consequences**:
  - **Positive**: ~50% less code per entity; each controller method is 1–3 lines and reads top-to-bottom without indirection; new developer can trace any HTTP request to the DB in one hop.
  - **Negative**: pattern is non-uniform between entity-crud and sales-engine. Reviewer must read the README's architectural note to understand WHY (mitigated: README explicitly says "thin where simple, Service layer where business rules live").

---

### ADR-B2 — `apiResource` route registration (one line per entity)

- **Decision**: `routes/api.php` registers three lines inside the existing `auth:sanctum` group: `Route::apiResource('clients', ClientController::class)`, `apiResource('products', ProductController::class)`, `apiResource('services', ServiceController::class)`.
- **Context**: Laravel's `apiResource` macro auto-registers GET/POST/GET/PATCH/PUT/DELETE for index/store/show/update/destroy. Explicit per-verb registration is also supported.
- **Alternatives considered**:
  - **(a) Explicit `Route::get/post/patch/delete`** — 5 lines per entity × 3 entities = 15 route lines.
  - **(b) Custom invokable controllers** — `__invoke()` per controller class, one HTTP verb each, ~15 controller files total.
- **Chosen because**:
  - **`apiResource` is the Laravel-documented RESTful default.** Any Laravel developer reads `apiResource('clients', ClientController::class)` and knows exactly which 5 endpoints exist and which controller methods serve them.
  - **One line vs five.** 5× less route file to maintain; the route names (`clients.index`, `clients.store`, etc.) are auto-generated and consistent.
  - **`apiResource` excludes `create` and `edit` form routes** (which are HTML-rendering helpers for web routes, not APIs) — exactly what a JSON API wants.
- **Consequences**:
  - **Positive**: route file stays 3 lines for the entire entity layer; route names are predictable; `php artisan route:list` shows the full surface in one block.
  - **Negative**: implicit. A new reader has to know `apiResource` registers 5 routes. Mitigated by Laravel docs being universally known.

---

### ADR-B3 — PATCH for updates, not PUT

- **Decision**: Frontend axios calls use `PATCH /api/{entity}/{id}` for updates. FormRequest `Update{Entity}Request` uses `sometimes|` rule prefixes on optional fields.
- **Context**: `Route::apiResource` registers BOTH PATCH and PUT for the update verb. We pick which one the frontend uses.
- **Alternatives considered**:
  - **(a) PUT only** (full resource replacement, frontend always sends every field).
  - **(b) POST-only** (action-style: `POST /api/clients/{id}/update`) — non-RESTful.
- **Chosen because**:
  - **PATCH = partial update; PUT = full replacement.** Updating just `client.phone` shouldn't require resending `name` and `email`. PATCH semantics match the intent.
  - **Frontend stays simpler** — the form can send the modified subset. Today we send all fields anyway, but PATCH leaves the door open for "edit one cell" interactions later (AG Grid inline editing).
  - **FormRequest `sometimes|` rule prefix is the canonical Laravel partial-update pattern.** No custom logic; the validator just skips rules for absent keys.
- **Consequences**:
  - **Positive**: REST-correct partial updates; idiomatic Laravel; ready for cell-level edits.
  - **Negative**: PUT route stays registered but unused (apiResource registers both). Mitigated: harmless; documented in README.

---

### ADR-B4 — SoftDeletes trait on all 3 entities

- **Decision**: All 3 models use Laravel's `SoftDeletes` trait. Migrations include `$table->softDeletes()`. `DELETE /api/clients/1` sets `deleted_at = now()`; row hidden from default Eloquent queries.
- **Context**: sales-engine will FK-reference `clients`, `products`, `services`. Hard delete orphans (or cascades) historical Sale rows.
- **Alternatives considered**:
  - **(a) Hard delete** — row physically removed.
  - **(b) Status column** (`status: 'active' | 'archived'`) — application-level soft delete without the trait.
- **Chosen because**:
  - **Preserves historical Sales references.** When sales-engine creates a Sale pointing to Client #4, and later an admin "deletes" Client #4, hard delete either cascades the Sale (destroys audit data) or fails the FK (blocks the delete). SoftDeletes preserves the row; the Sale's FK stays valid.
  - **One-line cost** in migrations and models — `$table->softDeletes()` + `use SoftDeletes;`. Near-zero implementation overhead.
  - **Eloquent handles the read-side automatically.** Default queries `WHERE deleted_at IS NULL`. No `withTrashed()` to remember in the happy path.
  - **Reversible.** `Client::withTrashed()->find(4)->restore()` un-deletes. Hard delete is permanent.
- **Consequences**:
  - **Positive**: data integrity for the sales-engine FKs; audit trail; reversible deletes.
  - **Negative**: soft-deleted rows accumulate in the DB (no cleanup job in scope); `with('requiredProduct')` returns `null` when the FK target is soft-deleted (handled by ADR-B5 + `whenLoaded` in ServiceResource).

---

### ADR-B5 — `services.required_product_id` ON DELETE SET NULL

- **Decision**: Migration declares `$table->foreignId('required_product_id')->nullable()->constrained('products')->nullOnDelete();`. If a Product is hard-deleted (only possible via direct DB access; the API only soft-deletes), the FK is nulled on the Service row.
- **Context**: SoftDeletes means the API path never hard-deletes — but the FK constraint behavior still matters for direct DB operations and future migration paths.
- **Alternatives considered**:
  - **(a) ON DELETE CASCADE** — deleting a Product also deletes the dependent Services.
  - **(b) ON DELETE RESTRICT** — blocks the Product delete if any Service references it.
  - **(c) NO ACTION** (default if unspecified in Postgres) — same as RESTRICT in practice.
- **Chosen because**:
  - **Aligned with SoftDeletes semantics.** SoftDelete already hides the Product from queries without touching the FK; SET NULL is the right physical-delete fallback (won't orphan the Service row).
  - **CASCADE is destructive.** A Service has its OWN history (name, description, price) — deleting the Service because its required Product was nuked is data loss disproportionate to the trigger.
  - **RESTRICT blocks the admin UX.** Forces admins to manually re-link or delete every dependent Service before deleting the Product. Wrong UX for a demo where the relationship is informational, not contractual.
  - **Consistent with `Service.required_product_id` being nullable** at the application level — "no required product" is already a valid state.
- **Consequences**:
  - **Positive**: hard-delete safety; consistent with the optional FK; matches `ServiceResource`'s tolerance of `null` for `requiredProduct`.
  - **Negative**: a service that "required Product X" then loses that link after Product hard-delete shows as "no required product" — admin must re-attach. Acceptable: hard-delete is not a normal API path.

---

### ADR-B6 — FormRequest + Resource pattern (no validation in controller, no manual arrays in response)

- **Decision**: Validation lives in `StoreClientRequest` / `UpdateClientRequest` (and equivalents for Product, Service) — one class per (entity, verb). Response shape lives in `ClientResource` / `ProductResource` / `ServiceResource` — one Resource per entity. Controllers never call `$request->validate(...)` and never build response arrays manually.
- **Context**: Laravel offers multiple validation patterns (inline `$request->validate`, FormRequest, validator facade) and multiple response patterns (manual `response()->json($model)`, `JsonResource`, `Resource::collection()`).
- **Alternatives considered**:
  - **(a) Inline `$request->validate(...)` in controller** — saves a file per entity-verb pair.
  - **(b) Manual `response()->json($model->only(['id','name',...]))` arrays** — saves a Resource class per entity.
- **Chosen because**:
  - **FormRequest = validation contract as a first-class artifact.** Searchable, testable in isolation, reusable across multiple controller methods if needed (we don't, but the pattern is sound). The validation rules are NOT mixed into business logic in the controller.
  - **JsonResource = explicit API contract.** Hides DB internals from clients; surfaces only the fields the frontend depends on; declarative `whenLoaded('requiredProduct')` for conditional eager-loaded fields.
  - **The auth-sanctum LoginRequest precedent is established.** Entity-crud extends a working pattern; consistency reduces review surface.
- **Consequences**:
  - **Positive**: 5–10 line controllers; validation and response shaping are isolated; refactoring a field affects 2 files per entity (Resource + FormRequest), not the controller body.
  - **Negative**: 6 FormRequest files (2 verbs × 3 entities) + 3 Resource files. 9 extra files for clean separation. Worth it — each file is 10–20 lines.

---

### ADR-B7 — `JsonResource::withoutWrapping()` in AppServiceProvider

- **Decision**: `AppServiceProvider::boot()` calls `JsonResource::withoutWrapping()`. API responses are bare JSON (`[{...}, {...}]` for collections, `{...}` for single records) — no `{ "data": [...] }` envelope.
- **Context**: Laravel JsonResource wraps responses in `{ "data": ... }` by default. The frontend's axios layer already wraps the body in `response.data`. Without `withoutWrapping()`, the frontend accesses `response.data.data` — confusing.
- **Alternatives considered**:
  - **(a) Keep the default `{ "data": [...] }` envelope** and have the frontend destructure `response.data.data` everywhere.
- **Chosen because**:
  - **Reduces frontend noise.** `const clients = response.data` reads cleaner than `const clients = response.data.data`.
  - **Single source of truth.** The decision is made in ONE place (AppServiceProvider); every Resource consumer benefits.
  - **No information loss.** The "data" envelope carries no metadata in this project — pagination metadata, if added, would go in a separate header or a different endpoint shape (we use Laravel's `paginate(15)` whose `data` key + `meta` siblings DO have content — see ADR-B8 for how that interacts).
- **Consequences**:
  - **Positive**: cleaner frontend code; no `.data.data` boilerplate; matches `proposal.md` Success Criterion #2.
  - **Negative**: when paginated responses ARE used (ADR-B8), `paginate(15)` returns its OWN envelope (`{ data, links, meta }`) which is NOT a JsonResource wrap — that envelope is preserved. Frontend must distinguish "paginated" responses (read `response.data.data`) from "single resource" responses (read `response.data`). Mitigated: only `index` endpoints paginate; `show/store/update` return single records.

---

### ADR-B8 — Pagination strategy: Laravel default `paginate(15)`, frontend loads all pages

- **Decision**: `index` endpoints call `Client::paginate(15)` / `Product::paginate(15)` / `Service::with('requiredProduct')->paginate(15)`. Default `per_page` is 15 (Laravel default; matches AG Grid's typical page size). The frontend Pinia store fetches a single page (`per_page=200` query param) to load all demo data client-side at once.
- **Context**: Demo data is 10–15 rows per entity. Options range from "return raw collection" to "full server-side row model with cursor pagination".
- **Alternatives considered**:
  - **(a) No pagination** — `Client::all()`; frontend gets a bare JSON array. Simplest backend, scales to ~100 rows.
  - **(b) `simplePaginate(15)`** — drops the `total` count to save a `COUNT(*)` query.
  - **(c) Cursor pagination** (`cursorPaginate(15)`) — `cursor` query param; scales to millions; can't jump to arbitrary page.
  - **(d) AG Grid server-side row model** — backend implements offset/limit + sort + filter query params; AG Grid Enterprise feature.
- **Chosen because**:
  - **`paginate()` is one line of Laravel idiom** and returns `{ data, meta: { total, per_page, current_page, last_page }, links }` — the standard Laravel API shape. Cost: nothing.
  - **`paginate()` advertises scalability** to the interviewer without paying any complexity tax: the API is paginated NOW; if a future demo bumps data to 10,000 rows, swap AG Grid to server-side row model — frontend-only change.
  - **`simplePaginate` saves a query but loses the `total`** — and the `total` is useful (AG Grid status bar shows "12 records"). Not worth the micro-optimization at 15 rows.
  - **Cursor pagination is overkill** — useful for high-write feeds (timelines, logs); pointless for admin CRUD.
  - **Server-side row model requires AG Grid Enterprise** for full features (infinite scroll, server filters). Out of budget for a demo.
  - **Default `per_page=15` matches AG Grid's typical page size.** Frontend overrides to `200` for demo data, loading the entire dataset in one page.
- **Consequences**:
  - **Positive**: API is scalability-ready; default `paginate(15)` is the Laravel canonical pattern; frontend loads everything in one round-trip.
  - **Negative**: frontend reads `response.data.data` for index responses (paginated envelope) but `response.data` for show/store/update (bare object — see ADR-B7). Inconsistent. Mitigated: Pinia store wraps both patterns — `list()` reads `.data.data`, `get()/create()/update()` read `.data`. Documented in the store layer.

---

### ADR-B9 — Eager-load `requiredProduct` on services index

- **Decision**: `ServiceController::index()` calls `Service::with('requiredProduct')->paginate(15)`. ServiceResource exposes `requiredProduct` via `whenLoaded('requiredProduct')` so it serializes the related Product when eager-loaded, `null` otherwise.
- **Context**: Service has a `belongsTo(Product::class, 'required_product_id')` relation. Without eager-loading, listing 15 services with `service.requiredProduct.name` access triggers 15 extra queries (N+1).
- **Alternatives considered**:
  - **(a) Lazy load** — let Eloquent fetch the relation on demand; 1 + N queries per list response.
  - **(b) `?include=requiredProduct` query param** — JSON:API-style conditional inclusion; opt-in eager-load.
- **Chosen because**:
  - **AG Grid ALWAYS needs the related Product name** for the services view (column: "Required Product"). It's not optional; making it conditional creates a dead branch.
  - **Eager-load is one line** (`->with('requiredProduct')`) and Laravel optimizes it into a single `WHERE IN` query — `O(1)` query count regardless of result size.
  - **N+1 in a demo is bad signal.** Reviewer opens Laravel Telescope or DB log, sees 16 queries for 15 services → red flag.
  - **`?include=` query param adds complexity** that has zero payoff at 1 use case. JSON:API conventions matter at scale; at 3 entities they're ceremony.
- **Consequences**:
  - **Positive**: O(1) query count on services index; no N+1; AG Grid renders the Product column without flickering.
  - **Negative**: every services index request loads Product data even if the consumer doesn't need it. Acceptable: the only consumer IS the AG Grid view, and it always needs it.

---

### ADR-F1 — Pinia store per entity, NOT generic `useCrud<T>`

- **Decision**: Three explicit Pinia stores under `apps/web/src/stores/`: `clients.ts`, `products.ts`, `services.ts`. Each is a composition-style `defineStore` mirroring `auth.ts`. NO generic `useCrud<T>(endpoint)`, NO `createEntityStore` factory, NO shared base class.
- **Context**: Three entities have similar CRUD shapes. The "DRY temptation" is to extract a generic.
- **Alternatives considered**:
  - **(a) Generic composable** `useCrud<T>(endpoint: string)` with `items`, `loading`, `error`, `list`, `create`, `update`, `remove` — TypeScript generics.
  - **(b) No global store — composable + local state** (`useClients()` returns refs scoped to the component).
- **Chosen because**:
  - **Explicit beats clever in interview defense.** When asked "show me how a client is created", `clients.ts` opens to ~80 lines of straightforward code. No type-parameter inference, no factory function to follow.
  - **Three is too few for generalization.** Generic CRUD composables earn their keep around 5–8 entities. At three, the saved code is ~50 lines; the lost autocomplete (`useClientsStore().create({ name: '' })` shows the exact payload type) is permanent.
  - **Each entity may diverge.** Today they look identical. Tomorrow `productsStore` adds `lowStockCount: ComputedRef<number>`. With three independent stores, that's a one-file change. With a generic factory, every divergent need pushes against the abstraction.
  - **auth.ts is the precedent.** Composition-style Pinia is the project pattern; entity stores extend it.
- **Consequences**:
  - **Positive**: each store is self-contained, easy to read, supports entity-specific extensions without breaking siblings.
  - **Negative**: ~50 lines of pattern duplication across three files. Acceptable: this is "rule of three" territory — extract on the 5th entity if it ever arrives.

---

### ADR-F2 — shadcn-vue Sheet (slide-over) for forms, NOT dedicated routes

- **Decision**: Create/edit forms open in a `Sheet` (right-aligned slide-over panel) layered over the AG Grid list view. NO `/clients/new` or `/clients/:id/edit` routes.
- **Context**: Vue Router supports dedicated edit routes natively; Sheet is a shadcn-vue overlay component.
- **Alternatives considered**:
  - **(a) Dedicated routes** (`/clients/new`, `/clients/:id/edit`).
  - **(b) Modal/Dialog (centered)** — same idea as Sheet but centered, smaller surface.
- **Chosen because**:
  - **AG Grid stays mounted.** Sheet overlays the grid; the grid never unmounts. Filter/sort state is preserved across edits.
  - **Enterprise SPA pattern.** Linear, Notion, HubSpot, Salesforce — every modern data tool uses slide-overs for inline edits. Dedicated edit routes are the 2014 Rails-scaffold pattern.
  - **Visual context matters.** User sees the list in the background while editing one row — knows "I'm editing client #4 of 12 currently filtered".
  - **Sheet (vertical, full-height) is the right shape for forms.** Dialog (square) caps form length around 4–5 fields without ugly scroll; Sheet scales to 10+ fields naturally.
- **Consequences**:
  - **Positive**: zero route bloat; AG Grid preserves state; idiomatic enterprise UX; deep-link is "URL of the list" (admin-tool convention).
  - **Negative**: no deep-link to "edit client 42" specifically. Acceptable — admins navigate via the list, not bookmarks; if deep-linking is needed later, add a `?edit=42` query param without restructuring routes.

---

### ADR-F3 — AG Grid Community client-side row model

- **Decision**: All 3 list views use AG Grid Community with the default `rowModelType: 'clientSide'`. Backend `paginate(15)` (per ADR-B8); frontend loads all data via `per_page=200` and lets AG Grid handle sort/filter/pagination natively in memory.
- **Context**: AG Grid offers four row models (`clientSide`, `infinite`, `viewport`, `serverSide`). The latter three require server cooperation.
- **Alternatives considered**:
  - **(a) Server-side row model** — backend handles sort/filter/page via query params; AG Grid Enterprise feature.
  - **(b) Infinite scroll row model** — pages fetched on demand; loses native filter UI.
  - **(c) AG Grid Enterprise** for advanced features (server-side, master-detail, row grouping).
- **Chosen because**:
  - **Demo data fits trivially in memory.** 10–15 rows × 3 entities. Client-side is correct for this volume; server-side would be ceremony.
  - **AG Grid Community sort + filter "just work" in client-side mode.** Set `sortable: true, filter: true` on column defs and the feature exists. Server-side requires implementing those query params per entity.
  - **AG Grid Enterprise costs $$$** and changes nothing user-visible at this scale.
  - **Future-proof.** API is paginated (ADR-B8); switching to server-side later is a frontend-only change (swap row model, wire query params).
- **Consequences**:
  - **Positive**: native AG Grid UX (sort headers, filter pop-ups, pagination footer) with zero backend work; no license costs.
  - **Negative**: doesn't scale past ~1,000 rows; loads all data on view mount. Acceptable — demo data is 15 rows.

---

### ADR-F4 — Vee-Validate + Zod (frontend) + FormRequest (backend) independent, NOT shared schema

- **Decision**: Zod schemas in `apps/web/src/schemas/` and Laravel FormRequests in `apps/api/app/Http/Requests/` declare validation rules independently. NO JSON Schema source-of-truth, NO codegen step.
- **Context**: Two validation layers (client + server) raise the question: source-of-truth and codegen, or duplication?
- **Alternatives considered**:
  - **(a) Shared schema via codegen** — backend exposes JSON Schema; frontend generates Zod via `zod-from-json-schema`.
  - **(b) Validate server-only** — frontend submits, server returns 422, frontend renders errors. No client-side validation.
- **Chosen because**:
  - **They validate different things.** Zod = UX validation (required, format, range, friendly messages). FormRequest = authoritative + business validation (`exists:products,id`, uniqueness, server-side constraints).
  - **No build complexity.** Codegen requires a JSON Schema endpoint on Laravel, a TS codegen step, CI integration. For 3 entities × ~5 fields each, this is 100x ROI-negative.
  - **Server is the source of truth.** Frontend Zod is a "fast-fail" UX layer; the 422 from FormRequest is the contract. Drift produces a recoverable error (frontend lets through a value the backend rejects → user sees server error) — handled by the `submitError` pattern from `LoginView`.
  - **Validate-server-only loses the UX layer.** User submits a 5-field form, sees a generic 422, has to find which field broke. Bad UX.
- **Consequences**:
  - **Positive**: zero build pipeline; each layer owns its concern; precedent set by auth-sanctum's `login.ts` + `LoginRequest`.
  - **Negative**: schema drift is possible. Mitigated: server is authoritative; UX-layer drift surfaces as a server 422 the user can act on.

---

### ADR-F5 — No optimistic UI updates

- **Decision**: Mutations call the API, await the response, then re-fetch the list, then close the Sheet. NO local-first state updates with rollback.
- **Context**: Optimistic UI is the standard "perceived performance" technique for write-heavy apps.
- **Alternatives considered**:
  - **(a) Optimistic with rollback** — local state updates immediately, reverts on API error.
- **Chosen because**:
  - **Consistent UX across all 3 entities.** Optimistic needs per-store rollback logic. Server-confirmed is one pattern, three times.
  - **Pre-empts an interview question.** "Did you consider optimistic UI?" — yes, and here's why server-confirmed is right for this demo (no latency cost, consistency over speed, sales-engine will have rules that CAN fail server-side; consistent pattern simplifies sales-engine implementation later).
  - **No real latency cost.** Same-host Docker = sub-50ms round trip. User perceives instant.
- **Consequences**:
  - **Positive**: simpler stores; predictable behavior; correct-by-default.
  - **Negative**: ~100–300ms perceived delay on cross-region production. Acceptable — local demo, and trivial to retrofit when sales-engine doesn't need it.

---

### ADR-F6 — shadcn-vue components built manually (Tailwind v4 CLI broken)

- **Decision**: All shadcn-vue components needed for entity-crud (`sheet`, `dialog`, `badge`, `select`, `form`, `separator`, `tooltip`) are hand-built — copy upstream `.vue` shells from `https://github.com/unovue/shadcn-vue/tree/main/apps/www/src/lib/registry/new-york/ui/<component>` and adapt class names for Tailwind v4. NO CLI installation.
- **Context**: `pnpm dlx shadcn-vue@latest add <component>` errors on Tailwind v4 projects (confirmed in auth-sanctum).
- **Alternatives considered**:
  - **(a) PrimeVue** — would change the design system (PrimeVue components don't compose with our MD3 tokens without restyling).
  - **(b) Naive UI** — same restyling cost.
  - **(c) Headless-only + Tailwind raw** (Reka UI primitives, no shadcn-vue layer) — re-author all styling from scratch.
- **Chosen because**:
  - **auth-sanctum already paid the cost** for Card/Input/Label/Button. Pattern is established.
  - **shadcn-vue components match the MD3 tokens** in `DESIGN.md`. Switching libraries means re-styling every component.
  - **Manual build is straightforward.** Copy `.vue`, swap `text-foreground` → `text-on-surface`, `bg-popover` → `bg-surface-container`, etc. Each component is 30 minutes.
  - **Waiting for shadcn-vue v4 support is unbounded.** No public timeline.
- **Consequences**:
  - **Positive**: full control over styling; tokens stay consistent; no breaking changes from shadcn-vue version bumps.
  - **Negative**: ~7 components × ~30 minutes = ~3.5 hours of "boilerplate" before any entity view is buildable. Mitigated: first frontend task is "build the 7 shadcn-vue components" — surfaced in tasks phase.

---

### ADR-F7 — AppSidebar collapse state persisted in localStorage

- **Decision**: `AppSidebar.vue` stores its `collapsed: boolean` flag in `localStorage` under the key `alix:sidebar-collapsed`. Loaded on mount; written on every toggle.
- **Context**: Sidebar UX state (collapsed vs expanded) survives page reloads in every enterprise tool.
- **Alternatives considered**:
  - **(a) Pinia ephemeral state** — resets on reload. Cheapest but worst UX.
  - **(b) URL query param** (`?sidebar=collapsed`) — survives reload, deep-linkable, but pollutes every URL.
  - **(c) Cookie** — survives reload, also sent on every HTTP request (wasteful for client-only UI state).
- **Chosen because**:
  - **localStorage is the canonical client-only UI state mechanism.** Sync, persistent, never sent to the server.
  - **No reload flicker.** Read happens on `<script setup>` initialization, before paint.
  - **No URL noise.** URLs stay clean.
  - **Namespaced key** (`alix:`) avoids collision on shared dev environments.
- **Consequences**:
  - **Positive**: correct UX; zero server cost; persists across sessions.
  - **Negative**: SSR-incompatible (out of scope — this is a pure SPA); cleared by browser data wipes (acceptable).

---

### ADR-F8 — AppLayout as a route-level wrapper (children pattern)

- **Decision**: `AppLayout.vue` is the parent route component for ALL authenticated routes. Vue Router children pattern: parent `{ path: '/', component: AppLayout, meta: { requiresAuth: true }, children: [ /dashboard, /clients, /products, /services ] }`. `AppLayout` renders `<AppSidebar />` + `<main><RouterView /></main>`.
- **Context**: Vue Router supports three layout strategies — per-route layout components, slot composition in App.vue, parent-route wrappers.
- **Alternatives considered**:
  - **(a) Layout per route** — each view imports and renders `<AppLayout>`. Requires every new view to remember the wrap.
  - **(b) Slot composition in App.vue** — `App.vue` conditionally renders `AppLayout` based on route meta. Smells: mixes layout logic into the top-level component.
- **Chosen because**:
  - **DRY.** AppLayout declared ONCE in the router; every authenticated child route inherits it. Forgetting the wrap is impossible.
  - **Idiomatic Vue Router.** Nested routes with parent layout is the documented pattern for shared chrome.
  - **Composable with auth guard.** `meta: { requiresAuth: true }` on the parent route cascades to all children — single place to declare "this whole section is auth-required".
- **Consequences**:
  - **Positive**: zero-boilerplate layout for any new authenticated view; centralized auth gating.
  - **Negative**: `/login` (no AppLayout) sits as a sibling route, not a child. Two top-level routes (`/` with AppLayout + `/login` raw). Acceptable: the login view DOES NOT want the sidebar; this split mirrors the auth boundary.

---

### ADR-F9 — Confirm Dialog before delete (no inline "Are you sure?")

- **Decision**: Delete actions open a shadcn-vue `Dialog` with "Are you sure you want to delete {entityName}?" + Cancel / Confirm buttons. NO inline "click trash, get a second trash icon to confirm" pattern; NO undo toast.
- **Context**: Destructive actions need friction. The level of friction is the UX choice.
- **Alternatives considered**:
  - **(a) Undo toast** — delete happens immediately; a toast appears with "Undo" for 5s.
  - **(b) Type-to-confirm input** — user types the entity name to confirm. Maximum friction.
- **Chosen because**:
  - **Dialog is the discoverable, accessible default.** Focus trap, ESC closes, ARIA labeled — all handled by shadcn-vue's underlying Reka UI primitive.
  - **Undo toast requires implementation infrastructure** we don't have (toast queue, action handlers, optimistic rollback). The "delete-then-undo" pattern is ALSO an optimistic UI variant (ADR-F5 rejects optimistic).
  - **Type-to-confirm is overkill** for a demo where deletes are soft and reversible (ADR-B4).
- **Consequences**:
  - **Positive**: established pattern; accessible; consistent across all 3 entities.
  - **Negative**: one extra click per delete. Acceptable — destructive actions SHOULD have friction.

---

## 3. Data Model

### Migrations (Postgres, Laravel `Schema::create`)

#### `clients` table

| Column | Type | Constraints |
|--------|------|-------------|
| id | bigInteger PK | auto-increment |
| name | varchar(255) | NOT NULL |
| email | varchar(255) | NULL |
| phone | varchar(255) | NULL |
| created_at | timestamp | NULL |
| updated_at | timestamp | NULL |
| deleted_at | timestamp | NULL — `SoftDeletes` |

#### `products` table

| Column | Type | Constraints |
|--------|------|-------------|
| id | bigInteger PK | auto-increment |
| name | varchar(255) | NOT NULL |
| description | text | NULL |
| price | decimal(10,2) | NOT NULL |
| stock | integer (unsigned) | NOT NULL |
| created_at | timestamp | NULL |
| updated_at | timestamp | NULL |
| deleted_at | timestamp | NULL — `SoftDeletes` |

#### `services` table

| Column | Type | Constraints |
|--------|------|-------------|
| id | bigInteger PK | auto-increment |
| name | varchar(255) | NOT NULL |
| description | text | NULL |
| price | decimal(10,2) | NOT NULL |
| required_product_id | bigInteger | NULL — FK → products(id) ON DELETE SET NULL |
| created_at | timestamp | NULL |
| updated_at | timestamp | NULL |
| deleted_at | timestamp | NULL — `SoftDeletes` |

### Relationship diagram

```
┌────────────┐                  ┌────────────┐                  ┌────────────┐
│  clients   │                  │  products  │ ◄─── set null ───│  services  │
│────────────│                  │────────────│      (FK)        │────────────│
│ id         │                  │ id         │                  │ id         │
│ name       │                  │ name       │                  │ name       │
│ email?     │                  │ price      │                  │ price      │
│ phone?     │                  │ stock      │                  │ required_  │
│ deleted_at │                  │ deleted_at │                  │   product_ │
└────────────┘                  └────────────┘                  │   id?      │
                                                                │ deleted_at │
                                                                └────────────┘
   (will be referenced by sales-engine — sales.client_id, sales.product_id, sales.service_id)
```

Eloquent relations:
- `Service::requiredProduct()` → `belongsTo(Product::class, 'required_product_id')`
- `Product::dependentServices()` → `hasMany(Service::class, 'required_product_id')` (defined but unused in entity-crud; available for future use)

---

## 4. API Surface

All routes are inside the existing `auth:sanctum` middleware group in `routes/api.php`. CORS, session, CSRF middleware all inherit from auth-sanctum.

| Method | Path | Auth | Request | Response | Notes |
|---|---|---|---|---|---|
| GET    | `/api/clients`              | sanctum | — | 200 `{ data: [Client], meta, links }` | Paginated (per_page default 15) |
| POST   | `/api/clients`              | sanctum | `StoreClientRequest` JSON | 201 `Client` | 422 on validation error |
| GET    | `/api/clients/{id}`         | sanctum | — | 200 `Client` | 404 if not found / soft-deleted |
| PATCH  | `/api/clients/{id}`         | sanctum | `UpdateClientRequest` JSON | 200 `Client` | 422 on validation error |
| DELETE | `/api/clients/{id}`         | sanctum | — | 204 | Sets `deleted_at` (soft delete) |
| GET    | `/api/products`             | sanctum | — | 200 `{ data: [Product], meta, links }` | Paginated |
| POST   | `/api/products`             | sanctum | `StoreProductRequest` JSON | 201 `Product` | 422 on validation error |
| GET    | `/api/products/{id}`        | sanctum | — | 200 `Product` | 404 if not found / soft-deleted |
| PATCH  | `/api/products/{id}`        | sanctum | `UpdateProductRequest` JSON | 200 `Product` | 422 on validation error |
| DELETE | `/api/products/{id}`        | sanctum | — | 204 | Soft delete |
| GET    | `/api/services`             | sanctum | — | 200 `{ data: [Service], meta, links }` | Paginated; eager-loads `requiredProduct` |
| POST   | `/api/services`             | sanctum | `StoreServiceRequest` JSON | 201 `Service` | 422 on validation error |
| GET    | `/api/services/{id}`        | sanctum | — | 200 `Service` | 404 if not found / soft-deleted |
| PATCH  | `/api/services/{id}`        | sanctum | `UpdateServiceRequest` JSON | 200 `Service` | 422 on validation error |
| DELETE | `/api/services/{id}`        | sanctum | — | 204 | Soft delete |

Response shapes (per ADR-B6 + ADR-B7):
- Single resource: bare JSON object `{ "id": 1, "name": "Acme", ... }`.
- Index (paginated): `{ "data": [...], "meta": { "current_page", "per_page", "total", "last_page" }, "links": { "first", "last", "prev", "next" } }`. Note: the `data` key comes from Laravel's paginator, not from the JsonResource wrap (which is disabled by `withoutWrapping()`).
- Validation error (422): `{ "message": "...", "errors": { "field_name": ["message"] } }`. Standard Laravel.
- Auth error (401): `{ "message": "Unauthenticated." }`. Standard Sanctum.

---

## 5. Frontend Component Tree

```
main.ts
└── App.vue (RouterView)
    ├── /login (no layout)
    │   └── LoginView.vue                              ← from auth-sanctum
    │
    └── / (AppLayout — meta: { requiresAuth: true })   ← new in entity-crud
        ├── <AppSidebar />                             ← new in entity-crud
        │   ├── nav: Dashboard, Clients, Products, Services
        │   ├── Sales (disabled — "coming in sales-engine")
        │   ├── localStorage: alix:sidebar-collapsed
        │   └── footer: user identity + logout
        │
        └── <main><RouterView /></main>
            ├── /dashboard
            │   └── DashboardView.vue                  ← from auth-sanctum (layout-stripped)
            │
            ├── /clients
            │   └── ClientsView.vue                    ← new
            │       ├── <header>: title + "New Client" button
            │       ├── <AgGridVue> (12 rows, sort + filter + pagination)
            │       └── <Sheet> (create/edit mode)
            │           └── <ClientForm>               ← new
            │               ├── Vee-Validate useForm + toTypedSchema(clientSchema)
            │               └── Input × name, email, phone + submit Button
            │       └── <Dialog> (delete confirmation)
            │
            ├── /products
            │   └── ProductsView.vue                   ← new (analogous shape)
            │       └── <Sheet> + <ProductForm>: name, description (textarea), price, stock
            │
            └── /services
                └── ServicesView.vue                   ← new
                    └── <Sheet> + <ServiceForm>: name, description, price, required_product_id (Select dropdown)
```

UI components built (under `components/ui/`): `sheet`, `dialog`, `badge`, `select`, `form`, `separator`, `tooltip`. All built manually per ADR-F6.

---

## 6. Store Shape (TypeScript sketches)

All three stores follow the same composition-style structure. Shown: `clients.ts`. Products and services mirror with their own types and endpoints.

```ts
// apps/web/src/stores/clients.ts
import { defineStore } from 'pinia'
import { ref } from 'vue'
import { client } from '@/api/client'
import type { Client, ClientPayload } from '@/types/client'

export const useClientsStore = defineStore('clients', () => {
  const items = ref<Client[]>([])
  const loading = ref(false)
  const error = ref<string | null>(null)

  async function list(): Promise<void> {
    loading.value = true
    error.value = null
    try {
      // ADR-B8: index returns paginated envelope; read .data.data
      const response = await client.get<{ data: Client[] }>('/api/clients', { params: { per_page: 200 } })
      items.value = response.data.data
    } catch (e) {
      error.value = 'Failed to load clients'
      throw e
    } finally {
      loading.value = false
    }
  }

  async function get(id: number): Promise<Client> {
    // ADR-B7: single resource is bare JSON; read .data
    const response = await client.get<Client>(`/api/clients/${id}`)
    return response.data
  }

  async function create(payload: ClientPayload): Promise<Client> {
    const response = await client.post<Client>('/api/clients', payload)
    await list() // ADR-F5: re-fetch (no optimistic)
    return response.data
  }

  async function update(id: number, payload: Partial<ClientPayload>): Promise<Client> {
    const response = await client.patch<Client>(`/api/clients/${id}`, payload)
    await list()
    return response.data
  }

  async function remove(id: number): Promise<void> {
    await client.delete(`/api/clients/${id}`)
    await list()
  }

  return { items, loading, error, list, get, create, update, remove }
})
```

```ts
// apps/web/src/types/client.ts
export interface Client {
  id: number
  name: string
  email: string | null
  phone: string | null
  created_at: string
  updated_at: string
}

export interface ClientPayload {
  name: string
  email?: string | null
  phone?: string | null
}
```

```ts
// apps/web/src/types/product.ts
export interface Product {
  id: number
  name: string
  description: string | null
  price: string   // decimal(10,2) serialized as string by Laravel
  stock: number
  created_at: string
  updated_at: string
}

export interface ProductPayload {
  name: string
  description?: string | null
  price: number
  stock: number
}
```

```ts
// apps/web/src/types/service.ts
import type { Product } from './product'

export interface Service {
  id: number
  name: string
  description: string | null
  price: string
  required_product_id: number | null
  requiredProduct: Product | null   // populated when eager-loaded (ADR-B9)
  created_at: string
  updated_at: string
}

export interface ServicePayload {
  name: string
  description?: string | null
  price: number
  required_product_id?: number | null
}
```

`useProductsStore` and `useServicesStore` follow the same shape with their respective types.

---

## 7. Error Handling

| Status | Origin | Surfaced where | Surfaced how |
|---|---|---|---|
| 401 | Any endpoint | axios response interceptor (from auth-sanctum) | Sets `auth.user = null`, redirects to `/login`. No toast — the redirect IS the signal. |
| 422 | POST/PATCH (validation) | Form component (`ClientForm`, `ProductForm`, `ServiceForm`) | `try/catch` around the store action call; map `error.response.data.errors` into Vee-Validate's `setErrors()` so each field shows its server-side error inline. Generic `submitError` ref for top-level message. Pattern carried over from `LoginView`. |
| 404 | GET `/{id}` | Pinia store action (`get(id)`) | Re-throws the AxiosError; caller (Sheet open in edit mode) shows a toast "Record not found" and closes the Sheet. Refreshes the list (the row may have been deleted by another session). |
| 500 | Any | axios interceptor (passes through; not handled globally) | Pinia store action sets `store.error = 'Something went wrong'`; view renders a banner above the grid. Action also re-throws so the calling component (Sheet form) can show a `submitError`. |

Toast vs inline:
- **Inline (within Sheet form)**: 422 validation errors (per-field) + 500 on submit (top-level). User can correct and retry without losing context.
- **Top-of-page banner**: 500 on list fetch (no Sheet context). Banner offers a "Retry" button calling `store.list()` again.
- **No toast component in this change.** Adding a toast subsystem (queue, animations, dismiss-on-route-change) is a polish task. Inline + banner covers all cases.

---

## 8. Risks

| # | Risk | Severity | Mitigation |
|---|---|---|---|
| 1 | shadcn-vue CLI broken on Tailwind v4 (carried from auth-sanctum) | CRITICAL | First frontend task is "build 7 components manually from upstream shells". Components list: `sheet`, `dialog`, `badge`, `select`, `form`, `separator`, `tooltip`. Pattern is established (Card/Input/Label/Button from auth-sanctum). ADR-F6. |
| 2 | `JsonResource::withoutWrapping()` forgotten → frontend reads `.data.data.data` | WARNING | First backend task modifies `AppServiceProvider::boot()` (one line). Verified by Success Criterion #2 (`curl` returns bare array, not `{data:[...]}`). ADR-B7. |
| 3 | AG Grid + Sheet focus trap conflict (both try to capture keyboard focus) | WARNING | Sheet `@open` handler explicitly blurs the active grid cell (`(document.activeElement as HTMLElement)?.blur()`) before Reka UI takes over focus. Sheet `@close` returns focus to the row that was being edited (via row ID lookup). Documented in `ClientsView.vue` / `ProductsView.vue` / `ServicesView.vue`. |
| 4 | `requiredProduct` is `null` after soft-delete of the related Product | WARNING | `ServiceResource::toArray()` uses `whenLoaded('requiredProduct')`; frontend `Service` type marks `requiredProduct: Product \| null`. AG Grid column renderer for "Required Product" handles `null` → renders em-dash "—". ServiceForm's Product dropdown excludes trashed Products (default Eloquent query). |
| 5 | Pinia store re-fetches on every view mount (no cache) | INFO | Acceptable for demo scale (sub-50ms local). Future optimization: timestamp last fetch; skip re-fetch if within 5s. Out of scope. |
| 6 | `services.required_product_id` FK references a SoftDeletable Product — FK constraint behavior under physical DELETE is SET NULL (ADR-B5); under SoftDelete the FK is preserved (Eloquent excludes trashed in queries) | WARNING | Documented in ADR-B5. ServiceResource tolerates `requiredProduct === null`. ServiceForm Product dropdown only lists non-trashed Products. |
| 7 | Seeder ordering: services seed must run AFTER products (FK reference) | INFO | `DatabaseSeeder::run()` calls factories in strict order: Clients → Products → Services. ServiceFactory accepts an explicit `requiredProductId` parameter; seeder passes valid Product IDs for half the records, `null` for the other half. |
| 8 | AG Grid theme CSS import order (`ag-grid.css` + `ag-theme-quartz.css` must come AFTER `app.css` so theme overrides land last) | INFO | `main.ts` import order: `import './app.css'` THEN `import 'ag-grid-community/styles/ag-grid.css'` THEN `import 'ag-grid-community/styles/ag-theme-quartz.css'`. Documented in `main.ts` comment. |
| 9 | `decimal(10,2)` columns serialized as STRINGS by Laravel (`"19.99"` not `19.99`) | INFO | Frontend `Product.price` typed as `string`. AG Grid `valueFormatter` parses via `parseFloat()` and formats as currency. Form input bound to a `number` ref via `v-model.number`; payload sent as JSON number — Laravel happily accepts both. |
| 10 | `auth.user` access in `AppSidebar` before hydration | INFO | The router guard (`auth-sanctum`) ensures `auth.user !== null` BEFORE any authenticated route renders (calls `fetchUser()` on first navigation). AppSidebar can safely read `auth.user.name` without `v-if` guard. |

---

## 9. Open Questions

- [ ] **None blocking.** All architectural decisions are taken; all risks have mitigations. Specs and tasks phases can proceed.
