# App Shell Specification (Delta — sales-engine)

## Purpose

This is a delta spec against `openspec/specs/app-shell.md` established by `entity-crud`.
Only the changed requirements are listed here. All other `app-shell` requirements remain in force unchanged.

`sales-engine` ADDS Sales as the 5th sidebar nav item. `entity-crud` did NOT reserve a placeholder slot — `AppSidebar.navItems` currently has 4 entries (Dashboard, Clients, Products, Services). After this change, the sidebar MUST display Sales as a fully navigable 5th item.

## MODIFIED Requirements

### Requirement: Sidebar Navigation Items

The sidebar MUST display navigation links for all five primary app sections.

#### Scenario: All nav items are present (updated — Sales added as 5th item)

- **GIVEN** the user is authenticated and the sidebar is expanded
- **WHEN** any authenticated page is loaded
- **THEN** the sidebar MUST display the following nav items in order:
  1. Dashboard → navigates to `/dashboard`
  2. Clients → navigates to `/clients`
  3. Products → navigates to `/products`
  4. Services → navigates to `/services`
  5. Sales → navigates to `/sales`
- **AND** each item MUST have an icon visible in both expanded and collapsed states
- **AND** each item MUST have a text label visible in the expanded state only
- **AND** the "Sales" item MUST be fully interactive (a real RouterLink, not disabled)

---

#### Scenario: /sales route highlights Sales nav item

- **GIVEN** the user is on `/sales`
- **WHEN** the sidebar renders
- **THEN** the "Sales" nav item MUST have a visually distinct active state (e.g., highlighted background or bold text)
- **AND** "Dashboard", "Clients", "Products", "Services" nav items MUST NOT have the active state

---

## ADDED Requirements

### Requirement: Router Integration — Sales Route

The `/sales` route MUST be registered as a child of the `AppLayout` parent route in the Vue Router configuration.

#### Scenario: Router structure includes /sales child route

- **GIVEN** the router configuration is inspected
- **WHEN** the route for `/sales` is examined
- **THEN** it MUST be defined as a child of the route whose `component` is `AppLayout`
- **AND** the `requiresAuth` meta flag MUST be inherited or explicitly set on the `/sales` route
- **AND** the route MUST lazy-load `SalesView.vue` via `() => import('@/views/SalesView.vue')`

---

## Constraints (unchanged from entity-crud, Sales added)

- The sidebar toggle key in `localStorage` MUST remain `alix:sidebar-collapsed`.
- `AppSidebar` MUST NOT be rendered on `/login` or any public route.
- The expanded width MUST be 280px and the collapsed width MUST be 64px, per `DESIGN.md`.
- Navigating between authenticated routes (including `/sales`) MUST NOT re-mount `AppSidebar`.
- The logout action in the sidebar MUST delegate to `useAuthStore().logout()`.
- Sales is the 5th and final nav item for this MVP.
