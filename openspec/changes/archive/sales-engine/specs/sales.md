# Sales Specification (Delta — sales-engine)

## Purpose

Defines the observable HTTP and UI contract for the Sales bounded context.
Covers: REST endpoints (`index / store / show` only — no PATCH, no DELETE), transactional business rules (daily sequence, 3-clients-per-day limit, service stock check, atomic stock decrement), response shape, snapshot resilience, Pinia store interface, AG Grid list view with server-side filtering, slide-over create form, and read-only detail dialog.
Does NOT prescribe `SaleService` internals, lock ordering, or migration DDL — only observable outcomes matter here.

## ADDED Requirements

### Requirement: Sales — Create Endpoint

The API MUST accept `POST /api/sales` with a valid authenticated payload and return the created sale resource with status `201`.

#### Scenario: create-sale-201

- **GIVEN** an authenticated request with a valid JSON body:
  ```json
  {
    "client_id": 1,
    "sale_date": "2026-06-29",
    "items": [
      { "product_id": 1, "quantity": 2 }
    ]
  }
  ```
- **WHEN** the SPA sends `POST /api/sales`
- **THEN** the response status MUST be `201`
- **AND** the response body MUST include `id`, `client_id`, `sale_date`, `daily_sequence`, `total`, and a non-empty `items` array
- **AND** a row MUST exist in `sales` with `client_id = 1` and `sale_date = "2026-06-29"`
- **AND** a row MUST exist in `sale_items` with `product_id = 1` and `quantity = 2`
- **AND** `products.stock` for product 1 MUST have decreased by `2`

---

#### Scenario: create-sale-with-services

- **GIVEN** an authenticated request with an item referencing a service (`service_id`) whose `required_product_id` is `null` and the service has available stock
- **WHEN** the SPA sends `POST /api/sales`
- **THEN** the response status MUST be `201`
- **AND** the `items` array in the response MUST contain a line with `service_id` set and `product_id` null
- **AND** `sale_items.item_name` MUST equal the service name at the time of the sale

---

#### Scenario: create-sale-multi-product

- **GIVEN** an authenticated request with two product line items for different products, each with sufficient stock
- **WHEN** the SPA sends `POST /api/sales`
- **THEN** the response status MUST be `201`
- **AND** two rows MUST exist in `sale_items` for the new sale
- **AND** stock for each product MUST have decreased by its respective quantity

---

#### Scenario: mixed-product-and-service-line-items-201

- **GIVEN** an authenticated request with one `product_id` line and one `service_id` line in `items`
- **WHEN** the SPA sends `POST /api/sales`
- **THEN** the response status MUST be `201`
- **AND** `sale_items` MUST contain exactly two rows: one with `product_id` set (and `service_id` null) and one with `service_id` set (and `product_id` null)

---

### Requirement: Sales — Create Business Rules

The `POST /api/sales` endpoint MUST enforce four transactional business rules, returning `422` with a human-readable message on any violation.

#### Scenario: missing-client-422

- **WHEN** the SPA sends `POST /api/sales` with no `client_id` field
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include `errors.client_id`
- **AND** no row MUST be inserted in `sales`

---

#### Scenario: nonexistent-client-422

- **WHEN** the SPA sends `POST /api/sales` with `client_id` set to an ID that does not exist in the `clients` table
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include `errors.client_id`

---

#### Scenario: soft-deleted-client-422

- **GIVEN** client with `id = 5` has `deleted_at` set (soft-deleted)
- **WHEN** the SPA sends `POST /api/sales` with `client_id: 5`
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include `errors.client_id`
- **AND** no row MUST be inserted in `sales`

---

#### Scenario: missing-line-items-422

- **WHEN** the SPA sends `POST /api/sales` with an empty `items` array or no `items` key
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include `errors.items`

---

#### Scenario: 3-clients-per-day-violated-422

- **GIVEN** product with `id = 2` has already been sold to 3 distinct clients on `2026-06-29` (i.e., 3 sales exist with `sale_items.product_id = 2` and `sale_date = "2026-06-29"` belonging to 3 different `client_id` values)
- **WHEN** a 4th distinct client sends `POST /api/sales` with `sale_date: "2026-06-29"` and a line item for product 2
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include a message referencing the daily client limit for that product
- **AND** no row MUST be inserted in `sales` or `sale_items`
- **AND** `products.stock` for product 2 MUST remain unchanged

---

#### Scenario: service-requires-product-stock-violation-422

- **GIVEN** a service with `id = 3` has `required_product_id = 4`
- **AND** product with `id = 4` has `stock = 0`
- **WHEN** the SPA sends `POST /api/sales` with a line item `{ "service_id": 3, "quantity": 1 }`
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include a message referencing insufficient stock for the required product
- **AND** no row MUST be inserted in `sales`

---

#### Scenario: stock-insufficient-422

- **GIVEN** product with `id = 7` has `stock = 1`
- **WHEN** the SPA sends `POST /api/sales` with a line item `{ "product_id": 7, "quantity": 5 }`
- **THEN** the response status MUST be `422`
- **AND** the response body MUST include a message referencing insufficient stock for product 7
- **AND** `products.stock` for product 7 MUST remain `1` (no partial decrement)

---

#### Scenario: atomic-rollback-on-stock-failure

- **GIVEN** a sale request with two line items: one valid product and one product whose quantity exceeds available stock
- **WHEN** the SPA sends `POST /api/sales`
- **THEN** the response status MUST be `422`
- **AND** no row MUST exist in `sales` for this attempt
- **AND** no row MUST exist in `sale_items` for this attempt
- **AND** the valid product's `stock` MUST remain unchanged (no partial decrement)

---

#### Scenario: unauthenticated-401

- **GIVEN** the request carries no valid `laravel_session` cookie
- **WHEN** the client sends `POST /api/sales` with any body
- **THEN** the response status MUST be `401`
- **AND** no row MUST be inserted in `sales`

---

### Requirement: Sales — Daily Sequence Assignment

Every sale MUST receive a `daily_sequence` value that is a per-(client, sale_date) monotonically incrementing integer starting at `1`.

#### Scenario: daily-sequence-assigned-1-on-first-sale

- **GIVEN** no sales exist for client `id = 1` on `2026-06-29`
- **WHEN** `POST /api/sales` succeeds for client 1 on `2026-06-29`
- **THEN** the response body MUST include `"daily_sequence": 1`
- **AND** the `sales` row MUST have `daily_sequence = 1`

---

#### Scenario: daily-sequence-assigned-2-on-second-same-client-same-day

- **GIVEN** one sale already exists for client `id = 1` on `2026-06-29` with `daily_sequence = 1`
- **WHEN** `POST /api/sales` succeeds again for client 1 on `2026-06-29`
- **THEN** the response body MUST include `"daily_sequence": 2`
- **AND** the second `sales` row MUST have `daily_sequence = 2`

---

#### Scenario: daily-sequence-resets-per-day

- **GIVEN** client `id = 1` has sales on `2026-06-29` with `daily_sequence` values 1, 2, 3
- **WHEN** `POST /api/sales` succeeds for client 1 on `2026-06-30` (the next day)
- **THEN** the response body MUST include `"daily_sequence": 1`
- **AND** the `daily_sequence` for the new row MUST be `1`, independent of prior days' counts

---

### Requirement: Sales — Snapshot Resilience

Sale line items MUST capture `item_name` and `unit_price` at the time of sale creation so that historical sales render correctly after the referenced entity changes or is soft-deleted.

#### Scenario: snapshot-item-name-survives-product-rename

- **GIVEN** a sale was created with a product named `"Widget A"` at `unit_price = 50.00`
- **WHEN** that product is later renamed to `"Widget B"` (via `PATCH /api/products/{id}`)
- **AND** `GET /api/sales/{sale_id}` is called
- **THEN** the response body MUST include the line item with `item_name = "Widget A"` (the name at the time of sale)
- **AND** `unit_price` MUST still be `50.00`

---

#### Scenario: snapshot-item-name-survives-product-soft-delete

- **GIVEN** a sale was created with product `id = 10` named `"Gadget X"`
- **WHEN** `DELETE /api/products/10` is called (soft-delete — sets `products.deleted_at`, the row remains)
- **AND** `GET /api/sales/{sale_id}` is called
- **THEN** the response status MUST be `200`
- **AND** the line item MUST include `item_name = "Gadget X"` from the snapshot
- **AND** `unit_price` and `line_total` MUST still be present from the snapshot
- **AND** `sale_items.product_id` MUST still equal `10` (Laravel soft-delete does NOT trigger `ON DELETE SET NULL` — the FK keeps pointing to the trashed product; this is the whole point of the snapshot pattern)
- **AND** the response MUST be renderable even though the underlying product is trashed (the snapshot is the historical record, the FK is just a reference)

---

#### Scenario: sale-survives-client-soft-delete

- **GIVEN** a sale with `id = 20` is linked to client `id = 3`
- **WHEN** `DELETE /api/clients/3` is called (soft-delete)
- **AND** `GET /api/sales/20` is called
- **THEN** the response status MUST be `200`
- **AND** the response body MUST include the client data (name, email) resolved via `withTrashed()` eager-load
- **AND** the sale record in `sales` MUST still exist with its original `client_id = 3`

---

#### Scenario: unit-price-snapshotted-at-sale-time

- **GIVEN** a sale was created with product `id = 5` at `unit_price = 99.00`
- **WHEN** product 5's price is updated to `150.00` via `PATCH /api/products/5`
- **AND** `GET /api/sales/{sale_id}` is called
- **THEN** the response body MUST include `unit_price = 99.00` for that line item (the price at sale time)

---

### Requirement: Sales — List Endpoint

The API MUST expose `GET /api/sales` behind `auth:sanctum` and return a paginated list of sales.

#### Scenario: list-sales-paginated

- **GIVEN** 30 sales exist in the database
- **WHEN** an authenticated request sends `GET /api/sales`
- **THEN** the response status MUST be `200`
- **AND** the response body MUST be a paginated JSON object with a `data` array of up to 15 records per page
- **AND** each record MUST include `id`, `client_id`, `sale_date`, `daily_sequence`, `total`

---

#### Scenario: list-sales-filtered-by-client

- **GIVEN** 10 sales exist for client `id = 2` and 20 sales exist for other clients
- **WHEN** an authenticated request sends `GET /api/sales?client_id=2`
- **THEN** the response status MUST be `200`
- **AND** every record in `data` MUST have `client_id = 2`
- **AND** sales belonging to other clients MUST NOT appear in the response

---

#### Scenario: list-sales-filtered-by-date-range

- **GIVEN** 5 sales have `sale_date` between `2026-06-01` and `2026-06-15`, and 10 sales have `sale_date` outside that range
- **WHEN** an authenticated request sends `GET /api/sales?date_from=2026-06-01&date_to=2026-06-15`
- **THEN** the response status MUST be `200`
- **AND** every record in `data` MUST have `sale_date` within the specified range
- **AND** sales outside the range MUST NOT appear

---

### Requirement: Sales — Show Endpoint

The API MUST expose `GET /api/sales/{id}` to return a single sale with its line items.

#### Scenario: show-sale-200

- **GIVEN** a sale with `id = 1` exists with two line items
- **WHEN** an authenticated request sends `GET /api/sales/1`
- **THEN** the response status MUST be `200`
- **AND** the response body MUST include `id`, `client_id`, `sale_date`, `daily_sequence`, `total`, and an `items` array
- **AND** each item in `items` MUST include `item_name`, `unit_price`, `quantity`, `subtotal`

---

#### Scenario: show-sale-404

- **WHEN** an authenticated request sends `GET /api/sales/9999`
- **THEN** the response status MUST be `404`

---

### Requirement: Sales — Immutability (Append-Only)

Sales MUST NOT expose update or delete endpoints.

#### Scenario: no-update-endpoint

- **WHEN** any client sends `PATCH /api/sales/{id}` or `PUT /api/sales/{id}`
- **THEN** the response status MUST be `405` (Method Not Allowed)
- **AND** no change MUST occur to any `sales` or `sale_items` row

---

#### Scenario: no-delete-endpoint

- **WHEN** any client sends `DELETE /api/sales/{id}`
- **THEN** the response status MUST be `405` (Method Not Allowed)
- **AND** the `sales` row MUST remain in the database

---

### Requirement: Sales — Sales View (Frontend)

The `/sales` route MUST render an AG Grid list with server-side filtering and a "New Sale" action.

#### Scenario: sales-view-renders-grid

- **GIVEN** the user is authenticated and navigates to `/sales`
- **WHEN** the view mounts
- **THEN** the page MUST display an AG Grid with columns for: Client, Sale Date, Daily Sequence, Total, and an Actions column
- **AND** the grid MUST display the paginated list of sales fetched from `GET /api/sales`

---

#### Scenario: sales-view-filter-by-client

- **GIVEN** the user is on `/sales`
- **WHEN** the user selects a client from the filter dropdown
- **THEN** the grid MUST reload with only sales belonging to that client
- **AND** the API request MUST include `client_id={selected_id}` as a query parameter

---

#### Scenario: sales-view-filter-by-date-range

- **GIVEN** the user is on `/sales`
- **WHEN** the user enters `date_from` and `date_to` values in the filter inputs
- **THEN** the grid MUST reload with only sales within that date range
- **AND** the API request MUST include `date_from` and `date_to` query parameters

---

#### Scenario: no-edit-or-delete-actions-visible

- **GIVEN** the user is on `/sales` and the grid has rows
- **WHEN** the user inspects the actions column of any row
- **THEN** there MUST be NO edit action (pencil/PATCH trigger) visible
- **AND** there MUST be NO delete action (trash/DELETE trigger) visible
- **AND** the only row action available MUST be "View Detail" (read-only)

---

### Requirement: Sales — Create Sheet (Frontend)

Clicking "New Sale" MUST open a slide-over Sheet form for creating a sale.

#### Scenario: new-sale-opens-sheet

- **GIVEN** the user is on `/sales`
- **WHEN** the user clicks the "New Sale" button
- **THEN** a slide-over Sheet MUST animate in from the right
- **AND** the Sheet MUST contain: a Client selector, a Date field (defaulting to today), and at least one line-item row (type selector, item selector, quantity input)

---

#### Scenario: sheet-line-item-autofills-unit-price

- **GIVEN** the Sheet is open and the user selects a Product in a line-item row
- **WHEN** a product is selected
- **THEN** the `unit_price` field for that row MUST be auto-filled (read-only) with the product's current price
- **AND** the row subtotal MUST update reactively as `quantity × unit_price`

---

#### Scenario: sheet-grand-total-computed

- **GIVEN** the Sheet has multiple line-item rows with quantities and unit prices
- **WHEN** any quantity changes
- **THEN** a grand total MUST update reactively as the sum of all row subtotals

---

#### Scenario: successful-create-closes-sheet-and-refreshes-grid

- **GIVEN** the user fills in client, date, and at least one valid line item and submits
- **WHEN** the API returns `201`
- **THEN** the Sheet MUST close
- **AND** the AG Grid MUST refresh and include the new sale row

---

#### Scenario: business-rule-error-shown-in-sheet

- **GIVEN** the Sheet is open and the user submits a sale that violates a business rule (e.g., stock insufficient)
- **WHEN** the API returns `422`
- **THEN** the Sheet MUST remain open
- **AND** the error message from the API MUST be displayed to the user
- **AND** no data MUST change in the grid

---

### Requirement: Sales — Detail Dialog (Frontend)

Clicking a sale row MUST open a read-only Detail Dialog showing the full sale header and line items.

#### Scenario: row-click-opens-detail-dialog

- **GIVEN** the user is on `/sales` and the grid has rows
- **WHEN** the user clicks on a row
- **THEN** a Dialog MUST open displaying the sale's: Client, Sale Date, Daily Sequence, Total, and the line items list
- **AND** each line item MUST show `item_name`, `quantity`, `unit_price`, `subtotal`
- **AND** no edit or delete actions MUST be present in the Dialog

---

### Requirement: Sales — Pinia Store Interface

`useSalesStore` MUST expose reactive state and async actions matching the read-only + create shape.

#### Scenario: store-interface-contract

- **GIVEN** any component imports `useSalesStore`
- **THEN** the store MUST expose:
  - `items: Ref<Sale[]>` — reactive list, updated after every successful `create`
  - `loading: Ref<boolean>` — true while any request is in-flight
  - `error: Ref<string | null>` — last error message or null
  - `current: Ref<Sale | null>` — last sale fetched via `fetch(id)`
  - `list(params?): Promise<void>` — fetches sales with optional filter params, populates `items`
  - `create(payload): Promise<void>` — posts to `POST /api/sales`, then calls `list()`
  - `fetch(id): Promise<void>` — fetches `GET /api/sales/{id}`, populates `current`
- **AND** the store MUST NOT expose `update` or `remove` actions (append-only contract)

---

## Constraints

- `POST /api/sales`, `GET /api/sales`, and `GET /api/sales/{id}` MUST be registered inside the existing `auth:sanctum` middleware group in `routes/api.php`.
- `PATCH`, `PUT`, and `DELETE` on `/api/sales` MUST NOT be registered — they MUST return `405`.
- `sale_items.product_id` and `sale_items.service_id` are mutually exclusive: exactly one MUST be non-null per row; the `StoreSaleRequest` is the authoritative gate.
- The `SaleResource` MUST eager-load `client` (and `items.product` / `items.service`) using `withTrashed()` so historical sales remain renderable after soft-deletes.
- `sale_items.item_name` and `sale_items.unit_price` MUST be written at sale creation time from the live entity and MUST NOT be updated thereafter.
- All four business-rule validations (daily_sequence computation, 3-clients-per-day check, service stock check, stock decrement) MUST execute inside a single `DB::transaction`.
- If any business rule fails, the entire transaction MUST roll back: no `sales` row, no `sale_items` rows, no stock decrement.
- The list endpoint MUST paginate at 15 records per page (consistent with entity-crud convention).
- Server-side filtering via `client_id`, `date_from`, `date_to` query params is the ONLY filtering mechanism — no client-side filtering of the full dataset.
