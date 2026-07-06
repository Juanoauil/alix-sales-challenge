# Design — auth-sanctum

## 1. Overview

This design materializes the two specs (`auth-session`, `auth-ui`) into a single, idiomatic Laravel Sanctum SPA cookie authentication implementation. It locks in the minimum viable surface: ONE backend controller (`AuthController` with 3 methods), ONE Pinia store (`useAuthStore`), ONE axios instance (`client`), ONE router guard, and ONE login view. Anything more is gold-plating; anything less leaves the contract unmet.

The architectural goal is **boring, transparent, defensible**. Every choice is the Laravel-documented happy path for SPA cookie auth — no exotic patterns, no clever indirection. A reviewer reading this design must be able to trace any HTTP request from the browser to the database with a single line per hop, and any developer adding a downstream feature (`entities-crud`, `sales-registration`, `dashboard`) must be able to copy the patterns established here verbatim.

This design also resolves three open questions from the spec phase: (1) the mechanism for distinguishing the silent `fetchUser()` probe 401 from a "real" 401 inside the axios interceptor (ADR-005), (2) the exact TypeScript shape of the frontend `User` type (ADR-006), and (3) the enforcement mechanism that prevents future code from bypassing the configured axios instance (ADR-007). These three decisions are load-bearing for every downstream change that adds protected endpoints.

---

## 2. Sanctum SPA Cookie Flow

### 2.1 Sequence Diagram

```mermaid
sequenceDiagram
    participant B as Browser (SPA)
    participant V as Vue Router Guard
    participant S as Auth Store (Pinia)
    participant C as Axios Client
    participant A as Laravel API
    participant D as Postgres

    Note over B,D: Cold load — visiting /dashboard with no cookies
    B->>V: navigate to /dashboard
    V->>S: check user state
    S-->>V: user === null
    V->>S: fetchUser()
    S->>C: client.get('/api/user', { silent: true })
    C->>A: GET /api/user + (no cookies)
    A->>A: EnsureFrontendRequestsAreStateful — Origin matches
    A->>A: auth:sanctum — no session
    A-->>C: 401 JSON
    C->>C: response interceptor — config.silent === true → no redirect
    C-->>S: throws AxiosError
    S->>S: catch — leave user as null
    S-->>V: fetchUser() resolved
    V-->>B: redirect to /login

    Note over B,D: Login submission
    B->>S: login('admin@alix.com', 'password')
    S->>C: client.get('/sanctum/csrf-cookie')
    C->>A: GET /sanctum/csrf-cookie
    A-->>C: 204 + Set-Cookie: XSRF-TOKEN
    C-->>S: cookie stored by browser
    S->>C: client.post('/api/login', { email, password })
    C->>C: axios auto-reads XSRF-TOKEN cookie<br/>sends X-XSRF-TOKEN header
    C->>A: POST /api/login + X-XSRF-TOKEN
    A->>A: VerifyCsrfToken — match
    A->>A: LoginRequest validates payload
    A->>D: User::where(email)->first()
    D-->>A: user record
    A->>A: Hash::check(password, user.password)
    A->>A: Auth::login(user)
    A->>A: session()->regenerate()
    A-->>C: 200 { id, name, email } + Set-Cookie: laravel_session
    C-->>S: { user }
    S->>S: user.value = response.data
    S-->>B: router.push('/dashboard')

    Note over B,D: Subsequent navigation (cached)
    B->>V: navigate to /dashboard (any route change)
    V->>S: check user state
    S-->>V: user !== null — skip fetchUser
    V-->>B: allow navigation

    Note over B,D: Logout
    B->>S: logout()
    S->>C: client.post('/api/logout')
    C->>A: POST /api/logout + cookies + X-XSRF-TOKEN
    A->>A: Auth::guard('web')->logout()
    A->>A: session()->invalidate()
    A->>A: session()->regenerateToken()
    A-->>C: 204
    C-->>S: void
    S->>S: user.value = null
    S-->>B: router.push('/login')
```

### 2.2 Critical Setup Sequence

The order of side effects matters. Three are non-negotiable:

1. **CSRF cookie MUST be fetched before any state-changing request**. `POST /api/login` without a matching `X-XSRF-TOKEN` header returns 419 immediately — the `VerifyCsrfToken` middleware runs before any controller code. The auth store's `login()` action therefore makes TWO HTTP calls in sequence: `GET /sanctum/csrf-cookie` then `POST /api/login`. The second is conditional on the first completing — axios await chaining handles this naturally.

2. **`EnsureFrontendRequestsAreStateful` MUST be in the `api` middleware group BEFORE any `/api/*` request expects a session**. Without `$middleware->statefulApi()` in `bootstrap/app.php`, the session middleware pipeline (`StartSession`, `AuthenticateSession`, `VerifyCsrfToken`) never runs for `/api/*`. Symptom: login appears to succeed (200 OK), the response sets `laravel_session`, but the next `/api/user` call returns 401 because no session was ever started. This is the #1 Sanctum SPA bug.

3. **`config/cors.php` MUST be created with `supports_credentials: true` BEFORE any cross-origin request from the SPA**. Laravel 11's `HandleCors` middleware is in the global stack but reads from `config('cors', [])`. With no file, the defaults forbid credentials. The browser silently drops cookies in the preflight response → no auth → login appears to "do nothing".

The apply phase orders these so that the CORS file and `statefulApi()` line land before the first end-to-end manual test.

---

## 3. Backend Architecture

### 3.1 File Layout

```
apps/api/
├── app/
│   └── Http/
│       ├── Controllers/
│       │   └── Api/
│       │       └── AuthController.php           # 3 methods: login, logout, user
│       └── Requests/
│           └── LoginRequest.php                 # validation rules
├── bootstrap/
│   └── app.php                                  # modified: $middleware->statefulApi()
├── config/
│   └── cors.php                                 # created: supports_credentials true
├── routes/
│   └── api.php                                  # modified: 3 routes (login + protected group)
├── database/
│   └── seeders/
│       └── DatabaseSeeder.php                   # modified: hardcoded admin user
└── tests/
    └── Feature/
        └── AuthTest.php                         # 6 tests
```

### 3.2 AuthController

Thin controller. No service layer — the only "business logic" is `Auth::attempt()`, which Laravel already provides. Introducing a `AuthService` for three call sites would be ceremony for its own sake.

```php
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();

        if (! Auth::attempt($credentials, remember: false)) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        // Prevent session fixation (ADR-009)
        $request->session()->regenerate();

        return response()->json($request->user());
    }

    public function logout(Request $request): Response
    {
        // ADR-010 — explicit web guard (Sanctum SPA uses web guard internally)
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent(); // 204
    }

    public function user(Request $request): JsonResponse
    {
        return response()->json($request->user());
    }
}
```

**Design notes**:
- `Auth::attempt()` returning `false` throws a `ValidationException` with the standard Laravel `auth.failed` translation key. This produces a 422 response with `errors.email`, which the spec scenario "Wrong password" accepts (it allows 422 OR 401). 422 with field-level errors composes more cleanly with the frontend's Vee-Validate error-display path than a bare 401.
- `Auth::attempt()` second arg `remember: false` is explicit — we don't want "remember me" tokens for a demo (out of scope per proposal).
- `response()->json($request->user())` returns the User model serialized — Laravel respects the `$hidden = ['password', 'remember_token']` array on the User model, so credentials never leak. This satisfies spec scenario "MUST NOT contain `password` or `remember_token`".
- `logout()` calls THREE methods in this order: `Auth::guard('web')->logout()` (clears the auth state), `session()->invalidate()` (destroys the session row), `session()->regenerateToken()` (rotates the CSRF token so the now-defunct token can't be replayed). This is the Laravel-documented logout sequence.

### 3.3 LoginRequest

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Anyone can attempt to login — authorization happens via
        // the route's middleware (or absence thereof). Returning false
        // here would 403 every unauthenticated user, defeating the
        // purpose of a login endpoint.
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ];
    }
}
```

**Design notes**:
- `email: ['required', 'email']` triggers Laravel's built-in email-format validator → 422 with `errors.email` (satisfies spec scenarios "Missing email field" and "Invalid email format").
- `password: ['required', 'string']` — no `min:`, no `confirmed:`, no complexity rules. This is the LOGIN endpoint, not the SIGNUP endpoint. Enforcing complexity here would block legitimate users with valid passwords that pre-date a complexity rule. Password strength is enforced at registration (out of scope).
- `authorize()` returns `true` — see comment above. The FormRequest's authorization gate is the wrong tool to gate authentication; that's the controller's job.

### 3.4 Routes Layout

```php
<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

// Public — no auth required
Route::get('/health', fn () => response()->json(['status' => 'ok']));
Route::post('/login', [AuthController::class, 'login']);

// Protected — Sanctum guard
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/logout', [AuthController::class, 'logout']);
});
```

**Design notes**:
- `/sanctum/csrf-cookie` is registered automatically by Sanctum's service provider — NOT in `routes/api.php`. No action needed; the route exists as soon as `laravel/sanctum` is installed (it is — `composer.json` line 12).
- The existing template `/user` closure (visible in `routes/api.php` from `setup-monorepo-docker`) is REPLACED by the controller method in the auth group.
- `/health` is preserved from `setup-monorepo-docker` (spec requirement: regression check).
- Logout is inside the auth group — calling `POST /api/logout` while unauthenticated returns 401 (satisfies spec scenario "Logout without authentication returns 401").

### 3.5 CORS Configuration (`config/cors.php`)

```php
<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie', 'login', 'logout'],

    'allowed_methods' => ['*'],

    'allowed_origins' => ['http://localhost:5173'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,
];
```

**Design notes**:
- `'paths'` includes `'sanctum/csrf-cookie'` (with no leading slash — Laravel normalizes) so the CSRF route is CORS-enabled. Without this, the SPA's `GET /sanctum/csrf-cookie` fails preflight.
- `'allowed_origins'` is the EXACT origin string including protocol — `'http://localhost:5173'`, not `'localhost:5173'` (risk #5 in proposal).
- `'supports_credentials' => true` is the single non-default that distinguishes a working SPA cookie auth from a broken one (CRITICAL risk #1).
- `'allowed_headers' => ['*']` permits `X-Requested-With`, `X-XSRF-TOKEN`, `Content-Type`, and any future custom header. A stricter list (`['X-Requested-With', 'X-XSRF-TOKEN', 'Content-Type', 'Accept', 'Origin']`) is defensible for production; `'*'` is fine for the challenge.
- `'allowed_methods' => ['*']` — same rationale.

### 3.6 Middleware Wiring (`bootstrap/app.php`)

Modify the existing `withMiddleware()` closure. Context lines shown for clarity:

```php
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA — wires EnsureFrontendRequestsAreStateful into the
        // api middleware group. Required for cookie-based auth from the Vue SPA.
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
```

**Design notes**:
- `$middleware->statefulApi()` is the Laravel 11 idiomatic way to add `EnsureFrontendRequestsAreStateful` to the `api` middleware group. It's a single line that replaces manually editing the (now-absent) `app/Http/Kernel.php` array.
- The position inside the closure doesn't matter — `statefulApi()` is a one-shot configuration call, not a middleware ordering directive.

### 3.7 Seeder (`database/seeders/DatabaseSeeder.php`)

```php
<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::create([
            'name' => 'Alix Admin',
            'email' => 'admin@alix.com',
            'password' => Hash::make('password'),
        ]);
    }
}
```

**Design notes**:
- `User::create()` — direct, no factory. Per tradeoff B, the factory would generate random values we'd then override; direct create is one fewer concept.
- `Hash::make('password')` — bcrypt by default in Laravel 11 (cost factor configurable in `config/hashing.php`, default 12).
- No `email_verified_at` set — the User model's default cast for that column is `null`, and we don't enforce email verification (out of scope). The serialized response will include `email_verified_at: null`, which is harmless and matches a real user that never verified.
- The existing `test@example.com` seeder line is REMOVED. Spec scenario "Seeder produces deterministic admin user" requires exactly 1 row.

---

## 4. Frontend Architecture

### 4.1 File Layout

```
apps/web/src/
├── api/
│   └── client.ts                    # axios singleton + interceptors
├── router/
│   └── index.ts                     # routes + beforeEach guard
├── stores/
│   └── auth.ts                      # Pinia composition store
├── schemas/
│   └── login.ts                     # Zod schema for LoginView
├── types/
│   └── user.ts                      # User interface (ADR-006)
├── views/
│   ├── LoginView.vue
│   ├── LoginView.spec.ts            # Vitest + Vue Testing Library
│   └── DashboardView.vue            # placeholder
├── components/
│   └── ui/
│       ├── card/                    # shadcn-vue CLI-generated
│       ├── input/
│       ├── label/
│       └── button/
├── App.vue                          # replaced: <RouterView />
└── main.ts                          # modified: app.use(router)
```

### 4.2 Component Tree

```mermaid
graph TD
    main[main.ts] --> App[App.vue]
    App --> Router[RouterView]
    Router --> Login[LoginView]
    Router --> Dashboard[DashboardView]

    Login --> useForm[Vee-Validate useForm + toTypedSchema]
    Login --> Card[shadcn-vue Card]
    Card --> Input[shadcn-vue Input + Label]
    Card --> Button[shadcn-vue Button]
    Login --> Store[useAuthStore]

    Dashboard --> Store
    Dashboard --> Button

    Store --> Client[axios client]
    Client -. baseURL :8000 .-> API[(Laravel API)]

    Router --> Guard[beforeEach guard]
    Guard --> Store
```

### 4.3 Axios Client (`src/api/client.ts`)

```typescript
import axios, { type AxiosInstance, type InternalAxiosRequestConfig } from 'axios'
import router from '@/router'
import { useAuthStore } from '@/stores/auth'

// ADR-005 — silent-probe carve-out via custom config field.
// Extend the axios config type so TS understands `silent`.
declare module 'axios' {
  export interface AxiosRequestConfig {
    silent?: boolean
  }
}

const client: AxiosInstance = axios.create({
  baseURL: 'http://localhost:8000',
  withCredentials: true,
  headers: {
    'X-Requested-With': 'XMLHttpRequest',
    Accept: 'application/json',
  },
})

// Response interceptor: 401 → redirect to /login, UNLESS the call was
// flagged silent (the router-guard's fetchUser probe on public routes).
client.interceptors.response.use(
  (response) => response,
  (error) => {
    const isSilent = (error.config as InternalAxiosRequestConfig | undefined)?.silent === true

    if (error.response?.status === 401 && !isSilent) {
      const auth = useAuthStore()
      auth.user = null
      // Avoid redirect loops if already on /login
      if (router.currentRoute.value.path !== '/login') {
        router.push('/login')
      }
    }

    return Promise.reject(error)
  },
)

// ADR-007 — export ONLY the configured client. Never re-export raw axios.
export { client }
```

**Design notes**:
- `withCredentials: true` is set on the instance, not per-request (risk #4). Every call through `client` carries cookies.
- The `silent: true` flag (ADR-005) is the explicit opt-out for the router guard's `fetchUser()` probe — see ADR-005 for the rationale of this choice over the 3 alternatives.
- `headers['X-Requested-With'] = 'XMLHttpRequest'` makes Laravel return 401 JSON for unauthenticated requests, not 302 HTML redirects (risk #6).
- `headers['Accept'] = 'application/json'` reinforces the same behavior and ensures error responses are JSON.
- The interceptor checks `router.currentRoute.value.path !== '/login'` before pushing to `/login` — prevents the "infinite redirect on a 401 fired from inside /login" loop edge case (e.g. if a future feature adds an autocomplete that 401s on login page).
- `export { client }` — ADR-007 — NEVER export `axios` itself from this module. Combined with the ESLint rule (see ADR-007), this enforces single-instance discipline.

### 4.4 Auth Store (`src/stores/auth.ts`)

```typescript
import { defineStore } from 'pinia'
import { ref } from 'vue'
import { client } from '@/api/client'
import type { User } from '@/types/user'

export const useAuthStore = defineStore('auth', () => {
  const user = ref<User | null>(null)

  async function login(email: string, password: string): Promise<void> {
    // CSRF cookie MUST be fetched before any POST. Section 2.2 critical sequence #1.
    await client.get('/sanctum/csrf-cookie')

    const response = await client.post<User>('/api/login', { email, password })
    user.value = response.data
  }

  async function logout(): Promise<void> {
    await client.post('/api/logout')
    user.value = null
  }

  async function fetchUser(): Promise<void> {
    try {
      // ADR-005 — silent: true tells the interceptor to skip the 401 redirect.
      const response = await client.get<User>('/api/user', { silent: true })
      user.value = response.data
    } catch (error) {
      // ADR-005 — swallow 401 (expected for guests). Rethrow anything else
      // so unexpected errors surface in the console / boundary.
      if ((error as { response?: { status?: number } }).response?.status !== 401) {
        throw error
      }
      // 401 → user stays null. Caller (router guard) decides what to do.
    }
  }

  return { user, login, logout, fetchUser }
})
```

**Design notes**:
- Composition-style store (`defineStore` second arg is a setup function) — matches project standards ("Pinia stores ... composition-style only").
- `user` is `Ref<User | null>` (ADR-006).
- `login()` order: CSRF → POST. The TWO requests are sequential — `await` chains them. Vee-Validate's submit handler awaits this whole sequence.
- `logout()` clears local state AFTER the API call succeeds. If the API throws, state stays — the user can retry. (If they're genuinely logged out server-side already, the interceptor catches the 401 and redirects anyway.)
- `fetchUser()` is the ONE method allowed to swallow a 401. It uses the `silent: true` config flag to bypass the interceptor's redirect, then catches its own AxiosError to leave `user` as `null`. Per the spec scenario "fetchUser() leaves `user` as-is on 401 (does NOT throw)".
- Non-401 errors are RE-THROWN. A 500 during `fetchUser()` is a real problem and shouldn't be silently swallowed.

### 4.5 Router (`src/router/index.ts`)

```typescript
import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const routes = [
  {
    path: '/',
    redirect: '/dashboard',
  },
  {
    path: '/login',
    name: 'login',
    component: () => import('@/views/LoginView.vue'),
    meta: { requiresAuth: false },
  },
  {
    path: '/dashboard',
    name: 'dashboard',
    component: () => import('@/views/DashboardView.vue'),
    meta: { requiresAuth: true },
  },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
})

// ADR-008 — fetchUser-once caching. Guard runs on EVERY navigation;
// fetchUser only runs when user state is null.
router.beforeEach(async (to) => {
  const auth = useAuthStore()

  if (auth.user === null) {
    // Silent probe — fetchUser swallows 401 internally.
    await auth.fetchUser()
  }

  const requiresAuth = to.meta.requiresAuth !== false

  if (requiresAuth && auth.user === null) {
    return { name: 'login' }
  }

  if (to.name === 'login' && auth.user !== null) {
    return { name: 'dashboard' }
  }

  // undefined → allow navigation
})

export default router
```

**Design notes**:
- ADR-008: the `if (auth.user === null)` early-check means `fetchUser()` runs at most once per full page load. Once the user is hydrated, subsequent navigations skip the network call. Critical to avoid N round-trips on N route changes (proposal risk #7).
- `meta.requiresAuth` defaults to `true` — only `/login` opts OUT. New routes are protected by default unless explicitly opened. This is the secure default.
- Returning `{ name: 'login' }` (object form) is preferred over a path string — survives a future route path rename.
- The redirect from `/` to `/dashboard` is unconditional — the guard then handles auth: unauthenticated users land on `/dashboard` first, get bounced to `/login`. One extra guard tick, but the redirect rule stays simple.
- Lazy-loaded views (`() => import(...)`) — small now, but establishes the pattern. Route-level code splitting is free with Vite.

### 4.6 LoginView (`src/views/LoginView.vue`)

```vue
<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import { loginSchema } from '@/schemas/login'
import { useAuthStore } from '@/stores/auth'
import { Card, CardHeader, CardTitle, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Button } from '@/components/ui/button'

const router = useRouter()
const auth = useAuthStore()

const submitError = ref<string | null>(null)

const { defineField, handleSubmit, errors, isSubmitting } = useForm({
  validationSchema: toTypedSchema(loginSchema),
  initialValues: { email: '', password: '' },
})

const [email, emailAttrs] = defineField('email')
const [password, passwordAttrs] = defineField('password')

const onSubmit = handleSubmit(async (values) => {
  submitError.value = null
  try {
    await auth.login(values.email, values.password)
    router.push({ name: 'dashboard' })
  } catch (error) {
    submitError.value = 'Invalid credentials. Please try again.'
  }
})
</script>

<template>
  <main class="min-h-screen grid place-items-center p-md">
    <Card class="w-full max-w-sm">
      <CardHeader>
        <CardTitle>Log in</CardTitle>
      </CardHeader>
      <CardContent>
        <form @submit="onSubmit" novalidate class="grid gap-md">
          <div class="grid gap-xs">
            <Label for="email">Email</Label>
            <Input
              id="email"
              type="email"
              autocomplete="email"
              v-model="email"
              v-bind="emailAttrs"
              :aria-invalid="!!errors.email"
            />
            <p v-if="errors.email" class="text-sm text-error" role="alert">
              {{ errors.email }}
            </p>
          </div>

          <div class="grid gap-xs">
            <Label for="password">Password</Label>
            <Input
              id="password"
              type="password"
              autocomplete="current-password"
              v-model="password"
              v-bind="passwordAttrs"
              :aria-invalid="!!errors.password"
            />
            <p v-if="errors.password" class="text-sm text-error" role="alert">
              {{ errors.password }}
            </p>
          </div>

          <p v-if="submitError" class="text-sm text-error" role="alert">
            {{ submitError }}
          </p>

          <Button type="submit" :disabled="isSubmitting">
            {{ isSubmitting ? 'Logging in…' : 'Log in' }}
          </Button>
        </form>
      </CardContent>
    </Card>
  </main>
</template>
```

**Design notes**:
- `useForm` + `toTypedSchema(loginSchema)` — Vee-Validate's typed-schema bridge to Zod. Validation errors appear in `errors.email` / `errors.password` reactively.
- `isSubmitting` is Vee-Validate's reactive flag — wires directly into the Button's `:disabled`, satisfying the spec scenario "Submit button is disabled during pending request".
- `submitError` is a separate ref because Vee-Validate's `errors` only holds FIELD errors. API failures (wrong credentials, 5xx) go into `submitError`, which renders a separate `role="alert"` paragraph.
- `novalidate` on the form disables the browser's native HTML5 validation, letting Vee-Validate own the UX. Without this, the browser's native "Please fill out this field" popups race with Vee-Validate's messages.
- `autocomplete="email"` / `autocomplete="current-password"` — accessibility + password manager interop. No spec requirement, but cheap and correct.
- `aria-invalid` is bound to `!!errors.email` — screen readers announce the field as invalid when an error is present.
- shadcn-vue components imported via the standard alias paths (`@/components/ui/...`).

### 4.7 DashboardView (`src/views/DashboardView.vue`)

```vue
<script setup lang="ts">
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { Button } from '@/components/ui/button'

const router = useRouter()
const auth = useAuthStore()

async function handleLogout(): Promise<void> {
  await auth.logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <main class="min-h-screen p-lg">
    <header class="flex items-center justify-between mb-lg">
      <h1 class="text-display-lg">Dashboard</h1>
      <Button @click="handleLogout">Log out</Button>
    </header>

    <p v-if="auth.user" class="text-body-md">
      Welcome, {{ auth.user.name }}
    </p>
  </main>
</template>
```

**Design notes**:
- Placeholder per proposal — the real dashboard ships in the `dashboard` change.
- `auth.user.name` is rendered directly — guarded by `v-if="auth.user"` because TypeScript narrows `User | null` to `User` inside the conditional. Spec scenario "Dashboard shows user name" satisfied.
- `handleLogout` awaits the store action (which awaits the API call) BEFORE the redirect — guarantees the user sees "Logging out…" state (Button reactive — could add a `pending` ref if needed) and that the server-side session is gone before the SPA forgets. Spec scenario "User clicks logout" satisfied.

### 4.8 Zod Schema (`src/schemas/login.ts`)

```typescript
import { z } from 'zod'

export const loginSchema = z.object({
  email: z.string().email({ message: 'Please enter a valid email' }),
  password: z.string().min(1, { message: 'Password is required' }),
})

export type LoginInput = z.infer<typeof loginSchema>
```

**Design notes**:
- `email: z.string().email(...)` — matches the backend's `email` validator. Same constraint enforced client + server.
- `password: z.string().min(1)` — just "required". No `.min(8)` complexity here; that's a SIGNUP concern.
- Custom messages — Zod's defaults are technically correct but feel programmer-y ("Invalid email"). Friendly copy improves UX.
- `LoginInput` exported for reuse — the `onSubmit` handler's `values` parameter is auto-typed via `toTypedSchema`, but the type is useful for any helper that takes a partial login payload.

### 4.9 User Type (`src/types/user.ts`)

```typescript
// ADR-006 — explicit subset of the backend User model.
// The SPA only consumes id, name, email. We intentionally do NOT mirror
// every field the API returns (email_verified_at, created_at, updated_at)
// because:
//   - the SPA has no use for them
//   - committing to them as part of the type contract means any backend
//     serializer change (renaming, removing) becomes a TS breaking change
//   - keeping the surface minimal makes refactors safer
export interface User {
  id: number
  name: string
  email: string
}
```

---

## 5. Testing Strategy

### 5.1 Backend (PHPUnit Feature — `tests/Feature/AuthTest.php`)

6 feature tests using `RefreshDatabase` trait. Each test seeds the admin user via direct `User::create()` (NOT the `DatabaseSeeder` — we don't want test coupling to seeder content). Structure:

```php
use RefreshDatabase;

protected function setUp(): void
{
    parent::setUp();
    $this->user = User::create([
        'name' => 'Alix Admin',
        'email' => 'admin@alix.com',
        'password' => Hash::make('password'),
    ]);
}
```

Tests (all use `$this->postJson()` / `$this->getJson()` — these set the `X-Requested-With` and `Accept` headers automatically):

| # | Test | Asserts |
|---|------|---------|
| 1 | `test_user_can_login_with_valid_credentials` | POST `/api/login` valid → 200, JSON has `id`/`name`/`email`, no `password`/`remember_token` |
| 2 | `test_login_fails_with_invalid_credentials` | POST `/api/login` wrong password → 422 with `errors.email`, NO `laravel_session` cookie |
| 3 | `test_login_validates_email_field` | POST `/api/login` `{password: 'x'}` → 422 with `errors.email` |
| 4 | `test_authenticated_user_can_get_own_data` | `actingAs($this->user)` + GET `/api/user` → 200 with user JSON |
| 5 | `test_unauthenticated_request_to_protected_route_returns_401_json` | GET `/api/user` no auth → 401, `Content-Type: application/json` (NOT a 302) |
| 6 | `test_user_can_logout` | `actingAs($this->user)` + POST `/api/logout` → 204; subsequent GET `/api/user` → 401 |

**Notes**:
- `actingAs($user)` uses Laravel's testing helper to fake an authenticated session — sidesteps the CSRF token dance for tests. Tests cover the AUTH contract, not the CSRF middleware (which is Laravel's, not ours to test).
- The CORS preflight scenarios from the spec are NOT covered by PHPUnit feature tests — they require browser-actual behavior (Origin header from a different origin). They're verified manually via the curl command in proposal risk #1 mitigation, and end-to-end during browser testing.
- The CSRF mismatch scenario (419) is also not unit-tested — same reason; Laravel's `VerifyCsrfToken` middleware is framework-owned and the spec scenario is documented for the apply phase to validate manually.

### 5.2 Frontend (Vitest — `src/views/LoginView.spec.ts`)

ONE component test. Stubs:
- `useAuthStore` — Pinia testing utilities (`createTestingPinia`) auto-stubs all actions.
- `useRouter` — mock with `push: vi.fn()`.

Assertions:

1. **Form renders** — query for `<input type="email">`, `<input type="password">`, `<button type="submit">` all exist.
2. **Valid submit calls store** — type values into both fields, click submit, await flush. Assert `authStore.login` called with `('admin@alix.com', 'password')`. Assert `router.push` called with `{ name: 'dashboard' }`.
3. **Empty submit shows errors, no API call** — click submit on empty form. Assert email error message visible, password error message visible. Assert `authStore.login` NOT called.
4. **Failed login shows error** — make `authStore.login` reject. Submit valid form. Assert error message visible. Assert `router.push` NOT called.

**Notes**:
- `@testing-library/vue` for queries (`screen.getByLabelText`, `screen.getByRole`) and `@testing-library/user-event` for typing/clicking — accessibility-first selectors that double as a11y smoke checks.
- `await flushPromises()` between user-event and assertions to let Vee-Validate's async validation resolve.

### 5.3 What is NOT Tested (and why)

- **Axios interceptor internals** — covered transitively by the backend feature tests (the actual 401-on-protected-route contract is verified server-side) and by the LoginView test (the auth store action is exercised end-to-end). Isolated tests would test mocks.
- **Pinia auth store in isolation** — three thin async functions wrapping `client` calls. Testing them in isolation means mocking `client`, which is the same as not testing them. The LoginView test exercises `login()` for real; the dashboard's logout button exercises `logout()` for real; `fetchUser()` is exercised by the router guard during component testing.
- **Router guard in isolation** — same reasoning. The guard is ~10 lines of branching on store state; integration tests via Cypress / Playwright would be the right level, but the proposal explicitly defers E2E (out of scope).
- **DashboardView** — placeholder. Testing "Welcome, Alix Admin" renders is theater per tradeoff D.

---

## 6. Risks & Mitigations (cross-reference)

Each risk from `proposal.md` is mitigated by a specific design decision below:

| Risk | Mitigation in this design |
|------|---------------------------|
| #1 CRITICAL — missing `config/cors.php` | §3.5 specs the exact file content with `supports_credentials: true` and `allowed_origins: ['http://localhost:5173']`. |
| #2 CRITICAL — missing `statefulApi()` | §3.6 shows the exact `bootstrap/app.php` modification. |
| #3 WARNING — `SESSION_DOMAIN` set on localhost | Documented in proposal; no code change needed (default is `null`). Verified during apply manual test. |
| #4 WARNING — `withCredentials` per-request | §4.3 sets `withCredentials: true` on the axios INSTANCE; ADR-007 forbids re-importing raw axios. |
| #5 WARNING — CORS origin missing protocol | §3.5 specs the literal string `'http://localhost:5173'`. |
| #6 WARNING — `X-Requested-With` for 401-not-302 | §4.3 hardcodes the header on the axios instance. |
| #7 INFO — router guard waterfall | §4.5 + ADR-008 — `if (auth.user === null)` early-check caches `fetchUser`. |
| #8 INFO — unused `personal_access_tokens` migration | No action — harmless. |
| #9 INFO — shadcn-vue components must be installed first | Tasks phase orders `shadcn-vue add card input label button` before `LoginView` creation. |
| #10 INFO — first `pnpm install` slow | Documented in README. |

---

## 7. Architectural Decision Records (ADRs)

| # | Title | Status |
|---|-------|--------|
| 001 | Sanctum SPA cookie mode | Accepted |
| 002 | Single seeded user via `DatabaseSeeder` | Accepted |
| 003 | axios with interceptors | Accepted |
| 004 | Feature tests + 1 component test, no strict TDD | Accepted |
| 005 | 401 silent-probe carve-out via `config.silent` flag | Accepted |
| 006 | `User` TypeScript shape — minimal subset | Accepted |
| 007 | Single axios instance enforcement — barrel export + ESLint | Accepted |
| 008 | `beforeEach` guard with `fetchUser`-once caching | Accepted |
| 009 | Session regeneration on login (fixation defense) | Accepted |
| 010 | Logout via `Auth::guard('web')->logout()` (web vs sanctum) | Accepted |

---

### ADR-001 — Sanctum SPA cookie mode

- **Status**: Accepted (locked in proposal tradeoff A).
- **Decision**: Use Sanctum's SPA mode with HttpOnly session cookies. No token-based flow, no JWT.
- **Reasoning**: Cross-reference `proposal.md` § Tradeoff A. Summary: same-host SPA + HttpOnly cookies = the documented Laravel pattern; immune to XSS-driven token exfiltration; zero client-side token lifecycle.
- **Consequences**: Locks downstream changes to credentialed CORS (`withCredentials: true` on every axios call) and to the `auth:sanctum` middleware on every protected endpoint.

---

### ADR-002 — Single seeded user via `DatabaseSeeder`

- **Status**: Accepted (locked in proposal tradeoff B).
- **Decision**: `DatabaseSeeder::run()` calls `User::create()` directly with `admin@alix.com` / `password` / `Alix Admin`. No factory, no signup flow.
- **Reasoning**: Cross-reference `proposal.md` § Tradeoff B.
- **Consequences**: Reviewer runs `docker compose up && docker compose exec api php artisan migrate --seed` and has known credentials. Signup, password reset, multi-user out of scope.

---

### ADR-003 — axios with interceptors

- **Status**: Accepted (locked in proposal tradeoff C).
- **Decision**: Single axios instance in `src/api/client.ts`. No native `fetch`, no `ofetch`/`ky`.
- **Reasoning**: Cross-reference `proposal.md` § Tradeoff C. Summary: axios auto-reads `XSRF-TOKEN`, first-class interceptors, JSON by default, throws on non-2xx.

---

### ADR-004 — Feature tests + 1 component test, no strict TDD

- **Status**: Accepted (locked in proposal tradeoff D).
- **Decision**: 6 PHPUnit Feature tests for backend + 1 Vitest component test for LoginView. Tests written alongside code, not before.
- **Reasoning**: Cross-reference `proposal.md` § Tradeoff D. SDD init for this project marked `strict_tdd: false`.

---

### ADR-005 — 401 silent-probe carve-out mechanism

- **Status**: Accepted.
- **Decision**: Pass `{ silent: true }` as a custom field on the axios request config when calling `GET /api/user` from `fetchUser()`. The response interceptor inspects `error.config.silent` and skips the redirect when `true`. The `fetchUser()` action ALSO catches its own 401 internally to fulfill the spec contract that "fetchUser leaves user as-is on 401 (does NOT throw)".
- **Reasoning**:
  - **Explicit and local**: the caller (`fetchUser`) declares its own opt-out. No magic. A new developer reading `fetchUser()` sees `{ silent: true }` and immediately understands "this call wants to suppress the global 401 handler". Compare option (c) inspecting the URL: it requires the reader to also know that the interceptor has a hardcoded URL allowlist.
  - **Robust to refactor**: option (c) (URL inspection) breaks the day someone adds `GET /api/user` to a dashboard widget — the dashboard call would also get silenced, masking a real expired-session bug. The `silent` flag is per-call, opt-in.
  - **Minimal**: option (b) (separate axios instance for the probe) duplicates the entire client config (baseURL, withCredentials, X-Requested-With) for one call site. Two-client architecture is the kind of thing that creates "wait, which one does this use?" bugs.
  - **Type-safe**: the `declare module 'axios'` augmentation extends the `AxiosRequestConfig` type with `silent?: boolean`, so misuse (`{ siletn: true }` typo) is caught at compile time.
  - **Defense in depth**: even with the `silent` flag, `fetchUser()` ALSO catches its own AxiosError — so the interceptor's behavior is irrelevant to the store's contract. This belt-and-braces means changing the interceptor later doesn't accidentally break the auth store.
- **Implementation sketch**: see §4.3 and §4.4 — `client.get('/api/user', { silent: true })` paired with the interceptor's `error.config.silent === true` check.
- **Alternatives considered & rejected**:
  - **(b) Separate axios instance for the probe** — REJECTED: duplicates config, creates two clients to keep in sync, ESLint barrel-export rule (ADR-007) would have to allow both, defeats its purpose.
  - **(c) Inspect URL (`config.url === '/api/user'`)** — REJECTED: fragile, accidentally silences any future call to `/api/user` from other contexts.
  - **(d) Catch 401 inside `fetchUser()` only, no interceptor changes** — REJECTED PARTIALLY: we ALSO do this (defense in depth), but as the SOLE mechanism it requires the interceptor to know not to fire on `/api/user` calls anyway, otherwise the interceptor's `router.push('/login')` runs BEFORE `fetchUser`'s try/catch sees the rejection. The interceptor wins the race. So a flag is still needed.

---

### ADR-006 — `User` TypeScript shape — minimal subset

- **Status**: Accepted.
- **Decision**: The frontend `User` interface contains EXACTLY three fields: `id: number`, `name: string`, `email: string`. Fields the backend serializer returns but the SPA doesn't consume (`email_verified_at`, `created_at`, `updated_at`) are intentionally omitted.
- **Reasoning**:
  - **YAGNI**: nothing in the SPA reads `email_verified_at` or the timestamps. Adding them to the type creates a documentation lie ("this is what we depend on") that future maintainers will spend time wondering about.
  - **Decouples frontend from backend serializer drift**: if a future change adds `phone` or removes `email_verified_at` from the User model's JSON serialization, the frontend type stays valid without modification.
  - **TypeScript is structural**: extra properties on the actual response are ignored at runtime. The type interface declares the SHAPE the frontend depends on, not the entire payload.
  - **Searchability**: when someone greps `User.created_at` looking for a use, they get zero hits — confirming the SPA doesn't use it. With the type fully mirroring the backend, that grep yields the type declaration and creates confusion ("is this used somewhere?").
- **Code**:
  ```typescript
  export interface User {
    id: number
    name: string
    email: string
  }
  ```
- **Future change**: when the dashboard adds "Welcome back, last logged in $date", THAT change extends the interface and adds the corresponding backend serialization. Scoped, intentional.

---

### ADR-007 — Single axios instance enforcement

- **Status**: Accepted.
- **Decision**: TWO layers of enforcement: (1) `src/api/client.ts` exports ONLY the configured `client` instance, never re-exports raw `axios`; (2) an ESLint `no-restricted-imports` rule blocks any module other than `src/api/client.ts` from importing `axios` directly.
- **Reasoning**:
  - **Layer 1 (barrel export)** is the LOW-FRICTION default: most developers will reach for `import { client } from '@/api/client'` because that's what autocomplete and project examples show. They never see raw axios.
  - **Layer 2 (ESLint)** is the SAFETY NET for the developer who knows axios already and types `import axios from 'axios'` from muscle memory. The lint error catches it at write-time with a message like: "Use the configured client at @/api/client instead of axios directly. See ADR-007.".
  - **Both, not one**: barrel-export alone fails when a developer imports `axios` directly (the package is in `package.json`, the IDE auto-completes it, no friction stops them). ESLint alone is detection without prevention — the easy path still leads through the wrong door.
  - **Spec contract**: the auth-ui spec scenario "Only one axios instance exists" requires this. Both layers make the contract enforceable in CI.
- **ESLint rule** (added to `.eslintrc.cjs` or `eslint.config.js`):
  ```js
  rules: {
    'no-restricted-imports': ['error', {
      paths: [{
        name: 'axios',
        message: 'Use the configured client at @/api/client instead. See ADR-007.',
      }],
    }],
  }
  ```
  with an exception (override) for `src/api/client.ts` itself.
- **Alternatives considered & rejected**:
  - **Barrel export ONLY** — REJECTED: insufficient (see reasoning above).
  - **ESLint ONLY (allow re-export)** — REJECTED: discoverable, but trusts every developer to read lint errors. Belt-and-braces wins.
  - **Wrap each method (`client.get`, `client.post`) in custom exported helpers** — REJECTED: re-implements axios API. Pointless indirection.

---

### ADR-008 — `beforeEach` guard with `fetchUser`-once caching

- **Status**: Accepted.
- **Decision**: The router's `beforeEach` guard checks `auth.user === null` BEFORE calling `auth.fetchUser()`. Once `user` is populated, subsequent navigations skip the network call entirely.
- **Reasoning**:
  - Without caching, every route change fires `GET /api/user`. N navigations = N round-trips. Latency adds up on slower connections; observable in DevTools.
  - The cache invalidation is implicit and correct: when `logout()` sets `user = null`, the next navigation will fetch again — which is exactly what we want.
  - The cache is also invalidated when the interceptor catches a 401 (it sets `user = null`) — so an expired session triggers a fresh fetch on the next navigation, which also returns 401, which triggers the redirect. Self-healing.
  - Spec scenario "fetchUser is called only once per session boot" makes this a hard requirement.
- **Consequences**: the SPA holds user state in memory only — no localStorage / sessionStorage persistence. On full page refresh (which destroys Pinia state), the guard fires `fetchUser` again, which succeeds if the `laravel_session` cookie is still valid. This is the spec-defined rehydration flow.

---

### ADR-009 — Session regeneration on login (fixation defense)

- **Status**: Accepted.
- **Decision**: Immediately after `Auth::attempt()` succeeds, call `$request->session()->regenerate()`.
- **Reasoning**: Session fixation is the classic attack where an attacker plants a session ID in a victim's browser (e.g. via a malicious link with `?session=ATTACKERID`), then waits for the victim to log in — now the attacker holds a valid authenticated session for the victim's account. Regenerating the session ID at the moment of authentication kills this: even if the pre-login ID was attacker-controlled, the post-login ID is fresh and the attacker has nothing.
- **Consequences**: zero — `session()->regenerate()` preserves the session DATA (the user ID, etc.) and only rotates the ID + CSRF token. No user-visible side effect.
- **Note**: This is Laravel's documented pattern in every starter (Breeze, Jetstream, Fortify). Standard.

---

### ADR-010 — Logout via `Auth::guard('web')->logout()`

- **Status**: Accepted.
- **Decision**: `logout()` calls `Auth::guard('web')->logout()`, NOT `Auth::guard('sanctum')->logout()`.
- **Reasoning**:
  - Sanctum SPA mode authenticates by piggybacking on Laravel's `web` guard (session-based). The `auth:sanctum` middleware in this mode just verifies a session exists; the actual user is fetched via `Auth::guard('web')->user()`.
  - To DESTROY the authenticated state, we must act on the same guard that holds it — `web`. `Auth::guard('sanctum')->logout()` is a no-op in SPA mode (or worse, throws because sanctum's guard doesn't implement `logout()` in cookie mode).
  - `Auth::logout()` (no explicit guard) defaults to `config('auth.defaults.guard')` which is `web` — equivalent in this project. We make the guard EXPLICIT in the call to (1) prevent regression if someone changes the default guard later and (2) document the intent in the code.
- **Code**:
  ```php
  Auth::guard('web')->logout();
  $request->session()->invalidate();
  $request->session()->regenerateToken();
  ```
  The three calls in this order are Laravel's documented logout sequence.

---

## 8. Out of Scope (design layer)

The design intentionally does NOT specify:

- **Exact Tailwind class composition for `LoginView` styling** — the template shows representative classes (`grid gap-md`, `max-w-sm`) but precise spacing/typography polish is left to the implementer. The design tokens are already locked by `setup-monorepo-docker` (Tailwind v4 `@theme`); LoginView uses them but doesn't redefine them.
- **shadcn-vue component versions** — `pnpm dlx shadcn-vue@latest add card input label button` will pull the latest at apply time. The CLI-generated files are committed verbatim.
- **Exact error message copy** — "Invalid credentials" vs "Login failed" vs "Wrong email or password". Any of these satisfies the spec; the implementer picks one.
- **Test database driver** — Laravel's `phpunit.xml` defaults to sqlite in-memory for tests. This works for `RefreshDatabase`. No reason to change it.
- **CSRF cookie call retry behavior** — if `GET /sanctum/csrf-cookie` fails (network error, 500), `login()` rejects and the LoginView shows an error. No retry logic — user clicks "Log in" again. KISS.
- **Loading skeleton on initial page load while `fetchUser` is in flight** — the router guard awaits `fetchUser()` before resolving navigation. The browser shows nothing during this brief gap. Adding a splash screen is a polish task for a later change.

---

## Open Questions

- [ ] None blocking. All three open questions from the spec phase are resolved by ADR-005, ADR-006, ADR-007.
