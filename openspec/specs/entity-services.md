# Entity-Services Specification

## Purpose

Defines the observable HTTP and UI contract for full CRUD management of Services.
Covers: REST endpoints, validation rules, API response shape (including optional `required_product` relation), Pinia store interface, list view, slide-over form with Product dropdown, and soft-delete flow.
Services are the only entity with an optional FK (`required_product_id`) to another CRUD entity. The `ServiceResource` MUST tolerate the referenced Product being soft-deleted.
Does NOT prescribe the business rule that enforces stock when a Service is sold (that belongs to `sales-engine`).

## Requirements

### Requirement: Service List Endpoint

The API MUST expose `GET /api/services` behind `auth:sanctum`, return a paginated JSON array of services, and eager-load the `requiredProduct` relation to prevent N+1.

#### Scenario: Authenticated list — service with required product

- **GIVEN** a service `id = 1` has `required_product_id = 2` and Product `id = 2` is not soft-deleted
- **WHEN** an authenticated request sends `GET /api/services`
- **THEN** the response status MUST be `200`
- **AND** the service record MUST include `required_product: { id: 2, name: "Widget A" }`

#### Scenario: Authenticated list — service without required product

- **GIVEN** a service `id = 2` has `required_product_id = null`
- **WHEN** an authenticated request sends `GET /api/services`
- **THEN** the service record MUST include `required_product: null`

#### Scenario: List when referenced product is soft-deleted

- **GIVEN** a service has `required_product_id = 3` and Product `id = 3` has `deleted_at` set
- **WHEN** an authenticated request sends `GET /api/services`
- **THEN** the service MUST still appear in the list
- **AND** its `required_product` field MUST be `null` (trashed product excluded from eager-load)

#### Scenario: Unauthenticated request returns 401

- **GIVEN** no valid session cookie
- **WHEN** `GET /api/services` is called
- **THEN** the response status MUST be `401` with JSON body

---

### Requirement: Service Create Endpoint

The API MUST accept `POST /api/services` with valid payload and return the created service with status `201`.

#### Scenario: Create with required_product_id

- **GIVEN** product `id = 1` exists (not deleted)
- **WHEN** an authenticated request sends `POST /api/services` with `{ "name": "Premium Support", "price": "99.99", "required_product_id": 1 }`
- **THEN** the response status MUST be `201`
- **AND** the response body MUST include `required_product: { id: 1, name: "..." }`

#### Scenario: Create without required_product_id

- **WHEN** an authenticated request sends `POST /api/services` with `{ "name": "Consulting", "price": "200.00" }` (no `required_product_id`)
- **THEN** the response status MUST be `201`
- **AND** `required_product` in the response MUST be `null`

#### Scenario: Create with non-existent product FK returns 422

- **WHEN** an authenticated request sends `POST /api/services` with `{ "name": "Service X", "price": "50.00", "required_product_id": 9999 }`
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include `errors.required_product_id`

#### Scenario: Create without name returns 422

- **WHEN** the SPA sends `POST /api/services` without `name`
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include `errors.name`

#### Scenario: Create with negative price returns 422

- **WHEN** the SPA sends `POST /api/services` with `{ "name": "Service X", "price": -10 }`
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include `errors.price`

---

### Requirement: Service Show Endpoint

The API MUST expose `GET /api/services/{id}` to return a single service with its `required_product` relation.

#### Scenario: Show existing service

- **GIVEN** a service with `id = 1` exists
- **WHEN** an authenticated request sends `GET /api/services/1`
- **THEN** the response status MUST be `200`
- **AND** the response MUST include `id`, `name`, `price`, `required_product_id`, `required_product`

#### Scenario: Show non-existent service returns 404

- **WHEN** an authenticated request sends `GET /api/services/9999`
- **THEN** the response status MUST be `404`

---

### Requirement: Service Update Endpoint

The API MUST accept `PATCH /api/services/{id}` with a partial payload and return the updated resource.

#### Scenario: Update required_product_id to null (detach product)

- **GIVEN** a service has `required_product_id = 1`
- **WHEN** an authenticated request sends `PATCH /api/services/{id}` with `{ "required_product_id": null }`
- **THEN** the response status MUST be `200`
- **AND** the response MUST reflect `required_product: null`

#### Scenario: Update with soft-deleted product FK returns 422

- **GIVEN** product `id = 2` is soft-deleted
- **WHEN** an authenticated request sends `PATCH /api/services/{id}` with `{ "required_product_id": 2 }`
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include `errors.required_product_id` (soft-deleted products do not pass `exists:products,id`)

---

### Requirement: Service Soft-Delete Endpoint

The API MUST expose `DELETE /api/services/{id}` that sets `deleted_at` without removing the row.

#### Scenario: Successful soft-delete

- **GIVEN** a service with `id = 1` and `deleted_at = null`
- **WHEN** an authenticated request sends `DELETE /api/services/1`
- **THEN** the response status MUST be `204`
- **AND** a subsequent `GET /api/services` MUST NOT include service `id = 1`
- **AND** the database row MUST still exist with `deleted_at` set

#### Scenario: Delete non-existent service returns 404

- **WHEN** an authenticated request sends `DELETE /api/services/9999`
- **THEN** the response status MUST be `404`

---

### Requirement: Services List View

The `/services` route MUST render an AG Grid table with service data and a Product column that shows the product name or "—" when absent.

#### Scenario: View renders grid with product name column

- **GIVEN** the user is authenticated and navigates to `/services`
- **WHEN** the view mounts
- **THEN** the AG Grid MUST display columns: Name, Price, Required Product, Actions
- **AND** services with a `required_product` MUST show the product name in that column
- **AND** services without a `required_product` MUST show "—" in that column

#### Scenario: "New Service" opens Sheet with Product dropdown

- **GIVEN** the user is on `/services`
- **WHEN** the user clicks "New Service"
- **THEN** a slide-over Sheet MUST open with fields: Name, Description, Price, Required Product (select dropdown)
- **AND** the dropdown MUST list all non-deleted products from `useProductsStore`

#### Scenario: Row edit action opens pre-filled Sheet

- **GIVEN** the grid has a service row with `required_product_id` set
- **WHEN** the user clicks the row's edit action
- **THEN** the Sheet MUST open with all values pre-filled, including the correct product selected in the dropdown

---

### Requirement: Service Form Validation (UI)

The service form MUST validate inputs client-side using the Zod schema before submission.

#### Scenario: Submit empty name shows error

- **GIVEN** the Sheet is open in create mode
- **WHEN** the user submits without entering Name
- **THEN** an inline error MUST appear under the Name field
- **AND** NO API request is sent

#### Scenario: Product dropdown shows only active products

- **GIVEN** the Sheet is open and 10 products exist (2 are soft-deleted)
- **WHEN** the user opens the Required Product dropdown
- **THEN** only 8 non-deleted products MUST be listed

---

### Requirement: Service Delete Confirmation (UI)

Deleting a service MUST require confirmation via a Dialog.

#### Scenario: Confirmed delete removes row from grid

- **GIVEN** the user clicks delete on a service row and the Dialog appears
- **WHEN** the user confirms
- **THEN** the API MUST receive `DELETE /api/services/{id}`
- **AND** the Grid MUST no longer display that service after the response

---

### Requirement: Services Pinia Store Interface

`useServicesStore` MUST expose reactive state and async CRUD actions.

#### Scenario: Store interface contract

- **GIVEN** any component imports `useServicesStore`
- **THEN** the store MUST expose:
  - `items: Ref<Service[]>` — each `Service` MUST include `required_product: { id, name } | null`
  - `loading: Ref<boolean>`
  - `error: Ref<string | null>`
  - `list(): Promise<void>`
  - `create(payload): Promise<void>`
  - `update(id, payload): Promise<void>`
  - `remove(id): Promise<void>`

## Constraints

- `ServiceResource` MUST use `whenLoaded('requiredProduct')` and render `null` gracefully when the product is soft-deleted.
- The `exists:products,id` validation rule MUST implicitly exclude soft-deleted products (Eloquent default scope).
- The Product dropdown in the form MUST draw from `useProductsStore.items` (already fetched on the Products view or fetched on-demand).
- Soft-deleted services MUST remain in the database (FK safety for `sales-engine`).
- The API response MUST NOT wrap collections in a nested `data` key.
- `GET /api/services` MUST eager-load `requiredProduct` to avoid N+1 queries.
