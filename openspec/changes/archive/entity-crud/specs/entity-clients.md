# Entity-Clients Specification

## Purpose

Defines the observable HTTP and UI contract for full CRUD management of Clients.
Covers: REST endpoints, validation rules, API response shape, Pinia store interface, list view, slide-over form, and soft-delete flow.
Does NOT prescribe controller internals, Eloquent implementation, or component styling beyond user-observable behavior.

## Requirements

### Requirement: Client List Endpoint

The API MUST expose `GET /api/clients` behind `auth:sanctum` and return a paginated JSON array of clients.

#### Scenario: Authenticated list request

- **GIVEN** 12 clients exist in the database
- **WHEN** an authenticated request sends `GET /api/clients`
- **THEN** the response status MUST be `200`
- **AND** the response body MUST be a JSON object with a `data` array containing up to 200 records
- **AND** each record MUST include fields: `id`, `name`, `email`, `phone`, `created_at`, `updated_at`
- **AND** the response MUST NOT include a top-level `data` wrapper (bare paginator shape via `withoutWrapping()`)

#### Scenario: Unauthenticated list request returns 401

- **GIVEN** the request carries no valid `laravel_session` cookie
- **WHEN** the client sends `GET /api/clients`
- **THEN** the response status MUST be `401`
- **AND** the response MUST be JSON, NOT an HTML redirect

---

### Requirement: Client Create Endpoint

The API MUST accept `POST /api/clients` with valid payload and return the created resource with status `201`.

#### Scenario: Successful create

- **GIVEN** an authenticated request with JSON body `{ "name": "Acme Corp", "email": "acme@example.com", "phone": "+54911111111" }`
- **WHEN** the SPA sends `POST /api/clients`
- **THEN** the response status MUST be `201`
- **AND** the response body MUST include the created client with its assigned `id`
- **AND** the client MUST be persisted in the database with `deleted_at = null`

#### Scenario: Create with missing name returns 422

- **WHEN** the SPA sends `POST /api/clients` with `{ "email": "acme@example.com" }` (no `name`)
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include `errors.name`

#### Scenario: Create with invalid email returns 422

- **WHEN** the SPA sends `POST /api/clients` with `{ "name": "Acme", "email": "not-an-email" }`
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include `errors.email`

#### Scenario: Create without email succeeds (email is optional)

- **WHEN** the SPA sends `POST /api/clients` with `{ "name": "Acme Corp" }` and no `email`
- **THEN** the response status MUST be `201`
- **AND** the created record MUST have `email = null`

---

### Requirement: Client Show Endpoint

The API MUST expose `GET /api/clients/{id}` to return a single client.

#### Scenario: Show existing client

- **GIVEN** a client with `id = 1` exists
- **WHEN** an authenticated request sends `GET /api/clients/1`
- **THEN** the response status MUST be `200`
- **AND** the response body MUST include `id`, `name`, `email`, `phone`

#### Scenario: Show non-existent client returns 404

- **WHEN** an authenticated request sends `GET /api/clients/9999`
- **THEN** the response status MUST be `404`

---

### Requirement: Client Update Endpoint

The API MUST accept `PATCH /api/clients/{id}` with a partial payload and return the updated resource.

#### Scenario: Partial update (phone only)

- **GIVEN** a client with `id = 1` and `phone = null`
- **WHEN** an authenticated request sends `PATCH /api/clients/1` with `{ "phone": "+54911111111" }`
- **THEN** the response status MUST be `200`
- **AND** the response body MUST reflect `phone = "+54911111111"`
- **AND** `name` and `email` MUST remain unchanged

#### Scenario: Update unauthenticated returns 401

- **WHEN** an unauthenticated request sends `PATCH /api/clients/1` with any body
- **THEN** the response status MUST be `401`

---

### Requirement: Client Soft-Delete Endpoint

The API MUST expose `DELETE /api/clients/{id}` that sets `deleted_at` without removing the row.

#### Scenario: Successful soft-delete

- **GIVEN** a client with `id = 1` and `deleted_at = null`
- **WHEN** an authenticated request sends `DELETE /api/clients/1`
- **THEN** the response status MUST be `204` (no body)
- **AND** a subsequent `GET /api/clients` MUST NOT include client `id = 1` in the results
- **AND** the database row MUST still exist with `deleted_at` set to a non-null timestamp

#### Scenario: Delete non-existent client returns 404

- **WHEN** an authenticated request sends `DELETE /api/clients/9999`
- **THEN** the response status MUST be `404`

---

### Requirement: Clients List View

The `/clients` route MUST render an AG Grid table with client data and toolbar actions.

#### Scenario: View renders grid with seeded data

- **GIVEN** the user is authenticated and navigates to `/clients`
- **WHEN** the view mounts
- **THEN** the page MUST display an AG Grid with columns: Name, Email, Phone, and an Actions column
- **AND** the grid MUST display all non-deleted clients fetched from the store
- **AND** native column sorting and filtering MUST be enabled on all data columns

#### Scenario: "New Client" opens Sheet

- **GIVEN** the user is on `/clients`
- **WHEN** the user clicks the "New Client" button
- **THEN** a slide-over Sheet MUST slide in from the right
- **AND** the Sheet MUST contain an empty client form with fields: Name, Email, Phone

#### Scenario: Row click opens edit Sheet

- **GIVEN** the user is on `/clients` and the grid has rows
- **WHEN** the user clicks on a row's edit action
- **THEN** the Sheet MUST open in edit mode with the selected client's data pre-filled

---

### Requirement: Client Form Validation (UI)

The client form MUST validate inputs client-side using the Zod schema before submission.

#### Scenario: Submit empty name shows error

- **GIVEN** the Sheet is open in create mode
- **WHEN** the user submits the form without entering a Name
- **THEN** an inline error MUST appear under the Name field
- **AND** NO request to `POST /api/clients` is sent

#### Scenario: Successful create closes Sheet and refreshes grid

- **GIVEN** the user fills in Name with "Acme Corp" and submits
- **WHEN** the API returns `201`
- **THEN** the Sheet MUST close
- **AND** the AG Grid MUST refresh and include the new client row

---

### Requirement: Client Delete Confirmation (UI)

Deleting a client MUST require explicit confirmation via a Dialog.

#### Scenario: Delete action shows confirmation dialog

- **GIVEN** the user is on `/clients`
- **WHEN** the user clicks the delete action on a row
- **THEN** a Dialog MUST appear asking for confirmation
- **AND** the delete request MUST NOT be sent until the user confirms

#### Scenario: Confirmed delete removes row from grid

- **GIVEN** the Dialog is open and the user clicks "Confirm"
- **WHEN** the API returns `204`
- **THEN** the Dialog MUST close
- **AND** the AG Grid MUST no longer display that client row

---

### Requirement: Clients Pinia Store Interface

`useClientsStore` MUST expose reactive state and async CRUD actions.

#### Scenario: Store interface contract

- **GIVEN** any component imports `useClientsStore`
- **THEN** the store MUST expose:
  - `items: Ref<Client[]>` — reactive list, updated after every mutation
  - `loading: Ref<boolean>` — true while any request is in-flight
  - `error: Ref<string | null>` — last error message or null
  - `list(): Promise<void>` — fetches all clients, populates `items`
  - `create(payload): Promise<void>` — posts to API, then calls `list()`
  - `update(id, payload): Promise<void>` — patches to API, then calls `list()`
  - `remove(id): Promise<void>` — deletes via API, then calls `list()`

## Constraints

- All 5 endpoints MUST be registered within the existing `auth:sanctum` middleware group in `routes/api.php`.
- `DELETE` MUST soft-delete (set `deleted_at`); it MUST NOT physically remove the row.
- The API response MUST NOT wrap collections in a nested `data` key (`JsonResource::withoutWrapping()` is required).
- The store MUST re-fetch the list from the API after every mutation (no optimistic updates).
- The Zod schema is the UX-layer gate only; the FormRequest is the authoritative validation contract.
