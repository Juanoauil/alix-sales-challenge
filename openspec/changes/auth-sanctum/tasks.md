# Tasks — auth-sanctum

> Source artifacts: `proposal.md`, `specs/auth-session/spec.md`, `specs/auth-ui/spec.md`, `design.md`.
> Order is dependency-respecting: execute top-to-bottom. Each task has a verification step tied to the spec scenario it satisfies.

**Execution context**: Docker stack from `setup-monorepo-docker` is RUNNING (api:8000, web:5173, db:5432). All backend commands run inside the `api` container; all frontend commands run inside the `web` container.

**Docker cheat sheet**:
- `docker compose exec api <cmd>` — run inside api container (php artisan, composer)
- `docker compose exec web <cmd>` — run inside web container (pnpm, node)

**Design tokens confirmed**: `--color-error`, `--spacing-xs`, `--spacing-md`, `--spacing-lg` ALL exist in `apps/web/src/app.css @theme block`. Tailwind v4 CSS-first exposes them as `text-error`, `gap-xs`, `gap-md`, `p-lg`, etc. The design skeletons in `design.md §4.6` and `§4.7` use these classes directly — no fallback to Tailwind defaults needed.

---

## 1. Pre-flight Checks

- [x] **1.1** Confirm the Docker stack is running and all three services are healthy.
  - Verify: `docker compose ps` — all three services (`api`, `web`, `db`) show `(healthy)` or `running`.
  - Satisfies: `auth-session / Health Endpoint Remains Open` (regression baseline).

- [x] **1.2** Confirm `SANCTUM_STATEFUL_DOMAINS=localhost:5173` is set in `apps/api/.env`.
  - Verify: `docker compose exec api bat .env | rg SANCTUM_STATEFUL_DOMAINS` returns `SANCTUM_STATEFUL_DOMAINS=localhost:5173`.
  - Note: if the value is missing or different, update it before proceeding — all cookie-based auth depends on this.

- [x] **1.3** Confirm `SESSION_DOMAIN` is unset or null in `apps/api/.env`.
  - Verify: `docker compose exec api bat .env | rg "^SESSION_DOMAIN"` returns empty or the key is absent.
  - Note: if `SESSION_DOMAIN=localhost` is present, clear it — some browsers reject `localhost` as a cookie domain (proposal risk #3).

- [x] **1.4** Confirm `SESSION_DRIVER=database` is set in `apps/api/.env`.
  - Verify: `docker compose exec api bat .env | rg "^SESSION_DRIVER"` returns `SESSION_DRIVER=database`.
  - Note: this is required for Sanctum SPA cookie mode; `file` driver sessions do not persist correctly across requests in Docker.

---

## 2. Backend: Infrastructure (CRITICAL — resolves both CRITICAL risks)

Both tasks in this section MUST land before any end-to-end test. The CORS config and `statefulApi()` call are the two most common Sanctum SPA setup failures (proposal risks #1 and #2).

- [x] **2.1** Create `apps/api/config/cors.php` with explicit credentials support.
  - File content per `design.md §3.5` — `paths`, `allowed_origins: ['http://localhost:5173']` (WITH protocol — proposal risk #5), `allowed_methods: ['*']`, `allowed_headers: ['*']`, `supports_credentials: true`.
  - Verify (file): `fd cors.php apps/api/config/` returns the file path.
  - Verify (config value): `docker compose exec api php artisan config:show cors` outputs `supports_credentials` as `true`.
  - Verify (preflight): `curl -s -o /dev/null -w "%{http_code}" -X OPTIONS -H "Origin: http://localhost:5173" -H "Access-Control-Request-Method: POST" http://localhost:8000/api/login` returns `204` or `200`.
  - Verify (credentials header): `curl -i -X OPTIONS -H "Origin: http://localhost:5173" -H "Access-Control-Request-Method: POST" http://localhost:8000/api/login | rg -i "access-control-allow-credentials"` shows `true`.
  - Satisfies: `auth-session / CORS Allows Credentialed Cross-Origin Requests`.

- [x] **2.2** Add `$middleware->statefulApi()` inside `withMiddleware()` in `apps/api/bootstrap/app.php`.
  - Per `design.md §3.6` — single line inside the existing `withMiddleware(function (Middleware $middleware) { ... })` closure.
  - Verify: `bat apps/api/bootstrap/app.php | rg statefulApi` returns the line.
  - Note: without this call, `EnsureFrontendRequestsAreStateful` never runs for `/api/*` — login returns 200 but every subsequent `/api/user` returns 401 (proposal CRITICAL risk #2).
  - Satisfies: all stateful session scenarios in `auth-session`.

---

## 3. Backend: Controllers, Requests, Routes

- [x] **3.1** Create `apps/api/app/Http/Requests/LoginRequest.php`.
  - Per `design.md §3.3` — `authorize()` returns `true`, rules: `email: ['required', 'email']`, `password: ['required', 'string']`.
  - Verify: `fd LoginRequest.php apps/api/app/Http/Requests/` returns the file.
  - Verify: `bat apps/api/app/Http/Requests/LoginRequest.php | rg "required.*email|required.*string"` shows both rules.
  - Satisfies: `auth-session / Login with Invalid Credentials` (missing email → 422 errors.email, invalid format → 422 errors.email, missing password → 422 errors.password).

- [x] **3.2** Create `apps/api/app/Http/Controllers/Api/AuthController.php`.
  - Per `design.md §3.2` — three methods: `login`, `logout`, `user`.
  - `login()`: call `Auth::attempt($credentials, remember: false)`, throw `ValidationException` on failure, call `$request->session()->regenerate()` on success (ADR-009), return `response()->json($request->user())` with 200.
  - `logout()`: call `Auth::guard('web')->logout()` (ADR-010), then `session()->invalidate()`, then `session()->regenerateToken()`, return `response()->noContent()` (204).
  - `user()`: return `response()->json($request->user())`.
  - Verify: `fd AuthController.php apps/api/app/Http/Controllers/Api/` returns the file.
  - Verify: `bat apps/api/app/Http/Controllers/Api/AuthController.php | rg "regenerate|guard\('web'\)"` shows both calls.
  - Satisfies: `auth-session / Login with Valid Credentials`, `auth-session / Logout Invalidates Session`, `auth-session / Authenticated User Fetch`.

- [x] **3.3** Replace `apps/api/routes/api.php` contents per `design.md §3.4`.
  - Keep `GET /health` unchanged.
  - Add `POST /login` (public, no middleware).
  - Add `Route::middleware('auth:sanctum')->group(...)` containing `GET /user` and `POST /logout`, both pointing to `AuthController`.
  - Remove the existing `/user` closure (it existed from the Laravel skeleton / `setup-monorepo-docker`).
  - Verify: `docker compose exec api php artisan route:list --path=api` shows 4 routes: `api/health` (GET, open), `api/login` (POST, open), `api/user` (GET, auth:sanctum), `api/logout` (POST, auth:sanctum).
  - Satisfies: `auth-session / Authenticated User Fetch`, `auth-session / Logout Invalidates Session`.

- [x] **3.4** Update `apps/api/database/seeders/DatabaseSeeder.php` per `design.md §3.7`.
  - Replace any existing seeder content with a single `User::create(['name' => 'Alix Admin', 'email' => 'admin@alix.com', 'password' => Hash::make('password')])` call.
  - Add required `use App\Models\User;` and `use Illuminate\Support\Facades\Hash;` imports.
  - Remove `test@example.com` placeholder if present.
  - Verify: `bat apps/api/database/seeders/DatabaseSeeder.php | rg "admin@alix.com"` returns the line.
  - Satisfies: `auth-session / Seeded Admin User`.

- [x] **3.5** Run `migrate:fresh --seed` inside the api container to reset the database.
  - Command: `docker compose exec api php artisan migrate:fresh --seed`
  - Verify (row count): `docker compose exec api php artisan tinker --execute="echo App\Models\User::count();"` returns `1`.
  - Verify (email): `docker compose exec api php artisan tinker --execute="echo App\Models\User::first()->email;"` returns `admin@alix.com`.
  - Verify (password): `docker compose exec api php artisan tinker --execute="echo (int) Illuminate\Support\Facades\Hash::check('password', App\Models\User::first()->password);"` returns `1`.
  - Satisfies: `auth-session / Seeder produces deterministic admin user`.

---

## 4. Backend: Feature Tests

- [x] **4.1** Create `apps/api/tests/Feature/AuthTest.php` with 7 tests.
  - Per `design.md §5.1` — use `RefreshDatabase` trait. Seed the admin user in `setUp()` via direct `User::create()` (NOT via `DatabaseSeeder`, per design notes — avoids test coupling).
  - 6 tests:
    1. `test_user_can_login_with_valid_credentials` — POST `/api/login` valid → 200, JSON has `id`/`name`/`email`, MUST NOT contain `password` or `remember_token`.
    2. `test_login_fails_with_invalid_credentials` — POST `/api/login` wrong password → 422, JSON `errors.email` present, NO `laravel_session` cookie set.
    3. `test_login_validates_email_field` — POST `/api/login` `{password: 'x'}` (missing email) → 422, JSON `errors.email` present.
    4. `test_authenticated_user_can_get_own_data` — `actingAs($this->user)` + GET `/api/user` → 200, JSON has `id`/`name`/`email`, MUST NOT contain `password`.
    5. `test_unauthenticated_request_to_protected_route_returns_401_json` — GET `/api/user` no auth → 401, `Content-Type: application/json` (NOT a 302 redirect).
    6. `test_user_can_logout` — `actingAs($this->user)` + POST `/api/logout` → 204; subsequent GET `/api/user` → 401.
  - Note: use `$this->postJson()` / `$this->getJson()` helpers — they auto-set `X-Requested-With: XMLHttpRequest` and `Accept: application/json`.
  - Verify (file exists): `fd AuthTest.php apps/api/tests/Feature/` returns the file.
  - Verify (tests pass): `docker compose exec api php artisan test --filter=AuthTest` shows `6 tests passed`.
  - Satisfies: `auth-session / Login with Valid Credentials`, `auth-session / Login with Invalid Credentials`, `auth-session / Authenticated User Fetch`, `auth-session / Logout Invalidates Session`.

---

## 5. Frontend: Dependencies

- [x] **5.1** Install runtime dependencies inside the web container.
  - Command: `docker compose exec web pnpm add axios vee-validate @vee-validate/zod zod`
  - Note: `axios`, `vee-validate`, `@vee-validate/zod`, and `zod` are ALL absent from current `apps/web/package.json`. This is NOT optional.
  - Verify: `bat apps/web/package.json | rg '"axios"|"vee-validate"|"@vee-validate/zod"|"zod"'` shows all 4 entries.
  - Satisfies: `auth-ui / Axios Client Configuration` (axios instance), `auth-ui / Client-Side Form Validation` (Vee-Validate + Zod).

- [x] **5.2** Install dev dependencies inside the web container.
  - Command: `docker compose exec web pnpm add -D vitest @vue/test-utils @testing-library/vue jsdom`
  - Note: `vitest`, `@vue/test-utils`, `@testing-library/vue`, and `jsdom` are ALL absent from current `apps/web/package.json`.
  - Verify: `bat apps/web/package.json | rg '"vitest"|"@vue/test-utils"|"@testing-library/vue"|"jsdom"'` shows all 4 entries.
  - Satisfies: test infrastructure for `auth-ui / LoginView.spec.ts`.

- [x] **5.3** Install shadcn-vue components via CLI inside the web container.
  - Command: `docker compose exec web pnpm dlx shadcn-vue@latest add card input label button`
  - Note: these components are required by `LoginView.vue` at compile time. Installing them AFTER creating the view will cause build failures (proposal risk #9).
  - Verify: `fd "index.ts" apps/web/src/components/ui/ --max-depth 2` shows files under `card/`, `input/`, `label/`, `button/`.
  - Satisfies: `auth-ui / Login View Renders Form` (shadcn-vue Card wrapper).

---

## 6. Frontend: Test Infrastructure

- [x] **6.1** Create `apps/web/vitest.config.ts` with jsdom environment.
  - Per `design.md §5.2` — minimal Vitest config. Must reference `vite.config.ts` for alias resolution (`@` → `src/`).
  - Content pattern:
    ```typescript
    import { defineConfig } from 'vitest/config'
    import vue from '@vitejs/plugin-vue'
    import { fileURLToPath, URL } from 'node:url'

    export default defineConfig({
      plugins: [vue()],
      test: {
        environment: 'jsdom',
        globals: true,
      },
      resolve: {
        alias: {
          '@': fileURLToPath(new URL('./src', import.meta.url)),
        },
      },
    })
    ```
  - Verify: `fd vitest.config.ts apps/web/` returns the file.
  - Verify: `bat apps/web/vitest.config.ts | rg "jsdom"` shows the environment setting.
  - Satisfies: test environment for `auth-ui / LoginView.spec.ts`.

---

## 7. Frontend: Core Files

- [x] **7.1** Create `apps/web/src/types/user.ts` with the `User` interface.
  - Per `design.md §4.9` and ADR-006 — EXACTLY 3 fields: `id: number`, `name: string`, `email: string`. Do NOT mirror `email_verified_at`, `created_at`, `updated_at` (intentional minimal subset).
  - Verify: `fd user.ts apps/web/src/types/` returns the file.
  - Verify: `bat apps/web/src/types/user.ts | rg "id.*number|name.*string|email.*string"` shows all 3 fields.
  - Satisfies: `auth-ui / Auth Store Public Interface` (user: Ref<User | null>).

- [x] **7.2** Create `apps/web/src/schemas/login.ts` with the Zod schema.
  - Per `design.md §4.8` — `z.object({ email: z.string().email({ message: '...' }), password: z.string().min(1, { message: '...' }) })`. Export both `loginSchema` and the inferred `LoginInput` type.
  - Verify: `fd login.ts apps/web/src/schemas/` returns the file.
  - Verify: `bat apps/web/src/schemas/login.ts | rg "z\.string\(\)\.email|z\.string\(\)\.min\(1"` shows both validators.
  - Satisfies: `auth-ui / Client-Side Form Validation`.

- [x] **7.3** Create `apps/web/src/api/client.ts` per `design.md §4.3`.
  - Must include:
    - `declare module 'axios'` augmentation for `silent?: boolean` on `AxiosRequestConfig` (ADR-005, type-safe opt-out).
    - `axios.create()` with `baseURL: 'http://localhost:8000'`, `withCredentials: true` (on instance, NOT per-request — proposal risk #4), `headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }` (proposal risk #6).
    - Response interceptor: on 401, if `!isSilent`, clear store and push to `/login` (with guard against redirect loop if already on `/login`).
    - `export { client }` ONLY — NEVER re-export raw `axios` (ADR-007 layer 1).
  - Verify: `fd client.ts apps/web/src/api/` returns the file.
  - Verify: `bat apps/web/src/api/client.ts | rg "withCredentials|silent|X-Requested-With"` shows all 3 lines.
  - Verify: `bat apps/web/src/api/client.ts | rg "export.*axios"` returns empty (raw axios must NOT be re-exported).
  - Satisfies: `auth-ui / Axios Client Configuration`, `auth-ui / 401 Interceptor Redirects to Login`.

- [x] **7.4** Create `apps/web/src/stores/auth.ts` (Pinia composition style).
  - Per `design.md §4.4` and ADR-005/ADR-008:
    - `user = ref<User | null>(null)`
    - `login(email, password)`: GET `/sanctum/csrf-cookie` first (CSRF MUST be fetched before POST), then POST `/api/login`, set `user.value = response.data`.
    - `logout()`: POST `/api/logout`, set `user.value = null`.
    - `fetchUser()`: GET `/api/user` with `{ silent: true }` (ADR-005), set `user.value` on 200, swallow 401 (leave user null, do NOT throw), rethrow anything else.
  - Verify: `fd auth.ts apps/web/src/stores/` returns the file.
  - Verify: `bat apps/web/src/stores/auth.ts | rg "sanctum/csrf-cookie|silent.*true"` shows both lines.
  - Verify: `bat apps/web/src/stores/auth.ts | rg "defineStore"` shows composition-style (second arg is a function).
  - Satisfies: `auth-ui / Auth Store Public Interface`, `auth-ui / Successful Login Flow`.

- [x] **7.5** Create `apps/web/src/router/index.ts` per `design.md §4.5`.
  - Per ADR-008 — `beforeEach` guard with fetchUser-once caching:
    - 3 routes: `/` (redirect to `/dashboard`), `/login` (meta: `requiresAuth: false`), `/dashboard` (meta: `requiresAuth: true`). Use lazy imports (`() => import(...)`).
    - `beforeEach`: if `auth.user === null`, call `await auth.fetchUser()` (once per page load). Then: if `requiresAuth && user === null` → redirect to login. If `to.name === 'login' && user !== null` → redirect to dashboard.
    - New routes are protected by default (meta.requiresAuth defaults to `true` when absent).
  - Verify: `fd index.ts apps/web/src/router/` returns the file.
  - Verify: `bat apps/web/src/router/index.ts | rg "auth.user === null|fetchUser|requiresAuth"` shows all 3 lines.
  - Satisfies: `auth-ui / Router Guard Protects Authenticated Routes`, `auth-ui / Session Rehydration on Page Refresh`, `auth-ui / fetchUser is called only once per session boot`.

- [x] **7.6** Create `apps/web/src/views/LoginView.vue` per `design.md §4.6`.
  - `<script setup lang="ts">` — import `useForm` from `vee-validate`, `toTypedSchema` from `@vee-validate/zod`, `loginSchema` from `@/schemas/login`, `useAuthStore`, shadcn-vue `Card`/`Input`/`Label`/`Button`.
  - Form uses `handleSubmit`, `defineField`, `errors`, `isSubmitting` from `useForm`.
  - `submitError = ref<string | null>(null)` for API-level errors (separate from field errors).
  - `onSubmit` calls `auth.login(values.email, values.password)`, then `router.push({ name: 'dashboard' })` on success, sets `submitError` on catch.
  - Button `:disabled="isSubmitting"` (double-submit guard — ADR spec scenario).
  - Use `gap-md`, `gap-xs`, `text-error` Tailwind utilities (tokens confirmed present in `app.css`).
  - `novalidate` on `<form>` to disable browser native validation.
  - Verify: `fd LoginView.vue apps/web/src/views/` returns the file.
  - Verify: `bat apps/web/src/views/LoginView.vue | rg "isSubmitting|submitError|toTypedSchema"` shows all 3.
  - Satisfies: `auth-ui / Login View Renders Form`, `auth-ui / Client-Side Form Validation`, `auth-ui / Successful Login Flow`, `auth-ui / Failed Login Shows Error`.

- [x] **7.7** Create `apps/web/src/views/DashboardView.vue` per `design.md §4.7`.
  - Placeholder: header with `<h1>Dashboard</h1>` and `<Button>Log out</Button>`, body with `<p v-if="auth.user">Welcome, {{ auth.user.name }}</p>`.
  - `handleLogout()` awaits `auth.logout()` then pushes `{ name: 'login' }`.
  - Verify: `fd DashboardView.vue apps/web/src/views/` returns the file.
  - Verify: `bat apps/web/src/views/DashboardView.vue | rg "auth.user.name|handleLogout"` shows both.
  - Satisfies: `auth-ui / Dashboard Placeholder Renders Authenticated User`, `auth-ui / Logout Flow`.

- [x] **7.8** Replace `apps/web/src/App.vue` with a minimal `<RouterView />` wrapper.
  - Remove the entire smoke demo content (typography samples, color swatches). The file comment in `setup-monorepo-docker` tasks §5.1 already flagged this as throw-away.
  - New content: `<script setup lang="ts"></script>` (empty) + `<template><RouterView /></template>`.
  - Verify: `bat apps/web/src/App.vue | rg "RouterView"` returns the line.
  - Verify: `bat apps/web/src/App.vue | rg "text-display-lg|smoke"` returns empty (smoke content gone).
  - Satisfies: `auth-ui / Router Guard Protects Authenticated Routes` (root component now delegates entirely to the router).

- [x] **7.9** Modify `apps/web/src/main.ts` to import and register the router.
  - Add `import router from '@/router'` and `app.use(router)` before `app.mount('#app')`.
  - Keep all existing imports (`./app.css`, `@fontsource/*`, `pinia`, `createApp`).
  - Verify: `bat apps/web/src/main.ts | rg "router"` shows both the import and `app.use(router)`.
  - Satisfies: `auth-ui / Router Guard Protects Authenticated Routes`.

---

## 8. Frontend: Component Test

- [x] **8.1** Create `apps/web/src/views/LoginView.spec.ts` per `design.md §5.2`.
  - Per design notes — use `@testing-library/vue` for queries (accessibility-first selectors), `createTestingPinia` for store stub, `vi.fn()` to mock `useRouter`.
  - 4 assertions:
    1. **Form renders** — `getByLabelText('Email')`, `getByLabelText('Password')`, `getByRole('button', { name: /log in/i })` all present.
    2. **Valid submit calls store** — type valid email + password, click submit, `await flushPromises()`, assert `authStore.login` called with `('admin@alix.com', 'password')`, assert `mockRouter.push` called with `{ name: 'dashboard' }`.
    3. **Empty submit shows validation errors, no store call** — click submit on empty form, `await flushPromises()`, assert email error message visible, password error message visible, assert `authStore.login` NOT called.
    4. **Failed login shows error** — make `authStore.login` reject, submit valid form, `await flushPromises()`, assert error message visible, assert `mockRouter.push` NOT called.
  - Verify: `fd LoginView.spec.ts apps/web/src/views/` returns the file.
  - Verify: `docker compose exec web pnpm vitest run` shows `LoginView.spec.ts` passing (0 failures).
  - Satisfies: `auth-ui / Login View Renders Form`, `auth-ui / Client-Side Form Validation`, `auth-ui / Failed Login Shows Error`.

---

## 9. Frontend: ESLint Enforcement (ADR-007 Layer 2)

- [ ] **9.1** Create `apps/web/eslint.config.js` (flat config — no `.eslintrc` files exist).

> DEFERRED: eslint not installed in stack — rule documented in ADR-007, defer to follow-up polish change.

  - Install ESLint + Vue plugin: `docker compose exec web pnpm add -D eslint @eslint/js eslint-plugin-vue typescript-eslint`.
  - Create `apps/web/eslint.config.js` with the `no-restricted-imports` rule blocking direct `axios` imports.
  - Use override to allow `apps/web/src/api/client.ts` to import `axios` (it's the one permitted entry point — ADR-007).
  - Rule to add:
    ```js
    'no-restricted-imports': ['error', {
      paths: [{
        name: 'axios',
        message: 'Use the configured client from @/api/client instead. See ADR-007.',
      }],
    }]
    ```
  - Verify: `fd eslint.config.js apps/web/` returns the file.
  - Verify: `docker compose exec web pnpm exec eslint src/ --ext .ts,.vue` completes without the restricted-import error on `src/api/client.ts` (the exception works).
  - Satisfies: `auth-ui / Only one axios instance exists in the application` (ADR-007 layer 2).

---

## 10. Validation: End-to-End Manual

Execute in order. All commands run from repo root. Restart the api container once after §2 changes land.

- [x] **10.1** Restart the api container to apply CORS + middleware config changes.
  - Command: `docker compose restart api`
  - Verify: `docker compose ps api` shows `(healthy)` after restart.

- [x] **10.2** Verify CSRF cookie issuance.
  - Command: `curl -i -c /tmp/cookies.txt http://localhost:8000/sanctum/csrf-cookie`
  - Verify: response status is `204`. Response `Set-Cookie` includes `XSRF-TOKEN=`. Cookie does NOT have `HttpOnly` flag (JavaScript must read it).
  - Satisfies: `auth-session / CSRF Cookie Issuance`.

- [x] **10.3** Verify CORS preflight on `/api/login`.
  - Command: `curl -i -X OPTIONS -H "Origin: http://localhost:5173" -H "Access-Control-Request-Method: POST" http://localhost:8000/api/login`
  - Verify: `Access-Control-Allow-Origin: http://localhost:5173` present. `Access-Control-Allow-Credentials: true` present.
  - Satisfies: `auth-session / Preflight OPTIONS to /api/login`.

- [x] **10.4** Verify CORS does NOT allow unlisted origins.
  - Command: `curl -i -X OPTIONS -H "Origin: http://evil.example.com" -H "Access-Control-Request-Method: POST" http://localhost:8000/api/login`
  - Verify: response does NOT contain `Access-Control-Allow-Origin: http://evil.example.com`.
  - Satisfies: `auth-session / CORS does NOT allow unlisted origins`.

- [x] **10.5** Verify unauthenticated `/api/user` returns 401 JSON (not 302 HTML).
  - Command: `curl -i -H "Accept: application/json" -H "X-Requested-With: XMLHttpRequest" http://localhost:8000/api/user`
  - Verify: response status is `401`. `Content-Type: application/json` present. No `Location:` redirect header.
  - Satisfies: `auth-session / Unauthenticated request returns 401 JSON, not 302 HTML`.

- [x] **10.6** Verify login with valid credentials (full cookie flow).
  - Step 1 (get CSRF cookie): `curl -s -c /tmp/cookies.txt http://localhost:8000/sanctum/csrf-cookie`
  - Step 2 (extract token): `XSRF=$(cat /tmp/cookies.txt | rg XSRF-TOKEN | awk '{print $NF}')`
  - Step 3 (login): `curl -i -b /tmp/cookies.txt -c /tmp/cookies.txt -X POST http://localhost:8000/api/login -H "Content-Type: application/json" -H "Accept: application/json" -H "X-Requested-With: XMLHttpRequest" -H "X-XSRF-TOKEN: ${XSRF}" -d '{"email":"admin@alix.com","password":"password"}'`
  - Verify: response status `200`. JSON body contains `id`, `name`, `email`. Body does NOT contain `password` or `remember_token`. `Set-Cookie` includes `laravel_session` marked `HttpOnly`.
  - Satisfies: `auth-session / Successful login`.

- [x] **10.7** Verify login with wrong password returns 422 JSON.
  - Step 1 (get CSRF cookie): `curl -s -c /tmp/cookies2.txt http://localhost:8000/sanctum/csrf-cookie`
  - Step 2 (extract token): `XSRF2=$(cat /tmp/cookies2.txt | rg XSRF-TOKEN | awk '{print $NF}')`
  - Step 3 (wrong password): `curl -i -b /tmp/cookies2.txt -c /tmp/cookies2.txt -X POST http://localhost:8000/api/login -H "Content-Type: application/json" -H "Accept: application/json" -H "X-Requested-With: XMLHttpRequest" -H "X-XSRF-TOKEN: ${XSRF2}" -d '{"email":"admin@alix.com","password":"wrong"}'`
  - Verify: status `422`. `Content-Type: application/json`. Response does NOT set `laravel_session` cookie.
  - Satisfies: `auth-session / Wrong password`.

- [x] **10.8** Verify `/api/user` with valid session returns 200 + user.
  - Using `/tmp/cookies.txt` populated during 10.6 (login succeeded):
  - Command: `curl -i -b /tmp/cookies.txt -H "Accept: application/json" -H "X-Requested-With: XMLHttpRequest" http://localhost:8000/api/user`
  - Verify: status `200`. JSON body has `id`, `name`, `email`. Body does NOT contain `password`.
  - Satisfies: `auth-session / Authenticated request`.

- [x] **10.9** Verify logout invalidates session.
  - Step 1 (get fresh CSRF from current session cookie): `XSRF3=$(cat /tmp/cookies.txt | rg XSRF-TOKEN | awk '{print $NF}')`
  - Step 2 (logout): `curl -i -b /tmp/cookies.txt -c /tmp/cookies.txt -X POST http://localhost:8000/api/logout -H "Accept: application/json" -H "X-Requested-With: XMLHttpRequest" -H "X-XSRF-TOKEN: ${XSRF3}"`
  - Step 3 (verify session gone): `curl -i -b /tmp/cookies.txt -H "Accept: application/json" -H "X-Requested-With: XMLHttpRequest" http://localhost:8000/api/user`
  - Verify: logout returns `204`. Subsequent `/api/user` returns `401`.
  - Satisfies: `auth-session / Successful logout`.

- [x] **10.10** Verify health endpoint is unaffected (regression check).
  - Command: `curl -i http://localhost:8000/api/health`
  - Verify: status `200`. Body is `{"status":"ok"}`.
  - Satisfies: `auth-session / Health endpoint without auth` (regression).

- [x] **10.11** Browser validation — SPA end-to-end.
  - Open `http://localhost:5173/` in browser.
  - Verify: redirects to `/login` (router guard bounced unauthenticated user — `auth-ui §5` Guest navigates to protected route).
  - Submit `admin@alix.com` / `password` → verify: lands on `/dashboard` with "Welcome, Alix Admin" text (`auth-ui §3` Successful login + `auth-ui §10` Dashboard shows user name).
  - Refresh the browser on `/dashboard` → verify: remains on `/dashboard`, name still visible (session rehydrated via `fetchUser` — `auth-ui §6` Refresh on /dashboard with valid session).
  - Click "Log out" → verify: back on `/login` (`auth-ui §7` User clicks logout).
  - Navigate directly to `http://localhost:5173/dashboard` while logged out → verify: redirected to `/login`.
  - (DevTools) While logged in, navigate between routes multiple times → verify: `GET /api/user` appears only ONCE in the Network tab (`auth-ui §6` fetchUser called only once per session boot).
  - Satisfies: `auth-ui §4, 5, 6, 7, 10`.

---

## 11. Documentation & State

- [x] **11.1** Add an `## Auth` section to `README.md`.
  - Content:
    - Demo credentials: `admin@alix.com` / `password`
    - The 5-step SPA cookie flow (csrf-cookie → POST /api/login → laravel_session cookie → withCredentials on all requests → GET /api/user rehydrates on refresh)
    - How to run backend tests: `docker compose exec api php artisan test --filter=AuthTest`
    - How to run frontend tests: `docker compose exec web pnpm vitest run`
    - Troubleshooting section with at least 3 entries:
      - 419 CSRF mismatch → check `GET /sanctum/csrf-cookie` is called before POST
      - 401 on every `/api/user` (even after login) → check `$middleware->statefulApi()` in `bootstrap/app.php`
      - Cookies not sent → check `withCredentials: true` on the axios instance AND `SANCTUM_STATEFUL_DOMAINS=localhost:5173` in `apps/api/.env`
  - Verify: `bat README.md | rg "admin@alix.com|sanctum/csrf-cookie|SANCTUM_STATEFUL_DOMAINS"` shows all 3 lines.
  - Satisfies: proposal success criterion #14 — README documents admin credentials and auth flow.

- [x] **11.2** Update `openspec/changes/auth-sanctum/state.yaml` to reflect tasks phase complete.
  - Set `phases.tasks.status: complete`
  - Add `phases.tasks.confirmed_at: 2026-06-29`
  - Add `phases.tasks.artifact: tasks.md`
  - Add `phases.tasks.total_tasks: 47`
  - Add `phases.tasks.sections: 11`
  - Update `updated_at: 2026-06-29`
  - Verify: `bat openspec/changes/auth-sanctum/state.yaml | rg "tasks"` shows updated fields.

---

## Notes for `sdd-apply`

- **Dependency order is strict**: tasks 2.1 (cors.php) and 2.2 (statefulApi) MUST land before any browser or curl test. Their absence causes the two CRITICAL failures described in proposal risks #1 and #2.
- **Design tokens are confirmed safe**: `--color-error`, `--spacing-xs`, `--spacing-md`, `--spacing-lg` all exist in `apps/web/src/app.css`. The `LoginView.vue` template in `design.md §4.6` uses `gap-md`, `gap-xs`, `text-error` — these will resolve correctly under Tailwind v4.
- **No ESLint config exists** in `apps/web/` — task 9.1 must CREATE `eslint.config.js` from scratch (flat config format, since Vue projects post-2024 default to flat config).
- **`axios` is not yet installed** — task 5.1 installs it. Do NOT create `client.ts` before running 5.1 or the container's `node_modules` won't have the package.
- **shadcn-vue CLI must run before LoginView** — task 5.3 installs `card`, `input`, `label`, `button`. Creating `LoginView.vue` first causes the import of `@/components/ui/card` to fail at runtime.
- **Test strategy**: `AuthTest.php` uses `RefreshDatabase` — each test gets a clean DB. The seeder is NOT called in tests (direct `User::create` in `setUp`). This means `migrate:fresh --seed` (task 3.5) and `AuthTest.php` (task 4.1) are independent.
- **No strict TDD**: `sdd-init/alix-sales-challenge` marks `strict_tdd: false`. Write implementation first, then create tests. Standard mode.
- **Do NOT commit**. Do NOT open a PR. Deliver all files, stop.
