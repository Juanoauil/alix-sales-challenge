# Explore — auth-sanctum

## Current State

### Backend (`apps/api/`)

**Sanctum installation** (`composer.json` line 12):
- `laravel/sanctum: ^4.0` is already installed — vendor present.
- `laravel/framework: ^11.31` — confirmed Laravel 11.

**`config/sanctum.php`** (exists, published):
- `stateful` reads `SANCTUM_STATEFUL_DOMAINS` env var. Defaults include `localhost,localhost:3000,127.0.0.1`.
- `localhost:5173` is NOT in the defaults — MUST be provided via `SANCTUM_STATEFUL_DOMAINS=localhost:5173`.
- `guard` is `['web']` — correct for SPA mode.
- Middleware config: `authenticate_session`, `encrypt_cookies`, `validate_csrf_token` are mapped — standard.

**`config/cors.php`**: DOES NOT EXIST. This is the biggest infrastructure gap. Laravel 11 includes `HandleCors::class` in the default global middleware stack (confirmed in `vendor/laravel/framework/src/Illuminate/Foundation/Configuration/Middleware.php` line 457), but reads from a `cors` config key. Without `cors.php`, the middleware runs but with empty/default options — `supports_credentials` is `false` by default, which will silently break cookie-based auth from the frontend.

**`bootstrap/app.php`** (current state):
```php
->withMiddleware(function (Middleware $middleware) {
    //
})
```
Empty — `EnsureFrontendRequestsAreStateful` is NOT added to the `api` middleware group yet. In Laravel 11, this requires calling `$middleware->statefulApi()` inside `withMiddleware()`.

**`routes/api.php`**:
- Has `GET /user` protected by `auth:sanctum` — a template route, no real implementation.
- Has `GET /health` — open, correct.
- Missing: `POST /api/login`, `POST /api/logout`.
- The `/user` route must become a proper controller method or cleaned up.

**`database/migrations/`**:
- `0001_01_01_000000_create_users_table.php` — exists, includes `users` table AND `sessions` table in the same migration. Sessions table already defined — no extra migration needed for `database` session driver.
- `2026_06_29_175159_create_personal_access_tokens_table.php` — exists (created by sanctum:install or publish). Not strictly needed for SPA mode, but harmless.

**`config/session.php`**:
- `driver` defaults to `database` (env `SESSION_DRIVER`, default `'database'`).
- `sessions` table exists in users migration — the database driver will work.
- `domain` reads `SESSION_DOMAIN` env — currently unset. For same-host localhost setup, `null`/unset is correct.
- `same_site` defaults to `'lax'` — correct for same-origin SPA.
- `secure` reads `SESSION_SECURE_COOKIE` — unset in dev (HTTP localhost), which is fine.

**`config/auth.php`**:
- Default guard: `web` (session-based) — correct.
- Provider: `eloquent` with `App\Models\User` — standard.
- No `sanctum` guard defined here (Sanctum's `SanctumServiceProvider` injects it at runtime).

**`database/seeders/DatabaseSeeder.php`**:
- Seeds `test@example.com` (test placeholder). Needs to be changed to `admin@alix.com` / `password`.

**`.env`** (file exists but is protected — inspected via `.env.example` and config defaults):
- Based on context: `SANCTUM_STATEFUL_DOMAINS=localhost:5173` is confirmed pre-set per task scope.
- `SESSION_DRIVER` likely defaults to `database`.
- `SESSION_DOMAIN` — likely unset (correct for localhost).

**`app/Http/Controllers/`**: Empty — no controllers yet.

**`app/Models/User.php`**: Standard Laravel User model. Does NOT have `HasApiTokens` trait. For SPA mode, the trait is NOT required (it's for token issuance). No change needed.

**`tests/Feature/`**: Has `ExampleTest.php` only. No auth feature tests.

### Frontend (`apps/web/`)

**`package.json`** — installed dependencies:
- `pinia: ^3.0.4` — installed.
- `vue-router: ^4.6.4` — installed.
- `shadcn-vue: ^2.7.4` — installed.
- **MISSING**: `axios` — not in dependencies or devDependencies.
- **MISSING**: `vee-validate` and `@vee-validate/zod` — not installed.
- **MISSING**: `zod` — not installed.
- **MISSING**: `vitest` and `@vue/test-utils` — not installed (testing confirmed non-strict, but 1 component test is required).

**`src/components/ui/`**: EMPTY directory — no shadcn-vue components installed yet. `components.json` is configured (shadcn-vue CLI ready), aliases and tailwind config point to correct paths.

**`src/main.ts`**: Has `createPinia()` wired up. Vue Router is NOT wired up yet. No `createRouter` call.

**`src/App.vue`**: Currently a smoke/throw-away typography + color swatch demo. Comment at line 1: `<!-- smoke / throw-away — removed in auth-sanctum -->`. Must be replaced entirely.

**`src/router/`**: DOES NOT EXIST.

**`src/stores/`**: DOES NOT EXIST.

**`src/api/`**: DOES NOT EXIST (axios client goes here).

**`src/views/`**: DOES NOT EXIST.

**`vite.config.ts`**: HMR configured for `localhost:5173` — `hmr: { host: 'localhost', clientPort: 5173 }`. The `@` alias is set to `src/`. No proxy configured for API — frontend calls `localhost:8000` directly via axios.

---

## Gap Analysis

### Backend

| Gap | Action |
|-----|--------|
| `config/cors.php` missing | Create via `php artisan vendor:publish --provider="Illuminate\Foundation\Providers\..."`  or create manually with `supports_credentials: true`, `allowed_origins: ['http://localhost:5173']`, `allowed_headers: ['*']`, `paths: ['api/*', 'sanctum/csrf-cookie']` |
| `bootstrap/app.php` — `EnsureFrontendRequestsAreStateful` not added | Add `$middleware->statefulApi()` inside `withMiddleware()` |
| `POST /api/login` route missing | Create `AuthController@login` + `LoginRequest` + register route |
| `POST /api/logout` route missing | Add `AuthController@logout` + register route |
| `GET /api/user` is a closure | Convert to `AuthController@user` or keep as closure (closure is fine — simpler) |
| `DatabaseSeeder` seeds wrong user | Change to `admin@alix.com` / `password` |
| No `AuthController` | Create `app/Http/Controllers/Api/AuthController.php` |
| No `LoginRequest` | Create `app/Http/Requests/LoginRequest.php` |
| No auth feature tests | Create `tests/Feature/AuthTest.php` |

### Frontend

| Gap | Action |
|-----|--------|
| `axios` not installed | Install via `pnpm add axios` |
| `vee-validate`, `@vee-validate/zod` not installed | Install via `pnpm add vee-validate @vee-validate/zod` |
| `zod` not installed | Install via `pnpm add zod` |
| `vitest`, `@vue/test-utils`, `@testing-library/vue` not installed | Install via `pnpm add -D vitest @vue/test-utils @testing-library/vue jsdom` |
| `src/router/` does not exist | Create `src/router/index.ts` with routes + `beforeEach` guard |
| `src/stores/` does not exist | Create `src/stores/auth.ts` (`useAuthStore`) |
| `src/api/` does not exist | Create `src/api/client.ts` (axios instance) |
| `src/views/` does not exist | Create `src/views/LoginView.vue` + `src/views/DashboardView.vue` (placeholder) |
| `src/main.ts` — router not mounted | Add `app.use(router)` |
| `App.vue` — smoke demo | Replace with minimal router root (`<RouterView />`) |
| `src/components/ui/` — empty | Install via `shadcn-vue add card input label button` |

### Config / Environment

| Gap | Action |
|-----|--------|
| `SANCTUM_STATEFUL_DOMAINS` | Confirm `localhost:5173` is in `.env` (pre-approved as done) |
| `SESSION_DRIVER` | Confirm `database` (sessions table exists in migration) |
| `SESSION_DOMAIN` | Confirm unset / `null` (correct for localhost) |

---

## Sanctum SPA Flow (target)

The full cookie-based authentication sequence for the SPA:

```
1. Browser   →  GET http://localhost:8000/sanctum/csrf-cookie
              Sanctum's CsrfCookieController sets XSRF-TOKEN cookie (readable by JS)
              Response: 204 No Content

2. Browser   →  POST http://localhost:8000/api/login
              Headers: X-XSRF-TOKEN: <value from cookie> (axios sends automatically)
                       Content-Type: application/json
                       Origin: http://localhost:5173
              Body: { "email": "admin@alix.com", "password": "password" }
              
              EnsureFrontendRequestsAreStateful detects Origin matches stateful domains →
              runs session middleware pipeline (EncryptCookies, StartSession, VerifyCsrfToken)
              LoginRequest validates credentials →
              Auth::attempt() authenticates user →
              Session regenerated →
              Response: 200 { user object }
              Set-Cookie: laravel_session=<encrypted>; HttpOnly; SameSite=Lax

3. Browser   →  GET http://localhost:8000/api/user
              Headers: Cookie: laravel_session=<value>; XSRF-TOKEN=<value>
                       X-XSRF-TOKEN: <value>  (axios sends on every request)
                       Origin: http://localhost:5173
              
              auth:sanctum guard checks → session contains authenticated user →
              Response: 200 { id, name, email, ... }

4. Browser   →  POST http://localhost:8000/api/logout
              Headers: Cookie: laravel_session=<value>
                       X-XSRF-TOKEN: <value>
              
              Auth::logout() invalidates session →
              Session invalidated →
              Response: 204 No Content
              (client clears local state, redirects to /login)

5. Subsequent unauthenticated request to protected route:
              auth:sanctum → no valid session → 401 Unauthorized
              Axios 401 interceptor → router.push('/login')
```

**Key technical detail**: `EnsureFrontendRequestsAreStateful` checks the `Origin` or `Referer` header against `sanctum.stateful` config. If `localhost:5173` is in that list, the middleware pipeline injects session handling into the API request — this is what makes stateful authentication work for the `api` middleware group.

---

## Proposed Architecture

### Backend

**File structure (new files):**
```
apps/api/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   └── Api/
│   │   │       └── AuthController.php       ← login, logout, user
│   │   └── Requests/
│   │       └── LoginRequest.php             ← email + password validation
├── config/
│   └── cors.php                             ← CORS config (create)
├── routes/
│   └── api.php                             ← modified (add login, logout)
├── database/
│   └── seeders/
│       └── DatabaseSeeder.php               ← modified (admin@alix.com)
├── bootstrap/
│   └── app.php                             ← modified (statefulApi())
└── tests/
    └── Feature/
        └── AuthTest.php                    ← login, logout, user tests
```

**Controllers / Requests:**
- `AuthController` — thin controller in `app/Http/Controllers/Api/`. Three methods: `login()`, `logout()`, `user()`.
- No Service layer — business logic here is Auth::attempt() only; no domain service warranted at this complexity level.
- `LoginRequest` — validates `email` (required|email) and `password` (required|string).

**Middleware setup (bootstrap/app.php):**
```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->statefulApi();
})
```
This is the ONE-LINE Laravel 11 way to add `EnsureFrontendRequestsAreStateful` to the `api` group. No manual middleware registration needed.

**Seeder pattern:**
```php
User::factory()->create([
    'name' => 'Alix Admin',
    'email' => 'admin@alix.com',
    'password' => Hash::make('password'),
]);
```
Note: `UserFactory` already uses `bcrypt`/`Hash::make` — `password` field will be hashed automatically if the factory default is used. Safest is to explicitly set it.

### Frontend

**File structure (new files):**
```
apps/web/src/
├── api/
│   └── client.ts              ← axios instance: baseURL, withCredentials, interceptors
├── router/
│   └── index.ts               ← createRouter, routes, beforeEach guard
├── stores/
│   └── auth.ts                ← useAuthStore (Pinia composition style)
├── views/
│   ├── LoginView.vue           ← login form (shadcn-vue Card + Vee-Validate)
│   └── DashboardView.vue       ← placeholder ("Welcome, {user.name}")
├── App.vue                    ← replaced with <RouterView />
└── main.ts                    ← modified: app.use(router)
```

**Router setup (`src/router/index.ts`):**
```typescript
// Routes definition
const routes = [
  {
    path: '/login',
    component: LoginView,
    meta: { requiresAuth: false }
  },
  {
    path: '/dashboard',
    component: DashboardView,
    meta: { requiresAuth: true }  // default
  },
  {
    path: '/',
    redirect: '/dashboard'
  }
]

// beforeEach guard
router.beforeEach(async (to) => {
  const auth = useAuthStore()
  if (!auth.user) {
    try { await auth.fetchUser() } catch { /* 401 */ }
  }
  if (to.meta.requiresAuth !== false && !auth.user) {
    return '/login'
  }
  if (to.path === '/login' && auth.user) {
    return '/dashboard'
  }
})
```

**Axios client (`src/api/client.ts`):**
- Single instance with `baseURL: 'http://localhost:8000'`
- `withCredentials: true` — sends cookies cross-origin
- `headers: { 'X-Requested-With': 'XMLHttpRequest' }` — tells Laravel it's an AJAX request (affects 401 vs 302 response)
- Request interceptor: none needed for CSRF (axios reads `XSRF-TOKEN` cookie and sends `X-XSRF-TOKEN` automatically when `withCredentials: true` and same-site)
- Response interceptor: catch 401 → `router.push('/login')`; ignore 401 on `/api/user` (fetchUser call during guard — expected failure for guests)

**Auth store (`src/stores/auth.ts`, Pinia composition style):**
```typescript
// State
const user = ref<User | null>(null)

// Actions
async function login(email: string, password: string): Promise<void>
async function logout(): Promise<void>
async function fetchUser(): Promise<void>
```
CSRF cookie call is inside `login()`, before the POST: `await client.get('/sanctum/csrf-cookie')`.

**LoginView component (`src/views/LoginView.vue`):**
- shadcn-vue `Card`, `CardHeader`, `CardContent` as layout shell
- shadcn-vue `Input`, `Label` for email and password fields
- shadcn-vue `Button` for submit
- Vee-Validate `useForm` with Zod schema: `z.object({ email: z.string().email(), password: z.string().min(1) })`
- On submit: call `authStore.login()`, catch errors, show error message

### Testing Strategy

**Backend — PHPUnit Feature tests (`tests/Feature/AuthTest.php`):**
1. `test_user_can_login_with_valid_credentials` — POST /api/login with correct credentials → 200, response has user data
2. `test_login_fails_with_invalid_credentials` — POST /api/login with wrong password → 422 (validation) or 401
3. `test_login_validates_email_format` — POST /api/login without email → 422 with validation error
4. `test_authenticated_user_can_get_own_data` — GET /api/user as auth'd user → 200 with user
5. `test_unauthenticated_request_to_protected_route_returns_401` — GET /api/user without session → 401
6. `test_user_can_logout` — POST /api/logout as auth'd user → 204 / 200, session cleared

**Frontend — Vitest component test (`src/views/LoginView.spec.ts`):**
- Mount `LoginView` with stubbed `useAuthStore`
- Assert form fields (email, password) render
- Simulate submit with valid data → assert `auth.login()` called with correct args
- Simulate submit with empty data → assert validation errors shown (no store call)
- (Optional) Simulate failed login → assert error message shown

**What NOT to test:**
- The Axios interceptor internals (test integration, not implementation)
- Router guard logic in isolation (test via navigation instead)
- Sanctum CSRF cookie exchange (that's an integration test, requires running server)

---

## Risks & Gotchas

1. **CRITICAL — `cors.php` missing**: `HandleCors` is in the global middleware stack by default in Laravel 11, but reads `config('cors', [])`. Without `cors.php`, `supports_credentials` is `false` and `allowed_origins` is `[]`. This means preflight OPTIONS requests may pass (no CORS headers = browser blocks), and credentialed requests will be rejected. Must create `cors.php` with `'supports_credentials' => true` and `'allowed_origins' => ['http://localhost:5173']`.

2. **CRITICAL — `EnsureFrontendRequestsAreStateful` not in `api` group**: Without `$middleware->statefulApi()` in `bootstrap/app.php`, the session middleware pipeline is never applied to API requests — cookies arrive but sessions are never started, so `auth:sanctum` will always return 401. This is the most common Sanctum SPA setup mistake.

3. **WARNING — `SESSION_DOMAIN` must be `null` for localhost**: If `SESSION_DOMAIN` is set to `localhost`, browsers may reject cookies on `127.0.0.1`. Since both API (`:8000`) and web (`:5173`) are on `localhost`, `SESSION_DOMAIN` should be unset or `null`. The session config already defaults to `env('SESSION_DOMAIN')` which is null when unset.

4. **WARNING — Axios must have `withCredentials: true` globally**: This must be set on the axios instance, not per-request. If a single request is made without it (e.g., the CSRF cookie fetch), the response cookie may not be stored. Confirm `axios.defaults.withCredentials = true` OR set it on the instance config at creation time.

5. **WARNING — CORS `allowed_origins` must use the exact origin string**: `'http://localhost:5173'` NOT `'localhost:5173'`. Browsers send the full origin including protocol in the `Origin` header. If the config has `localhost:5173` without protocol, CORS will fail.

6. **WARNING — Session driver `database` requires migration**: The `sessions` table migration IS included in `0001_01_01_000000_create_users_table.php` — so this is already handled. But `php artisan migrate` must have been run. Verify in Docker setup that migrations run on startup.

7. **INFO — `X-Requested-With: XMLHttpRequest` header**: Must be set on all axios requests. This tells Laravel to return JSON 401 responses instead of HTML 302 redirects when authentication fails. Without it, unauthenticated API calls return a redirect that the browser follows, breaking the 401 interceptor.

8. **INFO — Router guard ordering**: `fetchUser()` in the `beforeEach` guard must be called ONCE and cached. If called every route change it creates a waterfall. The guard should check `auth.user !== null` first and skip the fetch if already populated.

9. **INFO — `personal_access_tokens` migration**: This migration exists and was run (created by Sanctum publish). It is not needed for SPA mode but exists and is harmless. No action required.

10. **INFO — shadcn-vue components**: The `components.json` is configured but `src/components/ui/` is empty. Components must be installed via `pnpm dlx shadcn-vue@latest add card input label button` before `LoginView` can use them. The task spec requires Card, Input, Label, and Button.

---

## Open Questions

None — scope and tradeoffs pre-approved.

---

## Recommended Next Phase

`sdd-propose` → `sdd-spec` → `sdd-design` → `sdd-tasks` → `sdd-apply` → `sdd-verify`
