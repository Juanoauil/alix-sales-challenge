# Proposal — auth-sanctum

## Problem

The repository currently boots an end-to-end Docker stack (`setup-monorepo-docker` ✅), but **nothing is gated**. The Vue SPA at `localhost:5173` renders a throw-away typography demo. The Laravel API at `localhost:8000` exposes only `/api/health` (open) and a template `/user` closure shielded by `auth:sanctum` — but the gate is decorative: there is no way to authenticate. There is no login form, no auth store, no router, no session controller, no CORS config. A reviewer cannot perform the most basic action the challenge requires: log in to see the app.

The challenge brief calls out three protected surfaces — `/dashboard`, `/sales`, `/entities` — all of which need to be reachable only by authenticated users. Without an auth substrate, none of the downstream changes (`entities-crud`, `sales-registration`, `sales-listing`, `dashboard`) can ship: every one of them depends on `auth:sanctum` on the backend and a route guard on the frontend. Auth is the first feature, not because it's the most interesting, but because **it's the load-bearing wall** every other feature stands on.

Laravel Sanctum is already installed (`composer.json` line 12), Pinia and Vue Router are already in `package.json`, and `SANCTUM_STATEFUL_DOMAINS=localhost:5173` is already in `.env`. The wiring exists — what's missing is the **assembly**: a CORS config, the `statefulApi()` middleware call, an `AuthController`, an axios client, a Pinia store, a router with a guard, and a login view. This change assembles those pieces into a working SPA cookie auth flow.

Beyond functionality, this change locks in the **authentication architecture** for the rest of the project. The decision to use Sanctum's SPA cookie mode (over tokens, JWT, Breeze, Fortify, or Passport) is a one-way door — once the frontend depends on `withCredentials: true` and the backend depends on `EnsureFrontendRequestsAreStateful`, every subsequent endpoint and view is shaped by that choice. Getting it right here costs one day; getting it wrong cascades through five downstream changes.

## Scope

### Backend (`apps/api/`)

- **`config/cors.php`** (CREATED) — explicit CORS config: `paths: ['api/*', 'sanctum/csrf-cookie']`, `allowed_origins: ['http://localhost:5173']`, `allowed_methods: ['*']`, `allowed_headers: ['*']`, `supports_credentials: true`.
- **`bootstrap/app.php`** (MODIFIED) — add `$middleware->statefulApi()` inside `withMiddleware()` to register `EnsureFrontendRequestsAreStateful` on the `api` middleware group.
- **`app/Http/Controllers/Api/AuthController.php`** (CREATED) — thin controller with three methods:
  - `login(LoginRequest $request)` — validate, `Auth::attempt()`, regenerate session, return 200 + user.
  - `logout(Request $request)` — `Auth::logout()`, invalidate session, regenerate token, return 204.
  - `user(Request $request)` — return `$request->user()` as JSON.
- **`app/Http/Requests/LoginRequest.php`** (CREATED) — FormRequest with rules `email: required|email`, `password: required|string`.
- **`routes/api.php`** (MODIFIED) — register `POST /api/login` (public), `POST /api/logout` (auth:sanctum), `GET /api/user` (auth:sanctum). Convert existing `/user` closure into the controller route.
- **`database/seeders/DatabaseSeeder.php`** (MODIFIED) — seed exactly one user: `Alix Admin` / `admin@alix.com` / `password` (bcrypt-hashed). Drop the `test@example.com` placeholder.
- **`tests/Feature/AuthTest.php`** (CREATED) — 6 PHPUnit Feature tests covering login (valid + invalid + validation), authenticated user fetch, unauthenticated 401, and logout.

### Frontend (`apps/web/`)

- **`pnpm add axios vee-validate @vee-validate/zod zod`** (runtime) and **`pnpm add -D vitest @vue/test-utils @testing-library/vue jsdom`** (dev) — install missing dependencies.
- **`pnpm dlx shadcn-vue@latest add card input label button`** — install the four shadcn-vue components needed by `LoginView`.
- **`src/api/client.ts`** (CREATED) — single axios instance: `baseURL: 'http://localhost:8000'`, `withCredentials: true`, `headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }`, response interceptor that catches 401 → `router.push('/login')` (with an opt-out for the silent `fetchUser()` probe).
- **`src/stores/auth.ts`** (CREATED) — Pinia composition-style store: `user: Ref<User | null>`, `login(email, password)`, `logout()`, `fetchUser()`. `login()` first calls `GET /sanctum/csrf-cookie`, then `POST /api/login`.
- **`src/router/index.ts`** (CREATED) — `createRouter(createWebHistory())` with three routes: `/login` (public), `/dashboard` (auth-required), `/` (redirect to `/dashboard`). `beforeEach` global guard that lazy-loads the user once, redirects unauthenticated → `/login`, and bounces authenticated users away from `/login` → `/dashboard`.
- **`src/views/LoginView.vue`** (CREATED) — shadcn-vue `Card` shell, `Input` + `Label` for email/password, `Button` for submit, Vee-Validate `useForm` wired to a Zod schema (`schemas/login.ts`), error banner for backend failures.
- **`src/views/DashboardView.vue`** (CREATED) — placeholder: "Welcome, {user.name}" + logout button. Will be replaced by the real dashboard in the `dashboard` change.
- **`src/schemas/login.ts`** (CREATED) — `z.object({ email: z.string().email(), password: z.string().min(1) })`.
- **`src/main.ts`** (MODIFIED) — `app.use(router)`.
- **`src/App.vue`** (REPLACED) — strip the typography/color smoke demo; reduce to `<RouterView />`.
- **`src/views/LoginView.spec.ts`** (CREATED) — one Vitest + Vue Testing Library component test: renders form, submits with valid data → calls `authStore.login` with correct args; submits empty → shows validation errors and does NOT call store.
- **`vitest.config.ts`** (CREATED) — minimal Vitest config (jsdom env, `setupFiles` if needed).

### Config / Infrastructure

- **`.env`** (api) — confirm `SANCTUM_STATEFUL_DOMAINS=localhost:5173`, `SESSION_DRIVER=database`, `SESSION_DOMAIN` unset. No changes if pre-seeded; document in README.
- **`README.md`** (MODIFIED) — add **Auth** section: admin credentials, the 5-step SPA cookie flow, how to run `php artisan test` and `pnpm vitest`.
- **Docker stack** — no changes. The substrate from `setup-monorepo-docker` stands; this change is pure application code.

## Out of Scope

The following are intentionally deferred — flagged here so reviewers don't expect them:

- **Signup / user registration** — challenge is single-tenant demo; the seeded admin is the only user.
- **Password reset / "forgot password" flow** — requires mail driver, queues, email templates. Out of demo scope.
- **Email verification** — same rationale: no mail driver in dev.
- **Role-Based Access Control (RBAC), permissions, roles, policies** — all routes are simply "authenticated OR not". No multi-role authorization needed for the challenge.
- **OAuth / social login (Google, GitHub, etc.)** — Passport-tier complexity, no use case.
- **MFA / 2FA / TOTP** — not in challenge requirements.
- **Remember me / persistent login tokens** — Sanctum session default (2 hours, configurable) is enough.
- **Account settings, profile editing, change password** — no UI surface for it in scope.
- **Audit logs of login attempts, rate limiting beyond Laravel's default `throttle:api` (60/min)** — Laravel's default suffices for a demo.
- **Pages other than `/login` and `/dashboard`** — `/sales` and `/entities` views are shaped by their own downstream changes; the router guard pattern established here applies to them transparently.
- **Strict TDD** — explicitly waived in tradeoff D. Tests are written alongside code, not before.

## Affected Areas

| Area | Files | Type of change |
|------|-------|----------------|
| Backend routing | `apps/api/routes/api.php` | modified |
| Backend middleware | `apps/api/bootstrap/app.php` | modified |
| Backend CORS config | `apps/api/config/cors.php` | created |
| Backend controllers | `apps/api/app/Http/Controllers/Api/AuthController.php` | created |
| Backend FormRequests | `apps/api/app/Http/Requests/LoginRequest.php` | created |
| Backend seeders | `apps/api/database/seeders/DatabaseSeeder.php` | modified |
| Backend feature tests | `apps/api/tests/Feature/AuthTest.php` | created |
| Frontend HTTP client | `apps/web/src/api/client.ts` | created |
| Frontend auth store | `apps/web/src/stores/auth.ts` | created |
| Frontend router | `apps/web/src/router/index.ts` | created |
| Frontend login view | `apps/web/src/views/LoginView.vue` | created |
| Frontend dashboard placeholder | `apps/web/src/views/DashboardView.vue` | created |
| Frontend validation schema | `apps/web/src/schemas/login.ts` | created |
| Frontend bootstrap | `apps/web/src/main.ts` | modified |
| Frontend root component | `apps/web/src/App.vue` | replaced |
| Frontend test config | `apps/web/vitest.config.ts` | created |
| Frontend component test | `apps/web/src/views/LoginView.spec.ts` | created |
| Frontend shadcn-vue components | `apps/web/src/components/ui/{card,input,label,button}/` | created (CLI-generated) |
| Frontend dependencies | `apps/web/package.json`, `apps/web/pnpm-lock.yaml` | modified |
| Backend env (documented) | `apps/api/.env`, `apps/api/.env.example` | confirmed / documented |
| Docs | `README.md` | modified |

## Confirmed Tradeoffs

### A. Sanctum SPA cookies (stateful) — not token-based

**Decision**: Use Sanctum's SPA mode with HttpOnly session cookies. NOT personal access tokens, NOT JWT.

**Reasoning**:
- The frontend is a same-host SPA (`localhost:5173` → `localhost:8000`). Cookie-based auth is the **explicitly documented Laravel pattern** for this exact scenario — "SPA Authentication" is its own section in the Sanctum docs.
- `HttpOnly` + `SameSite=Lax` cookies are unreadable by JavaScript → categorically immune to XSS-driven token exfiltration. localStorage tokens are not.
- No client-side token lifecycle: no refresh tokens to manage, no expiration to track, no "is my token still valid?" logic. The session cookie's lifecycle is handled by Laravel's session middleware and the browser.
- The one trade-off — credentialed cookies require CORS configured correctly — is a **one-time setup cost**, not a recurring runtime concern. We own both origins.

**Alternative considered — Personal Access Tokens**: Rejected. Requires manual localStorage storage (XSS exposure), manual `Authorization: Bearer` header on every axios request, and manual refresh logic if expiration is added. Sanctum supports both modes; SPA mode is the pattern for same-domain Vue/React apps. The cost of using tokens is real (XSS, plumbing); the benefit (working across domains) doesn't apply here.

### B. Single seeded user via `DatabaseSeeder` — not user factory or signup flow

**Decision**: Hardcode one user — `Alix Admin` / `admin@alix.com` / `password` — directly in `DatabaseSeeder::run()`. No factory call, no signup endpoint.

**Reasoning**:
- The challenge is single-tenant. There is no business reason to support multiple users.
- A signup flow doubles the surface (signup endpoint, signup view, email-uniqueness UX) for zero feature value in the demo.
- Hardcoded credentials in the seeder are **discoverable and reproducible**: reviewer clones, runs `docker compose up`, runs `php artisan migrate --seed`, logs in. Zero ambiguity.
- README will explicitly document the credentials. This is the same pattern used by every Laravel starter (`test@example.com / password`).

**Alternative considered — `User::factory()->create(['email' => 'admin@alix.com'])`**: Rejected. The factory would generate a random name + password, which we'd then have to override anyway. Net result is the same lines of code with more indirection. Direct `User::create()` is clearer.

**Alternative considered — Signup flow**: Rejected. Adds a controller, a view, a route, validation, and uniqueness handling. Zero value in a demo where the reviewer needs to log in as one user, see the dashboard, and move on.

### C. axios with interceptors — not native `fetch`

**Decision**: Use axios as the HTTP client, configured as a single instance in `src/api/client.ts`.

**Reasoning**:
- axios reads the `XSRF-TOKEN` cookie and sends `X-XSRF-TOKEN` on every request **automatically** when `withCredentials: true` is set. With `fetch`, this requires manual cookie parsing + header injection on every call — boilerplate every Vue developer ends up reimplementing.
- axios interceptors are first-class: catching 401 globally to redirect to `/login` is two lines. With `fetch`, it requires a custom wrapper function and every call site to use it.
- axios returns JSON by default and throws on non-2xx. `fetch` requires `.json()` chaining and manual `if (!res.ok) throw` — small per call, multiplied across the codebase.
- Bundle cost of axios (~13KB gzipped) is negligible against the productivity gain and the consistency it enforces across the team.

**Alternative considered — native `fetch` + custom wrapper**: Rejected. Building a "fetch with CSRF + credentials + 401 redirect + JSON" wrapper is reinventing axios badly. If we don't want axios, we want **a library**; rolling our own is the worst of both worlds.

**Alternative considered — `ofetch` / `ky`**: Considered. Both are smaller and more modern, but the ecosystem familiarity of axios — every Vue tutorial, every Laravel tutorial, every Stack Overflow answer uses axios with Laravel Sanctum — wins. For a 1-week challenge, "boring tech" is the right call.

### D. PHPUnit feature tests + 1 Vitest component test — no strict TDD

**Decision**: 6 PHPUnit Feature tests for the backend auth surface. 1 Vitest + Vue Testing Library component test for `LoginView`. No strict TDD — tests are written alongside implementation, not before.

**Reasoning**:
- **Feature tests over Unit tests for backend**: auth flows are integration concerns (router + middleware + controller + session + database). Mocking that stack out for "unit" tests gives false confidence. PHPUnit Feature tests with `RefreshDatabase` exercise the real stack with a test sqlite/postgres — the only meaningful coverage.
- **One component test is enough**: `LoginView` is the only UI surface in this change with meaningful logic (form validation, submit handler, error display). DashboardView is a placeholder — testing "Welcome, Alix Admin" renders is theater. Router guards and axios interceptors are tested via the backend feature tests' behavior; testing them in isolation tests the mocks, not the system.
- **No strict TDD**: SDD init for this project marked `strict_tdd: false`. The challenge has a 1-week ceiling; writing failing tests first for plumbing code (controller + form request + axios client) is process overhead with no defect-reduction payoff at this scope.

**Alternative considered — strict TDD (red-green-refactor)**: Rejected for this change. TDD shines when the design is uncertain and tests drive discovery. Auth scaffolding is a solved problem with a single canonical pattern (Sanctum SPA flow). Tests-after, written deliberately to cover the happy path + 5 named edge cases, gives the same coverage outcome with less ceremony.

**Alternative considered — also unit-testing the Pinia store and axios interceptor**: Rejected as gold-plating. The store is three functions that call axios; the interceptor is six lines. Both are covered transitively by the LoginView component test (`login()` is exercised) and the backend feature tests (the actual HTTP contract is verified). Isolated unit tests would test the mocks.

## Risks

### CRITICAL

1. **Missing `config/cors.php` silently blocks all credentialed requests** (explore §1)
   Laravel 11's `HandleCors` middleware is registered globally, but reads `config('cors', [])` and falls back to defaults where `supports_credentials = false` and `allowed_origins = []`. Preflight OPTIONS responses come back without the credentials header → browser blocks the actual POST → no cookies ever flow → login appears to "do nothing".
   **Mitigation**: The first apply task creates `apps/api/config/cors.php` with explicit `supports_credentials: true`, `allowed_origins: ['http://localhost:5173']`, `allowed_methods: ['*']`, `allowed_headers: ['*']`, and `paths: ['api/*', 'sanctum/csrf-cookie']`. Verification: `curl -i -X OPTIONS -H "Origin: http://localhost:5173" -H "Access-Control-Request-Method: POST" http://localhost:8000/api/login` must return `Access-Control-Allow-Credentials: true` and `Access-Control-Allow-Origin: http://localhost:5173`.

2. **`EnsureFrontendRequestsAreStateful` not in the `api` middleware group** (explore §2)
   This is the #1 Sanctum SPA setup mistake. Without `$middleware->statefulApi()` in `bootstrap/app.php`, the session middleware pipeline never runs for `/api/*` routes. Cookies arrive in the request, but no session is started, so `auth:sanctum` always returns 401 — even with a valid `laravel_session` cookie. Symptom: login appears to succeed (returns 200 + user), but the next call to `/api/user` returns 401.
   **Mitigation**: Same apply task that creates `cors.php` adds `$middleware->statefulApi();` inside `withMiddleware()`. Verification: PHPUnit feature test `test_authenticated_user_can_get_own_data` exercises this path end-to-end.

### WARNING

3. **`SESSION_DOMAIN` misconfiguration breaks cookies on `localhost`** (explore §3)
   If `SESSION_DOMAIN` is set (e.g., to `localhost`), some browsers reject the cookie because `localhost` isn't a valid public-suffix domain. Symptom: `Set-Cookie` appears in response headers, but `document.cookie` is empty and subsequent requests don't include it.
   **Mitigation**: Verify `SESSION_DOMAIN` is unset (`null`) in `apps/api/.env`. Document this in README under "Auth troubleshooting". Default Laravel config reads `env('SESSION_DOMAIN')` which evaluates to `null` when unset — correct behavior.

4. **`withCredentials` must be set on the axios INSTANCE, not per-request** (explore §4)
   If a single request omits `withCredentials: true` (especially the `/sanctum/csrf-cookie` call, easy to forget), the `XSRF-TOKEN` cookie won't be stored — and every subsequent POST will fail CSRF validation with a 419.
   **Mitigation**: Configure `withCredentials: true` once on the axios instance creation in `src/api/client.ts`. Never use `axios.get(...)` (global axios) — only `client.get(...)`. ESLint rule could enforce this; for now, code review.

5. **CORS `allowed_origins` must include the protocol** (explore §5)
   `'http://localhost:5173'` ≠ `'localhost:5173'`. Browsers send the full origin (with protocol) in the `Origin` header. A missing `http://` prefix in CORS config means no match, no `Access-Control-Allow-Origin` header, request blocked.
   **Mitigation**: Spec the CORS config string verbatim in `proposal.md` (above) and the spec phase. Code review of `cors.php` checks for the protocol.

6. **`X-Requested-With: XMLHttpRequest` header required for JSON 401 instead of HTML 302** (explore §7)
   Laravel's default `Authenticate` middleware redirects to a `login` route (HTML 302) when unauthenticated, UNLESS the request looks like AJAX. Without `X-Requested-With: XMLHttpRequest`, the axios interceptor sees a 302 (followed automatically), not a 401, and the redirect-to-login logic never fires.
   **Mitigation**: Hardcode `headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }` in the axios instance config. Backend test `test_unauthenticated_request_to_protected_route_returns_401` asserts the response is `401` JSON, not `302` HTML.

### INFO

7. **Router guard `fetchUser()` must run once and cache** (explore §8)
   Calling `auth.fetchUser()` on every navigation creates a waterfall (network round-trip per route change). The guard must check `if (auth.user !== null) return` before calling `fetchUser`.
   **Mitigation**: Spec the guard pseudocode in the design phase; implement the early-return in apply.

8. **`personal_access_tokens` migration is present but unused** (explore §9)
   Created when Sanctum was installed. Not needed in SPA mode but harmless — it's an empty table. No action required.

9. **shadcn-vue components must be installed via CLI before LoginView compiles** (explore §10)
   `pnpm dlx shadcn-vue@latest add card input label button` populates `src/components/ui/{card,input,label,button}/`. If forgotten, `LoginView.vue` won't compile.
   **Mitigation**: First task in the frontend track is `shadcn-vue add card input label button`.

10. **First-time `pnpm install` inside Docker may take >2 min on cold cache**
    Adding axios + vee-validate + zod + vitest + jsdom + @vue/test-utils + @testing-library/vue triggers a fresh `pnpm install` in the `web` container. Reviewers may think the boot is stuck.
    **Mitigation**: README "Auth setup" section calls this out: "first boot after `auth-sanctum` may take ~2 min to install new deps; subsequent boots use the pnpm cache volume".

## Success Criteria

1. `docker compose up --build` boots all 3 services healthy (regression check from `setup-monorepo-docker`).
2. `GET http://localhost:8000/sanctum/csrf-cookie` from the browser sets the `XSRF-TOKEN` cookie (verified in DevTools → Application → Cookies).
3. `POST /api/login` with `admin@alix.com` / `password` returns `200` + the user object, and sets the `laravel_session` cookie (HttpOnly, SameSite=Lax).
4. `POST /api/login` with wrong credentials returns `422` (validation failure) or `401` (auth failure) — JSON, never HTML.
5. `GET /api/user` with valid session returns `200` + the authenticated user.
6. `GET /api/user` without session returns `401` JSON, NOT a `302` HTML redirect.
7. `POST /api/logout` invalidates the session — subsequent `GET /api/user` returns `401`.
8. Browser: navigating to `/` while unauthenticated redirects to `/login`.
9. Browser: submitting the login form with valid credentials lands the user on `/dashboard` with their name visible.
10. Browser: refreshing `/dashboard` after login keeps the user authenticated (session persists, `fetchUser` rehydrates the store).
11. Browser: clicking logout clears the store, redirects to `/login`, and a subsequent `GET /api/user` returns `401`.
12. `php artisan test --filter=AuthTest` — **6/6 feature tests pass**.
13. `pnpm vitest run` — `LoginView.spec.ts` passes.
14. `README.md` documents the admin credentials and the auth flow.

## Alternatives Ruled Out (Architecture)

### Sanctum Token mode (Personal Access Tokens)
Covered in tradeoff A. Summary: localStorage tokens are XSS-exposed, require manual `Authorization` header on every request, and add lifecycle management. SPA cookie mode is the Sanctum-documented pattern for this scenario.

### Laravel Breeze
Breeze in its default mode scaffolds **Blade views** — server-rendered HTML. We have a separate Vue SPA, not a Blade frontend. Breeze's "Vue + Inertia" mode generates Inertia-glued pages, which is a different architecture (no separate Vue Router, no separate axios client — server-driven navigation). Our project is a true SPA with its own router; Inertia is incompatible.

### Laravel Jetstream
Opinionated stack — bundles Livewire OR Inertia, plus profile management, team management, two-factor auth, API tokens UI. All of that is out of scope. Jetstream's coupling to its starter UI makes ripping out the extras costlier than building 3 endpoints from scratch.

### Laravel Fortify
Backend-only auth toolkit — no UI. Considered seriously: it gives login, password reset, 2FA, email verification, password confirmation, recovery codes. **Rejected** because:
- 7 of its 8 features are out of scope (only login is needed).
- Each feature is a separate "Action" class — more files to skim during code review.
- Manual Sanctum + 1 `AuthController` + 1 `LoginRequest` is **fewer lines, fewer concepts, more transparent** for a challenge where the reviewer evaluates judgment, not framework consumption.
- Fortify's value emerges at scale (real apps with password reset, etc.). At this scale it's overhead.

### JWT (e.g., `tymon/jwt-auth`, `lcobucci/jwt`)
Not Laravel-idiomatic for same-host SPAs. JWT shines for stateless distributed systems (microservices, mobile clients, third-party API consumers). For a single Vue SPA talking to one Laravel API on the same machine, JWT brings:
- Manual signing/verification setup.
- Token rotation logic (or accept long-lived tokens with no revocation story).
- Blacklist/denylist for logout (JWTs are stateless; logout requires server-side state anyway → defeats the purpose).
- No `HttpOnly` protection (tokens live in localStorage or memory).

Net: more complexity, no security benefit, no scalability benefit at this scope.

### OAuth 2 / Laravel Passport
Massive overkill. Passport is for issuing tokens to third-party clients (think "Login with Alix" buttons on other apps). There are no third-party clients. No need for authorization grants, refresh tokens, scopes, or client credentials. Wrong tool.

### Native `fetch` over `axios`
Covered in tradeoff C. Summary: re-implements axios badly.

### shadcn-vue components vs handcrafted form
shadcn-vue is already initialized (`components.json` exists). Using `Card`, `Input`, `Label`, `Button` instead of raw `<input>` + `<button>` gives consistent design-token-aware styling that matches the rest of the app (downstream changes will use these same components heavily). Handcrafting would be cheaper today but creates inconsistency tomorrow.

## Dependencies

**Upstream** (must be complete first):
- `setup-monorepo-docker` ✅ — provides the Docker stack, Sanctum install, Pinia, Vue Router, Tailwind, shadcn-vue init, and pre-seeded env vars.

**Downstream** (this change unblocks):
- `entities-crud` — all `/api/clients`, `/api/products`, `/api/services` endpoints will be protected by `auth:sanctum`.
- `sales-registration` — `POST /api/sales` requires auth.
- `sales-listing` — `GET /api/sales` requires auth; `/sales` view uses the router guard.
- `dashboard` — `/dashboard` becomes the post-login landing page; the placeholder created here is replaced by the real dashboard.

## Estimated Complexity

- **Backend**: SMALL — 1 controller (3 methods), 1 FormRequest, 1 config file, 1 middleware line, 1 seeder edit, 6 feature tests.
- **Frontend**: MEDIUM — axios client, Pinia store, router + guard, 2 views, 1 Zod schema, App.vue replacement, dependency installs + shadcn-vue component installs, 1 component test.
- **Tests**: SMALL — 6 PHPUnit + 1 Vitest.
- **Infrastructure**: NONE — Docker stack stands.

**Total**: ~1–2 focused implementation sessions.
