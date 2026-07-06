# Capability: ui-polish

## Cross-cutting scope note

Single-file spec because ui-polish is one coherent capability layer applied over Clients/Products/Services/Sales/Dashboard. Splitting per-store would produce 4 near-duplicate files (skeleton + empty-state + toast × 4 stores) with no structural benefit — the pattern is identical across entities. One file preserves the full picture for the reviewer.

---

## Design decisions carried from proposal (ADR summary)

| ADR | Decision |
|-----|----------|
| ADR-1 | Tailwind `animate-pulse` block for skeletons — NOT AG Grid overlay, NOT shadcn Skeleton |
| ADR-2 | Shared `EmptyState.vue` slot-based CTA — NOT per-view inline, NOT props-only |
| ADR-3 | `vue-sonner` via shadcn-vue adapter — NOT vue-toastification, NOT custom |
| ADR-4 | Toast wired inside Pinia store actions — NOT view-level, NOT axios interceptor |
| ADR-5 | `<Transition>` in `AppLayout.vue` — scoped to authenticated routes, /login excluded by design |
| ADR-6 | Per-element Tailwind utilities + 1 global CSS block for AG Grid HTML-string renderers |
| ADR-7 | Vitest for store toast wiring + EmptyState; route transitions + focus-visible + skeleton visibility are manual E2E only |

**Auth login toast**: login already shows inline field errors from the API. A redundant success toast on login would feel noisy and duplicate the router redirect signal. DECISION: no toast on login success or failure. The form's own error display is sufficient. This is explicit OUT-OF-SCOPE.

---

## Requirement: Loading skeletons in entity grids

### Scenario: clients-grid-skeleton-while-loading

- WHEN `clientStore.loading === true`
- AND `ClientsView` is mounted
- THEN `<SkeletonGrid />` (animate-pulse block rows) MUST render in place of the AG Grid
- AND the AG Grid element MUST be hidden (v-if false or equivalent — not just visually hidden)

---

### Scenario: clients-grid-hides-skeleton-after-load

- WHEN `clientStore.loading` transitions from `true` to `false`
- AND `clientStore.error` is `null`
- THEN the skeleton MUST be removed from the DOM
- AND the AG Grid MUST render with the loaded rows

---

### Scenario: clients-grid-error-replaces-skeleton

- WHEN `clientStore.loading` is `false`
- AND `clientStore.error` is a non-null string
- THEN the skeleton MUST NOT be visible
- AND the AG Grid MUST NOT be visible
- AND an error state (error banner or inline error message) MUST be visible instead
- NOTE: skeleton and error MUST never render simultaneously

---

### Scenario: products-grid-skeleton-while-loading

- WHEN `productStore.loading === true`
- AND `ProductsView` is mounted
- THEN `<SkeletonGrid />` MUST render in place of the AG Grid
- AND the AG Grid element MUST be absent from the DOM

---

### Scenario: services-grid-skeleton-while-loading

- WHEN `serviceStore.loading === true`
- AND `ServicesView` is mounted
- THEN `<SkeletonGrid />` MUST render in place of the AG Grid
- AND the AG Grid element MUST be absent from the DOM

---

### Scenario: sales-grid-skeleton-while-loading

- WHEN `salesStore.loading === true`
- AND `SalesView` is mounted
- THEN `<SkeletonGrid />` MUST render in place of the AG Grid
- AND the AG Grid element MUST be absent from the DOM

---

### Scenario: skeleton-renders-correct-row-count

- WHEN any entity grid shows the skeleton
- THEN the skeleton MUST render a fixed number of placeholder rows (5 rows is the convention — matches typical above-fold visible height)
- AND each row MUST use the Tailwind `animate-pulse` utility to indicate loading

---

## Requirement: Empty states in entity views and Dashboard

### Scenario: clients-empty-state-on-zero-rows

- WHEN `clientStore.loading === false`
- AND `clientStore.error === null`
- AND `clientStore.items` is an empty array (`[]`)
- THEN `<EmptyState />` MUST render with:
  - `title` = "No clients yet"
  - `description` = "Add your first client to get started"
  - default slot CTA = a button labeled "Create client" that opens the slide-over Sheet form
- AND the AG Grid MUST NOT be visible

---

### Scenario: clients-grid-visible-when-data-present

- WHEN `clientStore.loading === false`
- AND `clientStore.items.length > 0`
- THEN the AG Grid MUST render
- AND `<EmptyState />` MUST NOT be in the DOM

---

### Scenario: products-empty-state-on-zero-rows

- WHEN `productStore.loading === false`
- AND `productStore.error === null`
- AND `productStore.items` is `[]`
- THEN `<EmptyState />` MUST render with a "Create product" CTA that opens the product Sheet form

---

### Scenario: services-empty-state-on-zero-rows

- WHEN `serviceStore.loading === false`
- AND `serviceStore.error === null`
- AND `serviceStore.items` is `[]`
- THEN `<EmptyState />` MUST render with a "Create service" CTA that opens the service Sheet form

---

### Scenario: sales-empty-state-on-zero-rows

- WHEN `salesStore.loading === false`
- AND `salesStore.error === null`
- AND `salesStore.items` is `[]`
- THEN `<EmptyState />` MUST render with a "Create sale" CTA that opens the sale Sheet form

---

### Scenario: dashboard-empty-state-renders-from-shared-component

- WHEN `dashboardStore.loading === false`
- AND `dashboardStore.current.total_sales === 0`
- THEN the `<EmptyState />` component MUST be used (replacing or wrapping whatever inline "No sales in this period" message was used in the earlier implementation)
- AND the CTA slot MUST render a "View sales" button that navigates to `/sales`
- AND the period selector MUST remain visible above the empty state

---

### Scenario: empty-state-component-renders-slot-cta

- GIVEN `<EmptyState title="..." description="...">` is rendered with a default slot
- WHEN the slot contains a button element
- THEN the button MUST be visible and interactive within the empty-state card
- AND pressing the button MUST trigger the action bound in the parent (slot content is fully controlled by the parent — `EmptyState` is a dumb container)

---

## Requirement: Toasts on store mutations

### Scenario: client-create-success-toast

- WHEN `clientStore.create(payload)` is called
- AND the API responds with `201`
- THEN a success toast MUST fire with the message "Client created"
- AND the toast MUST use the `success` variant (green / checkmark)

---

### Scenario: client-create-failure-toast

- WHEN `clientStore.create(payload)` is called
- AND the API responds with `4xx` or `5xx`
- THEN an error toast MUST fire displaying the server error message (from the API response body or a fallback generic message)
- AND the store's `error` state MUST be set
- AND the Sheet MUST remain open (the view controls Sheet visibility based on success only)

---

### Scenario: client-update-success-toast

- WHEN `clientStore.update(id, payload)` is called
- AND the API responds with `200`
- THEN a success toast MUST fire with the message "Client updated"

---

### Scenario: client-update-failure-toast

- WHEN `clientStore.update(id, payload)` is called
- AND the API responds with `4xx` or `5xx`
- THEN an error toast MUST fire with the server error message

---

### Scenario: client-delete-success-toast

- WHEN `clientStore.remove(id)` is called
- AND the API responds with `204`
- THEN a success toast MUST fire with the message "Client deleted"

---

### Scenario: client-delete-failure-toast

- WHEN `clientStore.remove(id)` is called
- AND the API responds with `4xx` or `5xx`
- THEN an error toast MUST fire with the server error message

---

### Scenario: product-mutations-emit-toasts

- WHEN `productStore.create`, `productStore.update`, or `productStore.remove` complete
- THEN the same success/failure toast pattern as Clients applies
- AND messages MUST substitute "product" for "client" (e.g. "Product created", "Product updated", "Product deleted")

---

### Scenario: service-mutations-emit-toasts

- WHEN `serviceStore.create`, `serviceStore.update`, or `serviceStore.remove` complete
- THEN the same success/failure toast pattern applies
- AND messages MUST substitute "service" (e.g. "Service created", "Service updated", "Service deleted")

---

### Scenario: sale-create-success-toast

- WHEN `salesStore.create(payload)` is called
- AND the API responds with `201`
- THEN a success toast MUST fire with the message "Sale created"

---

### Scenario: sale-create-business-rule-violation-toast

- WHEN `salesStore.create(payload)` is called
- AND the API responds with `422` (business rule violation — e.g. 3-clients-per-day, stock insufficient)
- THEN an error toast MUST fire displaying the violation message from the API response (NOT a generic "Something went wrong")
- AND the Sheet MUST remain open
- NOTE: the `422` message is the `SaleService` violation text already localized by the backend — the frontend MUST pass it through verbatim

---

### Scenario: no-toast-on-login

- WHEN the user submits the login form
- AND authentication succeeds or fails
- THEN NO toast MUST be fired
- AND the form MUST show inline validation feedback (existing behavior) without any duplicate Sonner toast
- NOTE: The login flow lives in `LoginView` and the auth store, both explicitly outside this change's scope. This scenario exists only to document the boundary.

---

### Scenario: toast-wiring-lives-in-store-action

- GIVEN `useToast()` is called inside a Pinia store action (not in a Vue component)
- WHEN the action completes (success or failure)
- THEN the toast fires from the store action context
- AND the calling component does NOT need to handle toast logic (it only handles Sheet close / navigation)

---

## Requirement: Route transitions

### Scenario: authenticated-routes-fade-between-views

- WHEN the user navigates between any two authenticated routes (e.g. `/dashboard` → `/clients`, `/sales` → `/products`)
- THEN the current view MUST fade out and the next view MUST fade in
- AND the transition duration MUST be approximately 150ms (`transition: opacity 150ms ease-in-out`)
- AND the transition MUST use `mode="out-in"` so the outgoing view fully disappears before the incoming view appears
- (verification: manual E2E — jsdom cannot reliably fire `transitionend`)

---

### Scenario: login-to-dashboard-transition

- WHEN the user logs in and is redirected from `/login` to `/dashboard`
- THEN the fade transition MUST NOT apply (the `<Transition>` is scoped to `AppLayout.vue`'s inner `<RouterView>`, which is only rendered for authenticated routes — per ADR-5)
- AND the switch from the unauthenticated shell to the authenticated shell is a full component swap, not a fade
- (verification: manual E2E)

---

### Scenario: transition-css-defined-in-app-css

- GIVEN the CSS classes `.fade-enter-active`, `.fade-leave-active`, `.fade-enter-from`, `.fade-leave-to` exist in `app.css`
- WHEN any authenticated route transition occurs
- THEN those classes MUST govern the animation (opacity 0 → 1 / 1 → 0, 150ms)
- (verification: manual E2E)

---

## Requirement: Focus-visible

### Scenario: hamburger-toggle-focus-ring

- WHEN the user tabs to the hamburger menu toggle button in `AppShell`/`AppLayout`
- THEN a visible focus ring MUST appear around the button
- AND the ring MUST use the `focus-visible:ring-2 focus-visible:ring-primary` Tailwind utilities (or equivalent design token)
- (verification: manual E2E + spot check)

---

### Scenario: sidebar-nav-links-focus-ring

- WHEN the user tabs through sidebar navigation links in `AppSidebar`
- THEN each focused link MUST display a visible focus ring
- AND the ring MUST be distinct from the active/hover state
- (verification: manual E2E + spot check)

---

### Scenario: error-banner-retry-button-focus-ring

- WHEN the user tabs to the "Retry" button in the Dashboard error banner
- THEN a visible focus ring MUST appear
- (verification: manual E2E + spot check)

---

### Scenario: form-inputs-focus-ring

- WHEN the user tabs to any form input inside a slide-over Sheet (text fields, selects, date inputs)
- THEN a visible focus ring MUST be visible on the focused input
- (verification: manual E2E + spot check)

---

### Scenario: ag-grid-html-renderer-buttons-focus-ring

- WHEN the user tabs to or clicks an edit or delete button rendered as an HTML string inside an AG Grid cell (`<button class="edit-btn">`, `<button class="delete-btn">`)
- THEN a visible focus ring MUST appear on the focused button
- AND this ring MUST be defined in the global `app.css` CSS block (e.g. `.edit-btn:focus-visible`, `.delete-btn:focus-visible`) because AG Grid HTML-string renderers bypass the Vue template compiler and cannot receive Tailwind utility classes at authoring time
- (verification: manual E2E + spot check)

---

### Scenario: shadcn-buttons-already-have-focus-ring

- GIVEN `Button.vue` from shadcn-vue already includes `focus-visible:ring-2 focus-visible:ring-primary` in its class string
- WHEN the user tabs to any shadcn Button in the UI (entity action buttons, form submit, period selector)
- THEN the focus ring MUST render without any additional Tailwind class additions in this change
- NOTE: this scenario documents the BOUNDARY — shadcn Button.vue does NOT need modification. Only bare HTML elements and AG Grid renderer buttons need new classes.
- (verification: manual E2E + spot check)

---

## Constraints

- `<SkeletonGrid />` MUST be toggled with `v-if` (not `v-show`) so it is absent from the DOM when not loading — AG Grid mounts asynchronously and the two MUST NOT coexist in the DOM simultaneously.
- `<EmptyState />` MUST live under `apps/web/src/components/ui/empty-state/EmptyState.vue` — slot-based, no business logic, purely presentational.
- `useToast()` composable is a thin wrapper around `vue-sonner`'s `toast()` function and MUST be called from inside Pinia store actions (not from Vue component `<script setup>`).
- `<Toaster />` from `vue-sonner` MUST be mounted once in `App.vue` at the root level so toasts render above all layouts.
- The `<Transition name="fade" mode="out-in">` MUST wrap the `<RouterView />` inside `AppLayout.vue` only — NOT inside `App.vue` (which also renders a `<RouterView>` for /login; wrapping that one would apply the fade to the login route).
- Focus-visible styles on AG Grid HTML-string renderers MUST use the `:focus-visible` pseudo-class in `app.css`, NOT `:focus`, to avoid showing rings on mouse click.
- Dashboard empty state MUST use the shared `<EmptyState />` component — it MUST NOT retain a bespoke inline implementation.
- All Vitest-testable scenarios (store toast wiring, EmptyState rendering) MUST have colocated `*.spec.ts` files. Manual E2E scenarios are explicitly excluded from automated coverage per ADR-7.
