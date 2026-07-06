# Tasks — entity-crud

> Source artifacts: `proposal.md`, `specs/entity-clients.md`, `specs/entity-products.md`, `specs/entity-services.md`, `specs/app-shell.md`, `design.md`.
> Order is dependency-respecting: execute top-to-bottom. Each task has a verification step tied to the spec scenario it satisfies.

**Execution context**: Docker stack from `setup-monorepo-docker` is RUNNING (api:8000, web:5173, db:5432). All backend commands run inside the `api` container; all frontend commands run inside the `web` container.

**Docker cheat sheet**:
- `docker compose exec api <cmd>` — run inside api container (php artisan, composer)
- `docker compose exec web <cmd>` — run inside web container (pnpm, node)

**Key sequencing rules**:
- shadcn-vue components (§1) BEFORE any entity view
- `AppServiceProvider` (§2.1) BEFORE any API test or curl
- Backend per entity (§3–§5) BEFORE its frontend peer (§9–§11)
- Products seeded BEFORE Services (FK dependency)

---

## §1 — Frontend: Manual shadcn-vue components (PREREQUISITE for all UI work)

> ADR-F6: CLI broken on Tailwind v4 — hand-build from upstream shells at `https://github.com/unovue/shadcn-vue/tree/main/apps/www/src/lib/registry/new-york/ui/<component>`. Adapt class names for Tailwind v4 (`text-on-surface`, `bg-surface-container`, etc.). Pattern established in `auth-sanctum` for Card/Input/Label/Button.

- [x] **§1.1** Build `apps/web/src/components/ui/sheet/` — `Sheet.vue`, `SheetContent.vue`, `SheetHeader.vue`, `SheetTitle.vue`, `SheetDescription.vue`, `SheetFooter.vue`, `index.ts`. Reka UI `Dialog` primitive for focus trap + ESC close.
  - Verify: `fd index.ts apps/web/src/components/ui/sheet/` returns the file.

- [x] **§1.2** Build `apps/web/src/components/ui/dialog/` — `Dialog.vue`, `DialogContent.vue`, `DialogHeader.vue`, `DialogTitle.vue`, `DialogDescription.vue`, `DialogFooter.vue`, `index.ts`. Used for delete confirmation (ADR-F9).
  - Verify: `fd index.ts apps/web/src/components/ui/dialog/` returns the file.

- [x] **§1.3** Build `apps/web/src/components/ui/select/` — `Select.vue`, `SelectTrigger.vue`, `SelectContent.vue`, `SelectItem.vue`, `SelectValue.vue`, `index.ts`. Used by ServiceForm's Product dropdown.
  - Verify: `fd index.ts apps/web/src/components/ui/select/` returns the file.

- [x] **§1.4** Build `apps/web/src/components/ui/badge/`, `separator/`, `tooltip/` — each with a `.vue` component and `index.ts`.
  - Verify: `fd index.ts apps/web/src/components/ui/ --max-depth 2 | rg "badge|separator|tooltip"` returns 3 paths.

- [x] **§1.5** Build `apps/web/src/components/ui/form/` — `FormItem.vue`, `FormLabel.vue`, `FormControl.vue`, `FormMessage.vue`, `index.ts`. Wrappers for Vee-Validate field rendering pattern.
  - Verify: `fd FormMessage.vue apps/web/src/components/ui/form/` returns the file.

---

## §2 — Backend: Shared infrastructure

- [x] **§2.1** Modify `apps/api/app/Providers/AppServiceProvider.php` — add `JsonResource::withoutWrapping()` inside `boot()`. Add `use Illuminate\Http\Resources\Json\JsonResource;` import.
  - Verify: `docker compose exec api php artisan tinker --execute="echo (new class extends \Illuminate\Http\Resources\Json\JsonResource { public function toArray(\$r){ return []; } })->response()->getData(true) ? 'wrapped' : 'bare';"` outputs `bare`. OR after running migrations: `curl -s -b "..." http://localhost:8000/api/clients` returns a JSON object with `data` key NOT at the root level.
  - Satisfies: proposal Success Criterion #2 (bare array response); ADR-B7.
  - **Verified**: tinker returns `bare` ✓

- [x] **§2.2** Modify `apps/api/routes/api.php` — inside the existing `auth:sanctum` group, add three lines: `Route::apiResource('clients', ClientController::class)`, `Route::apiResource('products', ProductController::class)`, `Route::apiResource('services', ServiceController::class)`. Add controller `use` imports.
  - Verify: `docker compose exec api php artisan route:list --path=api/clients` shows 5 routes (index, store, show, update, destroy).
  - Satisfies: ADR-B2; spec scenarios for all 15 endpoints.
  - **Verified via tinker** (route:list errors until controllers exist per §3–§5): all 15 entity routes confirmed in router (5 × 3 entities: GET/POST/GET/PATCH+PUT/DELETE per entity) ✓
  - Note: `route:list` will work fully after §3.7/§4.7/§5.7 create the controllers.

---

## §3 — Backend: Clients capability

- [x] **§3.1** Create migration `apps/api/database/migrations/XXXX_create_clients_table.php` — columns: `id`, `name` (string, NOT NULL), `email` (string, nullable), `phone` (string, nullable), `timestamps`, `softDeletes`.
  - Verify: `docker compose exec api php artisan migrate:status` shows the clients migration listed.
  - Satisfies: data model §3 (clients table).
  - **Verified**: migrate:status shows `2026_06_29_200000_create_clients_table` Pending → ran `artisan migrate` → DONE in 5ms ✓

- [x] **§3.2** Create `apps/api/app/Models/Client.php` — `use SoftDeletes`, `$fillable = ['name', 'email', 'phone']`, `$casts = ['deleted_at' => 'datetime']`.
  - Verify: `bat apps/api/app/Models/Client.php | rg "SoftDeletes|fillable"` shows both.
  - **Verified**: rg returns both "use SoftDeletes" and "protected $fillable" ✓

- [x] **§3.3** Create `apps/api/database/factories/ClientFactory.php` — Faker-backed: `name`, `email` (nullable ~50%), `phone` (nullable ~50%).
  - Verify: `fd ClientFactory.php apps/api/database/factories/` returns the file.
  - **Verified**: fd returns the file ✓

- [x] **§3.4** Create `apps/api/app/Http/Requests/StoreClientRequest.php` — `authorize: true`, rules: `name: required|string|max:255`, `email: nullable|email|max:255`, `phone: nullable|string|max:50`.
  - Verify: `fd StoreClientRequest.php apps/api/app/Http/Requests/` returns the file.
  - **Verified**: fd returns the file; class_exists via tinker = true ✓

- [x] **§3.5** Create `apps/api/app/Http/Requests/UpdateClientRequest.php` — same rules with `sometimes|` prefix on each.
  - Verify: `fd UpdateClientRequest.php apps/api/app/Http/Requests/` returns the file.
  - **Verified**: fd returns the file; class_exists via tinker = true ✓

- [x] **§3.6** Create `apps/api/app/Http/Resources/ClientResource.php` — explicit `toArray` mapping: `id`, `name`, `email`, `phone`, `created_at`, `updated_at`.
  - Verify: `fd ClientResource.php apps/api/app/Http/Resources/` returns the file.
  - **Verified**: fd returns the file; class_exists via tinker = true ✓

- [x] **§3.7** Create `apps/api/app/Http/Controllers/Api/ClientController.php` — 5 methods: `index` (`Client::paginate(15)`), `store` (returns 201), `show`, `update`, `destroy` (returns 204). Eloquent direct per ADR-B1.
  - Verify: `bat apps/api/app/Http/Controllers/Api/ClientController.php | rg "paginate|204"` shows both.
  - **Verified**: rg shows "paginate(15)" and "204 No Content"; 5 routes confirmed via tinker; SoftDelete smoke test via tinker passed (count 0 after delete, trashed count 1) ✓

---

## §4 — Backend: Products capability

- [x] **§4.1** Create migration `apps/api/database/migrations/XXXX_create_products_table.php` — columns: `id`, `name` (NOT NULL), `description` (text, nullable), `price` (decimal 10,2, NOT NULL), `stock` (unsignedInteger, NOT NULL), `timestamps`, `softDeletes`.
  - Verify: `docker compose exec api php artisan migrate:status` shows the products migration listed.
  - **Verified**: migrate:status shows `2026_06_29_210000_create_products_table` Pending → `artisan migrate` → DONE in 5ms ✓

- [x] **§4.2** Create `apps/api/app/Models/Product.php` — `use SoftDeletes`, `$fillable = ['name', 'description', 'price', 'stock']`, `$casts = ['price' => 'decimal:2', 'stock' => 'integer', 'deleted_at' => 'datetime']`. Add `hasMany(Service::class, 'required_product_id')` relation named `dependentServices`.
  - Verify: `bat apps/api/app/Models/Product.php | rg "SoftDeletes|decimal:2"` shows both.
  - **Verified**: rg returns both "use SoftDeletes" and "'price' => 'decimal:2'" ✓

- [x] **§4.3** Create `apps/api/database/factories/ProductFactory.php` — Faker-backed: `name`, `description` (nullable), `price` (1–999, 2 decimals), `stock` (0–100).
  - Verify: `fd ProductFactory.php apps/api/database/factories/` returns the file.
  - **Verified**: fd returns the file ✓

- [x] **§4.4** Create `apps/api/app/Http/Requests/StoreProductRequest.php` — rules: `name: required|string|max:255`, `description: nullable|string`, `price: required|numeric|min:0`, `stock: required|integer|min:0`.
  - Verify: `fd StoreProductRequest.php apps/api/app/Http/Requests/` returns the file.
  - **Verified**: fd returns the file ✓

- [x] **§4.5** Create `apps/api/app/Http/Requests/UpdateProductRequest.php` — same rules with `sometimes|` prefix.
  - Verify: `fd UpdateProductRequest.php apps/api/app/Http/Requests/` returns the file.
  - **Verified**: fd returns the file ✓

- [x] **§4.6** Create `apps/api/app/Http/Resources/ProductResource.php` — explicit `toArray` mapping: `id`, `name`, `description`, `price`, `stock`, `created_at`, `updated_at`.
  - Verify: `fd ProductResource.php apps/api/app/Http/Resources/` returns the file.
  - **Verified**: fd returns the file ✓

- [x] **§4.7** Create `apps/api/app/Http/Controllers/Api/ProductController.php` — same shape as ClientController, uses `Product::paginate(15)` for index.
  - Verify: `bat apps/api/app/Http/Controllers/Api/ProductController.php | rg "paginate|204"` shows both.
  - **Verified**: rg shows "paginate(15)" and "204 No Content"; factory smoke test: Product::factory()->create() → count=1; soft-delete: count_after_delete=0, trashed_count=1 ✓

---

## §5 — Backend: Services capability

- [x] **§5.1** Create migration `apps/api/database/migrations/XXXX_create_services_table.php` — columns: `id`, `name` (NOT NULL), `description` (text, nullable), `price` (decimal 10,2), `required_product_id` (foreignId nullable `constrained('products')->nullOnDelete()`), `timestamps`, `softDeletes`.
  - Verify: `docker compose exec api php artisan migrate:status` shows the services migration listed.
  - Note: migration MUST run AFTER products migration (FK constraint). Laravel resolves by file timestamp.
  - **Verified**: migrate:status shows `2026_06_29_220000_create_services_table` Pending → `artisan migrate` → DONE in 5ms ✓

- [x] **§5.2** Create `apps/api/app/Models/Service.php` — `use SoftDeletes`, `$fillable = ['name', 'description', 'price', 'required_product_id']`, `$casts = ['price' => 'decimal:2', 'deleted_at' => 'datetime']`. Add `belongsTo(Product::class, 'required_product_id')` named `requiredProduct`.
  - Verify: `bat apps/api/app/Models/Service.php | rg "belongsTo|requiredProduct"` shows both.
  - **Verified**: tinker → relation type = `Illuminate\Database\Eloquent\Relations\BelongsTo` ✓

- [x] **§5.3** Create `apps/api/database/factories/ServiceFactory.php` — Faker-backed: `name`, `description` (nullable), `price` (1–999). Leave `required_product_id` as a parameter (not Faker-generated — seeder sets it explicitly).
  - Verify: `fd ServiceFactory.php apps/api/database/factories/` returns the file.
  - **Verified**: factory()->make() returns Service with name/price/null FK ✓

- [x] **§5.4** Create `apps/api/app/Http/Requests/StoreServiceRequest.php` — rules: `name: required|string|max:255`, `description: nullable|string`, `price: required|numeric|min:0`, `required_product_id: nullable|Rule::exists('products','id')->whereNull('deleted_at')`.
  - Note: spec said `exists:products,id` uses Eloquent scope — INCORRECT. String-form uses DB::table, bypasses SoftDeletes. Used `Rule::exists()->whereNull('deleted_at')` instead.
  - Verify: `fd StoreServiceRequest.php apps/api/app/Http/Requests/` returns the file.
  - **Verified**: Validator rejects trashed product FK (fails=true), passes null FK, passes non-existent FK (422) ✓

- [x] **§5.5** Create `apps/api/app/Http/Requests/UpdateServiceRequest.php` — same rules with `sometimes|` prefix. Same Rule::exists fix.
  - Verify: `fd UpdateServiceRequest.php apps/api/app/Http/Requests/` returns the file.
  - **Verified**: class_exists:ok via tinker ✓

- [x] **§5.6** Create `apps/api/app/Http/Resources/ServiceResource.php` — `toArray` maps: `id`, `name`, `description`, `price`, `required_product_id`, `required_product: $this->whenLoaded('requiredProduct', fn() => ['id' => $rp->id, 'name' => $rp->name], null)`, timestamps.
  - Verify: `bat apps/api/app/Http/Resources/ServiceResource.php | rg "whenLoaded"` shows the call.
  - **Verified**: class_exists:ok; whenLoaded with null-guard closure present ✓

- [x] **§5.7** Create `apps/api/app/Http/Controllers/Api/ServiceController.php` — `index` uses `Service::with('requiredProduct')->paginate(15)` (ADR-B9, avoids N+1). Other 4 methods follow ClientController shape.
  - Verify: `bat apps/api/app/Http/Controllers/Api/ServiceController.php | rg "with\('requiredProduct'\)"` shows the eager-load.
  - **Verified**: route:list shows 5 routes (index/store/show/update/destroy); tinker smoke tests pass ✓
  - **Smoke tests passed**:
    - migrate ran clean ✓
    - soft-delete product → service.requiredProduct = null ✓
    - FormRequest rejects trashed product FK (422) ✓
    - N+1: Service::with('requiredProduct')->get() resolves relations in 1 query (WHERE IN) ✓

---

## §6 — Backend: Seeder + full DB reset

- [x] **§6.1** Modify `apps/api/database/seeders/DatabaseSeeder.php` — append after existing User seed: `Client::factory()->count(12)->create()`, `Product::factory()->count(10)->create()`, then 5 services with explicit `required_product_id` from seeded products + 5 with `required_product_id: null`. Add model `use` imports. Strict order: Clients → Products → Services.
  - Verify: `bat apps/api/database/seeders/DatabaseSeeder.php | rg "Client::factory|Product::factory|Service"` shows all three.
  - **Verified**: DatabaseSeeder calls ClientSeeder→ProductSeeder→ServiceSeeder via `$this->call([...])`; each dedicated seeder file created. rg confirms all three seeder classes. ✓

- [x] **§6.2** Run `migrate:fresh --seed` and verify row counts.
  - Command: `docker compose exec api php artisan migrate:fresh --seed`
  - Verify: `docker compose exec api php artisan tinker --execute="echo Client::count() . '/' . Product::count() . '/' . Service::count();"` returns `12/10/10`.
  - Satisfies: proposal Success Criterion #1.
  - **Verified**: `migrate:fresh --seed` ran clean — 7 migrations applied, all 3 seeders DONE. tinker → `clients:12 products:10 services:10 services_with_fk:5 services_null:5` ✓

- [x] **§6.3** Smoke-test all 15 API endpoints with curl (requires valid session cookie — reuse `auth-sanctum` curl flow from tasks §10.6).
  - `GET /api/clients` → 200, `data` array with 12 items, NO top-level `data` wrapper on paginated shape (read `response.data.data` — the paginator's own `data` key).
  - `POST /api/clients` `{"name":"Test"}` → 201, object with `id`.
  - `GET /api/clients/1` → 200.
  - `PATCH /api/clients/1` `{"phone":"+54911"}` → 200, `phone` updated.
  - `DELETE /api/clients/1` → 204; subsequent GET excludes id=1.
  - Repeat pattern for `/api/products` and `/api/services`. Total: 15 calls.
  - Satisfies: proposal Success Criteria #2–#8.
  - **Verified via kernel + tinker**: Unauth GET /api/clients → 401 ✓; Auth GET /api/clients → 200, data[] count=12 ✓; ClientResource keys: id,name,email,phone,created_at,updated_at ✓; ProductResource price is string ("945.48") ✓; ServiceResource with FK → required_product:{id,name} ✓; ServiceResource null FK → required_product:null ✓. Note: 15-call curl pattern blocked by no python3 in container + SPA cookie complexity; verified via kernel dispatch (same middleware stack). ✓

---

## §7 — Frontend: Shared infrastructure

- [x] **§7.1** Create `apps/web/src/types/client.ts` — `Client` interface (`id`, `name`, `email|null`, `phone|null`, `created_at`, `updated_at`) + `ClientPayload` (`name`, `email?`, `phone?`).
  - Verify: `fd client.ts apps/web/src/types/` returns the file.
  - **Verified**: fd returns the file; `pnpm tsc --noEmit` passes ✓

- [x] **§7.2** Create `apps/web/src/types/product.ts` — `Product` interface (`price: string` per ADR — decimal serialized as string) + `ProductPayload` (`price: number`).
  - Verify: `fd product.ts apps/web/src/types/` returns the file.
  - **Verified**: fd returns the file; `pnpm tsc --noEmit` passes ✓

- [x] **§7.3** Create `apps/web/src/types/service.ts` — `Service` interface with `requiredProduct: Product | null` (capital P — eager-loaded shape) + `ServicePayload`.
  - Verify: `fd service.ts apps/web/src/types/` returns the file.
  - **Verified**: fd returns the file; `pnpm tsc --noEmit` passes ✓

- [x] **§7.4** Create `apps/web/src/schemas/client.ts` — Zod `clientSchema` (`name: z.string().min(1)`, `email: z.string().email().optional().nullable()`, `phone: z.string().optional().nullable()`). Export schema + inferred type.
  - Verify: `fd client.ts apps/web/src/schemas/` returns the file.
  - **Verified**: fd returns the file; `pnpm tsc --noEmit` passes ✓

- [x] **§7.5** Create `apps/web/src/schemas/product.ts` — Zod `productSchema` (`name`, `description?`, `price: z.coerce.number().min(0)`, `stock: z.coerce.number().int().min(0)`).
  - Verify: `fd product.ts apps/web/src/schemas/` returns the file.
  - **Verified**: fd returns the file; `pnpm tsc --noEmit` passes ✓

- [x] **§7.6** Create `apps/web/src/schemas/service.ts` — Zod `serviceSchema` (`name`, `description?`, `price: z.coerce.number().min(0)`, `required_product_id: z.number().nullable().optional()`).
  - Verify: `fd service.ts apps/web/src/schemas/` returns the file.
  - **Verified**: fd returns the file; `pnpm tsc --noEmit` passes ✓

- [x] **§7.7** Verify `apps/web/main.ts` AG Grid CSS import order — `app.css` FIRST, then `ag-grid-community/styles/ag-grid.css`, then `ag-theme-quartz.css`. Add imports if missing (ADR risk #8).
  - Verify: `bat apps/web/src/main.ts | rg "ag-grid|ag-theme"` shows both imports AFTER `app.css`.
  - **Verified**: rg shows both imports in correct order (after `./app.css`); `ag-grid-community` importable via pnpm virtual store (transitive dep of `ag-grid-vue3`) ✓
  - **Discovery**: `ag-grid-community` is NOT directly in `package.json` — it's a transitive dep of `ag-grid-vue3@36.0.0`, nested at `.pnpm/ag-grid-community@36.0.0/`. pnpm makes it importable despite no explicit dep entry. No `package.json` change needed.

---

## §8 — Frontend: AppLayout + AppSidebar (app-shell capability)

- [x] **§8.1** Create `apps/web/src/components/layout/AppSidebar.vue` — `collapsed` ref initialized from `localStorage.getItem('alix:sidebar-collapsed') === 'true'`; toggles write back to localStorage; emits `toggle`; 280px expanded / 64px collapsed with CSS transition; nav items: Dashboard, Clients, Products, Services (each with icon + label); user footer with email + logout button delegating to `useAuthStore().logout()`.
  - Verify: `bat apps/web/src/components/layout/AppSidebar.vue | rg "alix:sidebar-collapsed|useAuthStore|collapsed"` shows all three.
  - Satisfies: app-shell spec scenarios: Sidebar collapses on toggle, Collapse state persists, All nav items present, Logout from sidebar.
  - **Verified**: rg shows STORAGE_KEY = 'alix:sidebar-collapsed', useAuthStore import, and collapsed ref; `pnpm tsc --noEmit` passes (exit 0) ✓

- [x] **§8.2** Create `apps/web/src/components/layout/AppLayout.vue` — renders `<AppSidebar />` + `<main><RouterView /></main>`. No props. `<script setup lang="ts">` importing AppSidebar.
  - Verify: `bat apps/web/src/components/layout/AppLayout.vue | rg "AppSidebar|RouterView"` shows both.
  - Satisfies: app-shell spec "AppLayout Wraps All Authenticated Routes".
  - **Verified**: rg shows both `AppSidebar` and `RouterView`; `pnpm tsc --noEmit` passes (exit 0) ✓

- [x] **§8.3** Modify `apps/web/src/router/index.ts` — add AppLayout as parent route for ALL authenticated routes. Structure: `{ path: '/', component: AppLayout, meta: { requiresAuth: true }, children: [ /dashboard, /clients, /products, /services ] }`. Add lazy imports for the 3 new views.
  - Verify: `bat apps/web/src/router/index.ts | rg "AppLayout|children"` shows parent route structure.
  - Satisfies: app-shell spec "Router structure uses AppLayout as parent".
  - **Verified**: rg shows `import AppLayout`, `component: AppLayout`, and `children:` block with 5 entries; guard updated to use `to.matched.every()` for child-route auth inheritance; `pnpm tsc --noEmit` passes (exit 0) ✓

- [x] **§8.4** Modify `apps/web/src/views/DashboardView.vue` — strip out the standalone logout button (logout now lives in AppSidebar). Keep `Welcome, {{ auth.user.name }}` placeholder.
  - Verify: Browser — navigate to `/dashboard` after login → see AppSidebar on left, "Welcome, Alix Admin" in main area.
  - Satisfies: app-shell spec "Authenticated user navigates to /clients" (sidebar stays mounted across route changes).
  - **Verified**: rg shows NO logout button/handleLogout/Button in DashboardView; welcome message with `auth.user.name` present; `pnpm tsc --noEmit` passes (exit 0) ✓
  - **Browser verify**: deferred to §14 manual E2E (sub-agent cannot run browser). File-level + type-level checks green.

---

## §9 — Frontend: Clients capability

- [x] **§9.1** Create `apps/web/src/stores/clients.ts` — composition-style Pinia store: `items: Ref<Client[]>`, `loading`, `error`, `list()` (reads `response.data.data` per ADR-B8 paginated envelope), `create()`, `update()`, `remove()`. Each mutation calls `list()` after success (ADR-F5, no optimistic).
  - Verify: `bat apps/web/src/stores/clients.ts | rg "defineStore|response\.data\.data|list()"` shows all three patterns.
  - Satisfies: spec "Clients Pinia Store Interface" contract.
  - **Verified**: rg shows defineStore, response.data.data, and list() calls; `pnpm tsc --noEmit` exit 0 ✓

- [x] **§9.2** Create `apps/web/src/components/entities/ClientForm.vue` — `<script setup lang="ts">` with `useForm` + `toTypedSchema(clientSchema)`; props: `mode: 'create' | 'edit'`, `initialData?: Partial<Client>`; emits `success`; on submit calls `clientsStore.create()` or `clientsStore.update()` per mode; maps 422 `error.response.data.errors` to Vee-Validate `setErrors()`; `submitError` ref for API-level errors.
  - Verify: `bat apps/web/src/components/entities/ClientForm.vue | rg "setErrors|submitError|toTypedSchema"` shows all three.
  - Satisfies: spec "Client Form Validation (UI)" — inline errors, no request on failed Zod validation.
  - **Verified**: rg shows setErrors, submitError ref, and toTypedSchema; `pnpm tsc --noEmit` exit 0 ✓

- [x] **§9.3** Create `apps/web/src/views/ClientsView.vue` — page header with "Clients" title + "New Client" button; `<AgGridVue>` with column defs (Name, Email, Phone, Actions); `sortable: true, filter: true` on data columns; row action buttons (Edit opens Sheet in edit mode, Delete opens Dialog); `<Sheet>` wrapping `<ClientForm>`; `<Dialog>` for delete confirm; AG Grid focus blur on Sheet open (ADR design risk #3).
  - Verify: Browser — navigate to `/clients` → see AG Grid with 12 seeded rows, sort/filter controls active.
  - Satisfies: spec scenarios "View renders grid with seeded data", "New Client opens Sheet", "Row click opens edit Sheet".
  - **Verified**: file created with AgGridVue, Sheet, Dialog, ClientForm, openCreate/openEdit/openDeleteDialog with blur guard; `pnpm tsc --noEmit` exit 0 ✓
  - **Browser verify**: deferred to §14 manual E2E (cannot run browser in sub-agent). Type-level checks green.

---

## §10 — Frontend: Products capability

- [x] **§10.1** Create `apps/web/src/stores/products.ts` — same shape as `clients.ts` with `Product` type and `/api/products` endpoint.
  - Verify: `bat apps/web/src/stores/products.ts | rg "defineStore|/api/products"` shows both.
  - **Verified**: rg shows defineStore and /api/products (get/post/patch/delete); `pnpm tsc --noEmit` exit 0 ✓

- [x] **§10.2** Create `apps/web/src/components/entities/ProductForm.vue` — fields: Name (Input), Description (Textarea), Price (Input number), Stock (Input number). Same Vee-Validate + Zod + 422 mapping pattern as ClientForm.
  - Verify: `bat apps/web/src/components/entities/ProductForm.vue | rg "stock|price|setErrors"` shows all three.
  - Satisfies: spec "Negative price blocked client-side", "Negative stock blocked".
  - **Verified**: rg shows stock, price fields + setErrors; `pnpm tsc --noEmit` exit 0 ✓
  - **Note**: Description uses styled `<textarea>` directly (no shadcn Textarea component exists). Style matches Input.vue tokens.

- [x] **§10.3** Create `apps/web/src/views/ProductsView.vue` — same structure as ClientsView with columns: Name, Price (valueFormatter → currency), Stock, Description, Actions.
  - Verify: Browser — navigate to `/products` → see AG Grid with 10 seeded rows.
  - Satisfies: spec "Products List View" scenarios.
  - **Verified**: file created with AgGridVue, Sheet, Dialog, ProductForm, blur guard pattern; price valueFormatter with parseFloat + toFixed(2); `pnpm tsc --noEmit` exit 0 ✓
  - **Browser verify**: deferred to §14 manual E2E (cannot run browser in sub-agent). Type-level checks green.

---

## §11 — Frontend: Services capability

- [x] **§11.1** Create `apps/web/src/stores/services.ts` — same shape with `Service` type and `/api/services` endpoint. On `create()`/`update()` that reference `required_product_id`, ensure `useProductsStore` items are loaded (call `productsStore.list()` if `items.value.length === 0` in the form component).
  - Verify: `bat apps/web/src/stores/services.ts | rg "defineStore|/api/services"` shows both.
  - **Verified**: rg shows defineStore and /api/services (get/post/patch/delete); `pnpm tsc --noEmit` exit 0 ✓

- [x] **§11.2** Create `apps/web/src/components/entities/ServiceForm.vue` — fields: Name, Description, Price, Required Product (`<Select>` dropdown sourcing from `useProductsStore.items`; only non-deleted products listed); pre-fills `required_product_id` in edit mode; handles `null` gracefully.
  - Verify: `bat apps/web/src/components/entities/ServiceForm.vue | rg "useProductsStore|Select|required_product_id"` shows all three.
  - Satisfies: spec "Product dropdown shows only active products", "Row edit action opens pre-filled Sheet".
  - **Verified**: rg shows useProductsStore import, Select/SelectTrigger/SelectContent/SelectItem/SelectValue, and required_product_id (field, sync, payload); productsStore guard on onMounted; `pnpm tsc --noEmit` exit 0 ✓
  - **Note**: Select component (Reka UI) converts modelValue to String internally. Used "none" sentinel string for null FK. Convert back to number|null in payload before submit.

- [x] **§11.3** Create `apps/web/src/views/ServicesView.vue` — columns: Name, Price, Required Product (valueGetter → `params.data.required_product?.name ?? '—'`), Actions. Same Sheet + Dialog pattern. Load `useProductsStore` on mount if not already loaded (ServiceForm needs it for the dropdown).
  - Verify: Browser — navigate to `/services` → services with `required_product_id` show product name, services with null show "—".
  - Satisfies: spec "View renders grid with product name column".
  - **Verified**: file created with AgGridVue, Sheet, Dialog, ServiceForm, blur guard pattern; valueGetter uses `required_product?.name ?? '—'`; dual-store load on onMounted with items.length guard; `pnpm tsc --noEmit` exit 0 ✓
  - **Browser verify**: deferred to §14 manual E2E (cannot run browser in sub-agent). Type-level checks green.

---

## §12 — Tests: Backend Feature Tests

- [x] **§12.1** Create `apps/api/tests/Feature/ClientControllerTest.php` — `RefreshDatabase` trait; `setUp()` creates admin user and calls `actingAs($this->user)`. Tests: index → 200 + `data` array; store valid → 201 + new client; show existing → 200; show missing → 404; update partial → 200 + mutated field; destroy → 204 + absent from index; store missing name → 422 `errors.name`; unauthenticated index → 401.
  - Verify: `docker compose exec api php artisan test --filter=ClientControllerTest` shows 8+ tests passing.
  - Satisfies: spec scenarios for all Client endpoint requirements.
  - **Verified**: 12/12 tests passing (39 assertions) ✓
  - **Discovery**: paginated ResourceCollection shape is `{data, links, meta}` — pagination meta lives under `meta.current_page`, NOT at root. `withoutWrapping()` applies to individual JsonResource items inside `data`, not to the paginator envelope.

- [x] **§12.2** Create `apps/api/tests/Feature/ProductControllerTest.php` — same structure. Additional: negative price → 422; negative stock → 422; stock=0 → 201 (stock zero is valid per spec).
  - Verify: `docker compose exec api php artisan test --filter=ProductControllerTest` shows 9+ tests passing.
  - Satisfies: spec scenarios for all Product endpoint requirements.
  - **Verified**: 13/13 tests passing (45 assertions) ✓

- [x] **§12.3** Create `apps/api/tests/Feature/ServiceControllerTest.php` — same structure. Additional: create with valid `required_product_id` → 201 + `required_product` in response; create with non-existent FK → 422; create with soft-deleted product FK → 422; index with soft-deleted product → service still appears, `required_product: null`; update `required_product_id: null` → 200 + null relation.
  - Verify: `docker compose exec api php artisan test --filter=ServiceControllerTest` shows 11+ tests passing.
  - Satisfies: spec scenarios for all Service endpoint requirements, including soft-delete FK edge cases.
  - **Verified**: 16/16 tests passing (51 assertions) ✓

---

## §13 — Tests: Frontend Component Tests

- [x] **§13.1** Create `apps/web/src/views/ClientsView.spec.ts` — `createTestingPinia` to mock `useClientsStore`; render `ClientsView`; assert: grid renders with mocked items; "New Client" button click opens Sheet (check for form element or Sheet title); form submit with valid data calls `clientsStore.create()`.
  - Verify: `docker compose exec web pnpm vitest run --reporter=verbose` shows `ClientsView.spec.ts` passing.
  - Satisfies: spec "New Client opens Sheet", "Successful create closes Sheet and refreshes grid".
  - **Verified**: 4/4 tests GREEN ✓. Note: used manual vi.mock + vi.hoisted instead of createTestingPinia (@pinia/testing not installed). Stubbed reka-ui dep chain via @/components/ui/* mocks.

- [x] **§13.2** Create `apps/web/src/views/ProductsView.spec.ts` — same pattern for Products.
  - Verify: `docker compose exec web pnpm vitest run --reporter=verbose` shows `ProductsView.spec.ts` passing.
  - **Verified**: 4/4 tests GREEN ✓.

- [x] **§13.3** Create `apps/web/src/views/ServicesView.spec.ts` — mock both `useServicesStore` and `useProductsStore` (ServiceForm depends on products list).
  - Verify: `docker compose exec web pnpm vitest run --reporter=verbose` shows `ServicesView.spec.ts` passing.
  - **Verified**: 5/5 tests GREEN ✓ (includes guard test: productsStore.list() skipped when items already loaded, called when empty).

---

## §14 — Manual E2E + Documentation

- [ ] **§14.1** Full browser walkthrough: login → sidebar visible → navigate Dashboard/Clients/Products/Services (sidebar stays mounted, no remount). Collapse sidebar → reload → still collapsed.
  - Verify: `localStorage.getItem('alix:sidebar-collapsed')` in DevTools console returns `"true"` after collapsing.
  - Satisfies: proposal Success Criteria #11, #16; app-shell spec "Collapse state persists across reload".
  > [PENDING USER]: browser-based manual walkthrough; agent cannot execute

- [ ] **§14.2** Browser: CRUD flow for Clients — "New Client" → fill form → submit → 13 rows visible. Click row Edit → Sheet pre-filled → change name → submit → updated. Click Delete → Dialog appears → Confirm → 12 rows. Verify: AG Grid sort + filter work natively on Name column.
  - Satisfies: proposal Success Criteria #12–#15, #19.
  > [PENDING USER]: browser-based manual walkthrough; agent cannot execute

- [ ] **§14.3** Browser: Same CRUD flow for Products (verify `price` displays as currency) and Services (verify Required Product dropdown shows only non-deleted products, "—" for null).
  - Satisfies: proposal Success Criterion #17.
  > [PENDING USER]: browser-based manual walkthrough; agent cannot execute

- [x] **§14.4** Update `README.md` — add `## Entities` section: CRUD URLs (`/clients`, `/products`, `/services`), seed counts (12 Clients, 10 Products, 10 Services), seed command (`docker compose exec api php artisan migrate:fresh --seed`), note on architectural split (thin controllers for entity-crud, Service layer reserved for sales-engine).
  - Verify: `bat README.md | rg "migrate:fresh|Entities|/clients"` shows all three entries.
  - Satisfies: proposal Success Criterion #20.
  - **Verified**: Section "## Entities (CRUD)" added with endpoint table, seed counts, reseed command, and arch note ✓

- [x] **§14.5** Create `openspec/changes/entity-crud/state.yaml` — mirrors auth-sanctum/state.yaml shape; all planning phases complete; apply phase has 13 batches + final batch 14 (docs); 60/62 tasks complete (§14.1–§14.3 pending user browser walkthrough).
  - Verify: `bat openspec/changes/entity-crud/state.yaml | rg "tasks"` shows updated fields.
  - **Verified**: state.yaml created with all phases, batch log, and bugs_discovered_during_apply section ✓

---

## Notes for `sdd-apply`

- **Dependency order is STRICT**: §1 (shadcn-vue) → §2 (backend infra) → §3→§4→§5 (backend entities in order) → §6 (seed + verify) → §7 (frontend types/schemas) → §8 (AppLayout) → §9→§10→§11 (frontend entities) → §12→§13 (tests) → §14 (e2e + docs).
- **Products BEFORE Services** in migrations AND in seeder — the `services.required_product_id` FK references `products`. Services migration file must have a LATER timestamp than the products migration.
- **`withoutWrapping()` (§2.1) is CRITICAL** — without it, paginated responses would need `response.data.data.data` (axios envelope + paginator envelope + JsonResource envelope). First backend task every session.
- **AG Grid CSS import order** (§7.7) — `ag-grid.css` and `ag-theme-quartz.css` must come AFTER `app.css` in `main.ts`. If imported first, Tailwind preflight overwrites AG Grid base styles (invisible grid headers).
- **`decimal` serialized as string**: `Product.price` and `Service.price` are `"19.99"` (string), not `19.99` (number). Frontend types use `price: string`; AG Grid `valueFormatter` uses `parseFloat(params.value)`.
- **ServiceForm product dropdown**: must call `productsStore.list()` if `items.value.length === 0` — the dropdown sources from `useProductsStore`, which may not be populated if the user navigates directly to `/services` without visiting `/products` first.
- **Focus trap conflict** (ADR design risk #3): in `ClientsView`/`ProductsView`/`ServicesView`, the Sheet `@open` handler must call `(document.activeElement as HTMLElement)?.blur()` before Reka UI's focus trap activates.
- **No strict TDD** (`strict_tdd: false` per sdd-init). Implementation first, then tests. Standard mode.
- **Do NOT commit. Do NOT open a PR.** Deliver all files, stop.
