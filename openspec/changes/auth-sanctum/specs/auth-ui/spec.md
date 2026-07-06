# Auth UI Specification

## Purpose

Defines the observable user-facing contract for SPA authentication: login view, router guards, axios client behavior, and Pinia auth store interface.
Covers: form rendering, validation, submit flow, route protection, post-login redirect, session rehydration on refresh, logout behavior, and 401 handling.
Does NOT prescribe internal component structure, store implementation details, or styling beyond what is user-observable.

## Requirements

### Requirement: Login View Renders Form

The `/login` route MUST render a login form with email + password fields and a submit button using shadcn-vue components.

#### Scenario: Visiting /login as guest

- **GIVEN** the user is not authenticated
- **WHEN** the user navigates to `http://localhost:5173/login`
- **THEN** the page MUST render an `<input type="email">` field with an associated `<label>` containing the text "Email"
- **AND** the page MUST render an `<input type="password">` field with an associated `<label>` containing the text "Password"
- **AND** the page MUST render a submit `<button>` with the text "Log in" or equivalent
- **AND** the form MUST be wrapped in a shadcn-vue `Card` component

---

### Requirement: Client-Side Form Validation

The login form MUST validate fields client-side using a Zod schema before submission. Empty or invalid inputs MUST display inline errors and MUST NOT trigger an API call.

#### Scenario: Submit empty form

- **GIVEN** the user is on `/login`
- **WHEN** the user clicks "Log in" without entering email or password
- **THEN** an inline validation error MUST appear under the email field
- **AND** an inline validation error MUST appear under the password field
- **AND** NO request to `/api/login` is sent

#### Scenario: Submit invalid email format

- **WHEN** the user enters `not-an-email` in the email field and a non-empty password, then clicks "Log in"
- **THEN** an inline validation error MUST appear under the email field stating the value is not a valid email
- **AND** NO request to `/api/login` is sent

#### Scenario: Submit with password field empty

- **WHEN** the user enters a valid email but leaves the password field empty, then clicks "Log in"
- **THEN** an inline validation error MUST appear under the password field
- **AND** NO request to `/api/login` is sent

---

### Requirement: Successful Login Flow

Submitting valid credentials MUST authenticate the user, populate the auth store, and navigate to `/dashboard`.

#### Scenario: Successful login

- **GIVEN** the user is on `/login` with seeded credentials available
- **WHEN** the user submits `admin@alix.com` / `password`
- **THEN** the SPA MUST first call `GET /sanctum/csrf-cookie`
- **AND** THEN call `POST /api/login` with the credentials and `withCredentials: true`
- **AND** on `200` response, the auth store's `user` state MUST be populated with the response user object
- **AND** the router MUST navigate to `/dashboard`

#### Scenario: Submit button is disabled during pending request

- **GIVEN** the user has submitted valid credentials and the request is in-flight
- **WHEN** the API has not yet responded
- **THEN** the submit button MUST be visually disabled or show a loading indicator
- **AND** re-clicking the button MUST NOT send a second request to `/api/login`

---

### Requirement: Failed Login Shows Error

A failed login attempt (wrong credentials or server error) MUST display an inline error message and MUST NOT navigate away from `/login`.

#### Scenario: Wrong password

- **GIVEN** the user is on `/login`
- **WHEN** the user submits valid format credentials but the API returns `422` or `401`
- **THEN** an error message MUST be displayed visible on the form (e.g., "Invalid credentials")
- **AND** the user MUST remain on `/login`
- **AND** the auth store's `user` state MUST remain `null`

#### Scenario: Server error (5xx)

- **GIVEN** the user is on `/login`
- **WHEN** the API returns a `500` or other server error
- **THEN** an error message MUST be displayed on the form
- **AND** the user MUST remain on `/login`
- **AND** the auth store's `user` state MUST remain `null`

---

### Requirement: Router Guard Protects Authenticated Routes

The router MUST prevent unauthenticated users from accessing routes marked as requiring authentication (default behavior).

#### Scenario: Guest navigates to protected route

- **GIVEN** the user has no `laravel_session` cookie
- **WHEN** the user navigates to `http://localhost:5173/dashboard`
- **THEN** the router MUST redirect to `/login`

#### Scenario: Guest navigates to root

- **GIVEN** the user has no `laravel_session` cookie
- **WHEN** the user navigates to `http://localhost:5173/`
- **THEN** the router MUST ultimately land the user on `/login`

#### Scenario: Authenticated user bounced from /login

- **GIVEN** the user is already authenticated
- **WHEN** the user navigates to `/login`
- **THEN** the router MUST redirect to `/dashboard`

---

### Requirement: Session Rehydration on Page Refresh

When the SPA loads (including after a page refresh), it MUST attempt to fetch the authenticated user via `GET /api/user`. If `200`, the store MUST be hydrated; if `401`, the store MUST remain `null` without showing an error.

#### Scenario: Refresh on /dashboard with valid session

- **GIVEN** the user has logged in and the browser holds the `laravel_session` cookie
- **WHEN** the user refreshes the browser on `/dashboard`
- **THEN** the SPA MUST call `GET /api/user` during the first navigation
- **AND** the auth store MUST be populated with the user object
- **AND** the user MUST remain on `/dashboard` (NOT redirected to `/login`)

#### Scenario: Refresh on /dashboard without session

- **GIVEN** the user has no `laravel_session` cookie
- **WHEN** the user refreshes the browser on `/dashboard`
- **THEN** the SPA MUST call `GET /api/user` and receive `401`
- **AND** the auth store MUST remain `null`
- **AND** the router MUST redirect to `/login`
- **AND** no visible error message MUST be shown (the 401 is expected)

#### Scenario: fetchUser is called only once per session boot

- **GIVEN** the user has loaded the SPA and is authenticated
- **WHEN** the user navigates between `/dashboard` and any other route multiple times
- **THEN** `GET /api/user` MUST NOT be called more than once per full page load (the result is cached in the store)

---

### Requirement: Logout Flow

The dashboard MUST expose a logout action that invalidates the session, clears local state, and returns the user to `/login`.

#### Scenario: User clicks logout

- **GIVEN** the user is authenticated and on `/dashboard`
- **WHEN** the user triggers the logout action
- **THEN** the SPA MUST send `POST /api/logout`
- **AND** the auth store's `user` state MUST be set to `null`
- **AND** the router MUST navigate to `/login`
- **AND** a subsequent `GET /api/user` MUST return `401`

---

### Requirement: Axios Client Configuration

The application MUST use a single axios instance configured to send credentials cross-origin and handle Laravel's expected headers.

#### Scenario: Axios sends credentials and identifying headers

- **WHEN** ANY API request is made via the application's axios instance
- **THEN** the request MUST include `withCredentials: true` (cookies sent)
- **AND** the request MUST include header `X-Requested-With: XMLHttpRequest`
- **AND** the request MUST include header `Accept: application/json`
- **AND** the axios instance MUST be configured with `baseURL: 'http://localhost:8000'`

#### Scenario: Only one axios instance exists in the application

- **GIVEN** the application source code is inspected
- **WHEN** all imports of `axios` are traced
- **THEN** `axios` (the default global instance) MUST NOT be called directly anywhere in `src/`
- **AND** all HTTP calls MUST route through the single configured instance exported from `src/api/client.ts`

---

### Requirement: 401 Interceptor Redirects to Login

The axios instance MUST intercept `401` responses and trigger a router navigation to `/login`, EXCEPT for the silent `GET /api/user` probe used by the router guard (which expects 401 for guests).

#### Scenario: 401 on authenticated endpoint redirects to login

- **GIVEN** the user is on `/dashboard` and the session has expired server-side
- **WHEN** any API call (other than the silent user probe) returns `401`
- **THEN** the auth store MUST be cleared (`user = null`)
- **AND** the router MUST navigate to `/login`

#### Scenario: 401 on silent user probe does NOT redirect

- **GIVEN** the SPA is calling `GET /api/user` as part of the initial guard check on a public route (e.g., `/login`)
- **WHEN** the response is `401`
- **THEN** the response MUST be caught silently
- **AND** the user MUST NOT be redirected (they're already on a public route)
- **AND** NO error message MUST be displayed

---

### Requirement: Auth Store Public Interface

The Pinia auth store MUST expose a composition-style interface with reactive `user` state and three async actions: `login`, `logout`, `fetchUser`.

#### Scenario: Store interface contract

- **GIVEN** any component imports `useAuthStore`
- **THEN** the store MUST expose:
  - `user: Ref<User | null>` — reactive, readable
  - `login(email: string, password: string): Promise<void>` — calls CSRF then `POST /api/login`, sets `user` on success, throws on failure
  - `logout(): Promise<void>` — calls `POST /api/logout`, sets `user` to `null`
  - `fetchUser(): Promise<void>` — calls `GET /api/user`, sets `user` on `200`, leaves `user` as-is on `401` (does NOT throw)

#### Scenario: login() throws on API failure

- **GIVEN** the auth store `login()` action is called with invalid credentials
- **WHEN** the API returns `401` or `422`
- **THEN** `login()` MUST throw (or reject the Promise) so the caller can display an error
- **AND** `user` MUST remain `null`

---

### Requirement: Dashboard Placeholder Renders Authenticated User

The `/dashboard` route MUST render a placeholder that displays the authenticated user's name and exposes a logout action.

#### Scenario: Dashboard shows user name

- **GIVEN** the user is authenticated with name `Alix Admin`
- **WHEN** the user navigates to `/dashboard`
- **THEN** the page MUST display the text `Alix Admin` (or the user's `name` field from the auth store)

#### Scenario: Dashboard exposes logout action

- **GIVEN** the user is authenticated and on `/dashboard`
- **WHEN** the page is rendered
- **THEN** a visible logout button or link MUST be present
