# Entity-Products Specification

## Purpose

Defines the observable HTTP and UI contract for full CRUD management of Products.
Covers: REST endpoints, validation rules, API response shape, Pinia store interface, list view, slide-over form, and soft-delete flow.
Products are the only entity with a `stock` integer field — the authoritative count managed by admins here and decremented atomically by `sales-engine`.
Does NOT prescribe controller internals or `sales-engine` stock-decrement behavior.

## Requirements

### Requirement: Product List Endpoint

The API MUST expose `GET /api/products` behind `auth:sanctum` and return a paginated JSON array of products.

#### Scenario: Authenticated list request

- **GIVEN** 10 products exist in the database
- **WHEN** an authenticated request sends `GET /api/products`
- **THEN** the response status MUST be `200`
- **AND** the response body MUST be a JSON object with a `data` array (up to 200 records)
- **AND** each record MUST include: `id`, `name`, `description`, `price`, `stock`, `created_at`, `updated_at`
- **AND** `price` MUST be a decimal string formatted to 2 decimal places (e.g., `"9.99"`)

#### Scenario: Unauthenticated request returns 401

- **GIVEN** no valid session cookie is present
- **WHEN** `GET /api/products` is called
- **THEN** the response status MUST be `401` with a JSON body

---

### Requirement: Product Create Endpoint

The API MUST accept `POST /api/products` with valid payload and return the created product with status `201`.

#### Scenario: Successful create with all fields

- **GIVEN** an authenticated request with `{ "name": "Widget A", "price": "19.99", "stock": 50 }`
- **WHEN** the SPA sends `POST /api/products`
- **THEN** the response status MUST be `201`
- **AND** the response body MUST include `id`, `name`, `price`, `stock`
- **AND** `stock` MUST be `50` and `price` MUST be `"19.99"`

#### Scenario: Create with missing name returns 422

- **WHEN** the SPA sends `POST /api/products` without `name`
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include `errors.name`

#### Scenario: Create with negative price returns 422

- **WHEN** the SPA sends `POST /api/products` with `{ "name": "Widget", "price": -1, "stock": 0 }`
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include `errors.price`

#### Scenario: Create with negative stock returns 422

- **WHEN** the SPA sends `POST /api/products` with `{ "name": "Widget", "price": "5.00", "stock": -1 }`
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include `errors.stock`

#### Scenario: Create with stock = 0 succeeds

- **WHEN** the SPA sends `POST /api/products` with `{ "name": "Out-of-stock Item", "price": "5.00", "stock": 0 }`
- **THEN** the response status MUST be `201`
- **AND** the created record MUST have `stock = 0`

---

### Requirement: Product Show Endpoint

The API MUST expose `GET /api/products/{id}` to return a single product.

#### Scenario: Show existing product

- **GIVEN** a product with `id = 1` exists
- **WHEN** an authenticated request sends `GET /api/products/1`
- **THEN** the response status MUST be `200`
- **AND** the response body MUST include `id`, `name`, `description`, `price`, `stock`

#### Scenario: Show non-existent product returns 404

- **WHEN** an authenticated request sends `GET /api/products/9999`
- **THEN** the response status MUST be `404`

---

### Requirement: Product Update Endpoint

The API MUST accept `PATCH /api/products/{id}` with a partial payload and return the updated resource.

#### Scenario: Stock-only update

- **GIVEN** a product with `id = 1` and `stock = 10`
- **WHEN** an authenticated request sends `PATCH /api/products/1` with `{ "stock": 99 }`
- **THEN** the response status MUST be `200`
- **AND** the response body MUST reflect `stock = 99`
- **AND** `name` and `price` MUST remain unchanged

#### Scenario: Update with non-integer stock returns 422

- **WHEN** an authenticated request sends `PATCH /api/products/1` with `{ "stock": "lots" }`
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include `errors.stock`

---

### Requirement: Product Soft-Delete Endpoint

The API MUST expose `DELETE /api/products/{id}` that sets `deleted_at` without removing the row.

#### Scenario: Successful soft-delete

- **GIVEN** a product with `id = 1` and `deleted_at = null`
- **WHEN** an authenticated request sends `DELETE /api/products/1`
- **THEN** the response status MUST be `204`
- **AND** a subsequent `GET /api/products` MUST NOT include product `id = 1`
- **AND** the database row MUST still exist with `deleted_at` set

#### Scenario: Services referencing the soft-deleted product remain valid

- **GIVEN** a service has `required_product_id = 1` and product `id = 1` is soft-deleted
- **WHEN** `GET /api/services` is called
- **THEN** the service MUST still appear in the list
- **AND** `required_product` on that service MUST be `null` (soft-deleted product excluded from eager-load)

---

### Requirement: Products List View

The `/products` route MUST render an AG Grid table with product data and toolbar actions.

#### Scenario: View renders grid

- **GIVEN** the user is authenticated and navigates to `/products`
- **WHEN** the view mounts
- **THEN** the page MUST display an AG Grid with columns: Name, Price, Stock, and Actions
- **AND** the grid MUST display all non-deleted products
- **AND** native column sorting and filtering MUST be enabled on all data columns

#### Scenario: "New Product" opens Sheet

- **GIVEN** the user is on `/products`
- **WHEN** the user clicks "New Product"
- **THEN** a slide-over Sheet MUST open with an empty form containing fields: Name, Description, Price, Stock

#### Scenario: Row edit action opens pre-filled Sheet

- **GIVEN** the grid has a product row
- **WHEN** the user clicks the row's edit action
- **THEN** the Sheet MUST open with all existing product values pre-filled

---

### Requirement: Product Form Validation (UI)

The product form MUST validate inputs client-side using the Zod schema before submission.

#### Scenario: Negative price blocked client-side

- **GIVEN** the Sheet is open in create mode
- **WHEN** the user enters `-5` in the Price field and submits
- **THEN** an inline error MUST appear under the Price field
- **AND** NO request to `POST /api/products` is sent

#### Scenario: Successful create closes Sheet and refreshes grid

- **GIVEN** the user fills in Name "Widget A", Price "19.99", Stock "50" and submits
- **WHEN** the API returns `201`
- **THEN** the Sheet MUST close and the AG Grid MUST include the new product

---

### Requirement: Product Delete Confirmation (UI)

Deleting a product MUST require confirmation via a Dialog before the API call is made.

#### Scenario: Confirm delete removes row from grid

- **GIVEN** the user clicks delete on a product row and the Dialog appears
- **WHEN** the user confirms
- **THEN** the API MUST receive `DELETE /api/products/{id}`
- **AND** the Grid MUST no longer display that product after the response

---

### Requirement: Products Pinia Store Interface

`useProductsStore` MUST expose reactive state and async CRUD actions.

#### Scenario: Store interface contract

- **GIVEN** any component imports `useProductsStore`
- **THEN** the store MUST expose:
  - `items: Ref<Product[]>` — reactive list of non-deleted products
  - `loading: Ref<boolean>`
  - `error: Ref<string | null>`
  - `list(): Promise<void>`
  - `create(payload): Promise<void>`
  - `update(id, payload): Promise<void>`
  - `remove(id): Promise<void>`

## Constraints

- `price` MUST be stored as `decimal(10,2)` and serialized as a string in the API response.
- `stock` MUST be a non-negative integer; the FormRequest MUST enforce `integer|min:0`.
- Stock management by `sales-engine` (atomic decrement) is out of scope for this capability.
- Soft-deleted Products MUST remain in the database; `sales-engine` references them via FK and handles the null case.
- The API response MUST NOT wrap collections in a nested `data` key.
