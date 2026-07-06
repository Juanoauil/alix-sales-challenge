# Auth Session Specification

## Purpose

Defines the observable HTTP contract for cookie-based session authentication via Laravel Sanctum SPA mode.
Covers: CSRF cookie issuance, login, logout, authenticated user fetch, session lifecycle, and CORS behavior for credentialed cross-origin requests from the Vue SPA at `localhost:5173`.
Does NOT prescribe controller implementation, FormRequest validation rules' internals, or the seeded user record's fields beyond what is observable via HTTP responses.

## Requirements

### Requirement: CSRF Cookie Issuance

The API MUST expose `GET /sanctum/csrf-cookie` that issues an `XSRF-TOKEN` cookie readable by browser JavaScript.

#### Scenario: SPA fetches CSRF cookie before login

- **GIVEN** the SPA at `http://localhost:5173` has no `XSRF-TOKEN` cookie
- **WHEN** the SPA sends `GET http://localhost:8000/sanctum/csrf-cookie` with `withCredentials: true`
- **THEN** the response status MUST be `204 No Content`
- **AND** the response `Set-Cookie` header MUST include `XSRF-TOKEN=<value>; Path=/; SameSite=Lax`
- **AND** the cookie MUST NOT have the `HttpOnly` flag (JavaScript MUST be able to read it)

---

### Requirement: CORS Allows Credentialed Cross-Origin Requests

The API MUST respond to preflight `OPTIONS` requests from `http://localhost:5173` with CORS headers that permit credentialed requests.

#### Scenario: Preflight OPTIONS to /api/login

- **GIVEN** the SPA origin is `http://localhost:5173`
- **WHEN** the browser sends `OPTIONS http://localhost:8000/api/login` with headers `Origin: http://localhost:5173`, `Access-Control-Request-Method: POST`
- **THEN** the response status MUST be `204` or `200`
- **AND** the response MUST include header `Access-Control-Allow-Origin: http://localhost:5173`
- **AND** the response MUST include header `Access-Control-Allow-Credentials: true`
- **AND** the response MUST include header `Access-Control-Allow-Methods` containing `POST`

#### Scenario: CORS does NOT allow unlisted origins

- **GIVEN** the request origin is `http://evil.example.com`
- **WHEN** the browser sends `OPTIONS http://localhost:8000/api/login` with that Origin
- **THEN** the response MUST NOT include `Access-Control-Allow-Origin: http://evil.example.com`

#### Scenario: CORS applies to the CSRF cookie endpoint

- **GIVEN** the SPA origin is `http://localhost:5173`
- **WHEN** the browser sends `GET http://localhost:8000/sanctum/csrf-cookie` with `Origin: http://localhost:5173`
- **THEN** the response MUST include `Access-Control-Allow-Origin: http://localhost:5173`
- **AND** the response MUST include `Access-Control-Allow-Credentials: true`

---

### Requirement: Login with Valid Credentials

The API MUST accept `POST /api/login` with valid email + password and return the authenticated user.

#### Scenario: Successful login

- **GIVEN** a seeded user exists with email `admin@alix.com` and password `password`
- **AND** the request has a valid `X-XSRF-TOKEN` header matching the `XSRF-TOKEN` cookie
- **WHEN** the SPA sends `POST /api/login` with JSON body `{ "email": "admin@alix.com", "password": "password" }` and headers `X-Requested-With: XMLHttpRequest`, `Accept: application/json`
- **THEN** the response status MUST be `200`
- **AND** the response body MUST be JSON containing fields `id`, `name`, `email`
- **AND** the response body MUST NOT contain `password` or `remember_token` fields
- **AND** the response `Set-Cookie` MUST include a `laravel_session` cookie marked `HttpOnly` and `SameSite=Lax`

---

### Requirement: Login with Invalid Credentials

The API MUST reject `POST /api/login` with invalid credentials and return a JSON error response (not HTML).

#### Scenario: Wrong password

- **GIVEN** the seeded admin user exists
- **WHEN** the SPA sends `POST /api/login` with `{ "email": "admin@alix.com", "password": "wrong" }` + valid CSRF headers
- **THEN** the response status MUST be `422` (validation) or `401` (auth)
- **AND** the response `Content-Type` MUST be `application/json`
- **AND** the response MUST NOT set a `laravel_session` cookie

#### Scenario: Missing email field

- **WHEN** the SPA sends `POST /api/login` with `{ "password": "password" }` + valid CSRF headers
- **THEN** the response status MUST be `422`
- **AND** the response body MUST be JSON containing an `errors.email` field

#### Scenario: Invalid email format

- **WHEN** the SPA sends `POST /api/login` with `{ "email": "not-an-email", "password": "password" }` + valid CSRF headers
- **THEN** the response status MUST be `422`
- **AND** the response body MUST be JSON containing `errors.email`

#### Scenario: Missing password field

- **WHEN** the SPA sends `POST /api/login` with `{ "email": "admin@alix.com" }` + valid CSRF headers
- **THEN** the response status MUST be `422`
- **AND** the response body MUST be JSON containing an `errors.password` field

---

### Requirement: CSRF Mismatch Is Rejected

The API MUST reject `POST /api/login` when the `X-XSRF-TOKEN` header is absent or does not match the `XSRF-TOKEN` cookie. This protects against cross-site request forgery.

#### Scenario: Login without CSRF token returns 419

- **GIVEN** the SPA has a valid `XSRF-TOKEN` cookie
- **WHEN** the SPA sends `POST /api/login` without the `X-XSRF-TOKEN` header
- **THEN** the response status MUST be `419`
- **AND** the response MUST NOT set a `laravel_session` cookie

---

### Requirement: Authenticated User Fetch

The API MUST expose `GET /api/user` that returns the currently authenticated user, or `401` if no valid session.

#### Scenario: Authenticated request

- **GIVEN** the SPA has a valid `laravel_session` cookie from a successful login
- **WHEN** the SPA sends `GET /api/user` with `X-Requested-With: XMLHttpRequest`, `Accept: application/json`, and the cookie
- **THEN** the response status MUST be `200`
- **AND** the response body MUST be JSON with the authenticated user's `id`, `name`, `email`
- **AND** the response body MUST NOT contain `password` or `remember_token`

#### Scenario: Unauthenticated request returns 401 JSON, not 302 HTML

- **GIVEN** the SPA has no `laravel_session` cookie
- **WHEN** the SPA sends `GET /api/user` with `X-Requested-With: XMLHttpRequest`, `Accept: application/json`
- **THEN** the response status MUST be `401`
- **AND** the response `Content-Type` MUST be `application/json`
- **AND** the response MUST NOT be a `302` redirect to an HTML login page

---

### Requirement: Logout Invalidates Session

The API MUST expose `POST /api/logout` that invalidates the current session and prevents subsequent authenticated requests.

#### Scenario: Successful logout

- **GIVEN** the SPA has a valid `laravel_session` cookie
- **AND** the request has a valid `X-XSRF-TOKEN` header
- **WHEN** the SPA sends `POST /api/logout`
- **THEN** the response status MUST be `204` (or `200` with empty body)
- **AND** a subsequent `GET /api/user` with the same cookie MUST return `401`

#### Scenario: Logout without authentication returns 401

- **GIVEN** the SPA has no valid `laravel_session` cookie
- **WHEN** the SPA sends `POST /api/logout` with `X-Requested-With: XMLHttpRequest`, `Accept: application/json`
- **THEN** the response status MUST be `401`
- **AND** the response `Content-Type` MUST be `application/json`

---

### Requirement: Session Persistence Across Requests

The session MUST persist across multiple browser requests within its lifetime, so that the SPA can rehydrate user state on page refresh.

#### Scenario: Session survives page refresh

- **GIVEN** the user has logged in and received a `laravel_session` cookie
- **WHEN** the SPA sends `GET /api/user` 3 times in succession with the same cookie (simulating navigation + refresh)
- **THEN** every response MUST be `200` with the authenticated user

---

### Requirement: Seeded Admin User

The application database MUST contain exactly one user after `php artisan migrate:fresh --seed`: `admin@alix.com` with password `password` (bcrypt-hashed).

#### Scenario: Seeder produces deterministic admin user

- **GIVEN** a fresh database
- **WHEN** `php artisan migrate:fresh --seed` runs
- **THEN** the `users` table MUST contain exactly 1 row
- **AND** that row's `email` MUST be `admin@alix.com`
- **AND** `Hash::check('password', $user->password)` MUST return `true`
- **AND** the row's `name` MUST be `Alix Admin`

---

### Requirement: Health Endpoint Remains Open

The pre-existing `GET /api/health` endpoint MUST remain accessible without authentication (regression check from `setup-monorepo-docker`).

#### Scenario: Health endpoint without auth

- **WHEN** any client sends `GET /api/health` without authentication
- **THEN** the response status MUST be `200`
- **AND** the response body MUST be JSON `{ "status": "ok" }`
