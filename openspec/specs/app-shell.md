# App Shell Specification

## Purpose

Defines the observable UI contract for the authenticated application chrome: `AppLayout` and `AppSidebar`.
Covers: layout structure, sidebar collapse behavior, `localStorage` persistence, navigation items, active route highlighting, responsive behavior, logout action, and header content.
All authenticated routes (Clients, Products, Services, Dashboard) MUST be wrapped in this layout.
Does NOT prescribe styling beyond what is user-observable (width values, collapse trigger).

## Requirements

### Requirement: AppLayout Wraps All Authenticated Routes

All routes that require authentication MUST render inside `AppLayout`, which composes `AppSidebar` + a main content area.

#### Scenario: Authenticated user navigates to /clients

- **GIVEN** the user is authenticated
- **WHEN** the user navigates to `/clients`
- **THEN** the page MUST render `AppSidebar` on the left and the `ClientsView` content in the main area
- **AND** navigating to `/products` or `/services` MUST keep `AppSidebar` mounted (no sidebar remount on route change)

#### Scenario: Unauthenticated user does not see AppLayout

- **GIVEN** the user is not authenticated
- **WHEN** the user is redirected to `/login`
- **THEN** the `/login` page MUST NOT render `AppSidebar` or the `AppLayout` chrome

---

### Requirement: Sidebar Expanded and Collapsed States

The `AppSidebar` MUST support two widths: 280px (expanded) and 64px (collapsed, icon-only).

#### Scenario: Sidebar renders expanded by default (no stored state)

- **GIVEN** no `alix:sidebar-collapsed` key exists in `localStorage`
- **WHEN** the user loads an authenticated page
- **THEN** the sidebar MUST render at 280px width
- **AND** navigation item labels MUST be visible

#### Scenario: Sidebar collapses on toggle

- **GIVEN** the sidebar is expanded (280px)
- **WHEN** the user clicks the collapse/chevron toggle button
- **THEN** the sidebar MUST animate to 64px width
- **AND** navigation item labels MUST be hidden (icon-only mode)
- **AND** icons MUST remain visible

#### Scenario: Sidebar expands on toggle from collapsed state

- **GIVEN** the sidebar is collapsed (64px)
- **WHEN** the user clicks the toggle button
- **THEN** the sidebar MUST animate to 280px width
- **AND** navigation item labels MUST reappear

---

### Requirement: Sidebar Collapse State Persisted in localStorage

The collapse state MUST survive page reloads by reading from and writing to `localStorage` under the key `alix:sidebar-collapsed`.

#### Scenario: Collapse state persists across reload

- **GIVEN** the user has collapsed the sidebar
- **WHEN** the user reloads the page
- **THEN** the sidebar MUST render in the collapsed (64px) state without animation
- **AND** `localStorage.getItem('alix:sidebar-collapsed')` MUST be `"true"`

#### Scenario: Expanded state persists across reload

- **GIVEN** the user has expanded the sidebar (or it is in the default state)
- **WHEN** the user reloads the page
- **THEN** the sidebar MUST render expanded (280px)

---

### Requirement: Sidebar Navigation Items

The sidebar MUST display navigation links for all primary app sections.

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

#### Scenario: Collapsed sidebar shows icons without labels

- **GIVEN** the sidebar is in the collapsed (64px) state
- **WHEN** any authenticated page is loaded
- **THEN** each nav item MUST display only its icon
- **AND** text labels MUST NOT be visible

---

### Requirement: Active Route Highlighted in Sidebar

The current route's nav item MUST be visually distinguished from inactive items.

#### Scenario: /clients route highlights Clients nav item

- **GIVEN** the user is on `/clients`
- **WHEN** the sidebar renders
- **THEN** the "Clients" nav item MUST have a visually distinct active state (e.g., highlighted background or bold text)
- **AND** "Dashboard", "Products", "Services", "Sales" nav items MUST NOT have the active state

#### Scenario: /sales route highlights Sales nav item

- **GIVEN** the user is on `/sales`
- **WHEN** the sidebar renders
- **THEN** the "Sales" nav item MUST have a visually distinct active state (e.g., highlighted background or bold text)
- **AND** "Dashboard", "Clients", "Products", "Services" nav items MUST NOT have the active state

#### Scenario: Navigating updates active state

- **GIVEN** the user is on `/clients` and "Clients" is highlighted
- **WHEN** the user clicks "Products"
- **THEN** "Products" MUST become active
- **AND** "Clients" MUST no longer be highlighted

---

### Requirement: Header Displays Current User and Toggle

The app header (top bar inside `AppLayout`) MUST show the authenticated user's email and a sidebar toggle button.

#### Scenario: Header shows user email

- **GIVEN** the authenticated user has email `admin@alix.com`
- **WHEN** any authenticated page is loaded
- **THEN** the header area MUST display the text `admin@alix.com`

#### Scenario: Header toggle button controls sidebar

- **GIVEN** the sidebar is expanded
- **WHEN** the user clicks the toggle button in the header
- **THEN** the sidebar MUST collapse (same behavior as the chevron toggle on the sidebar itself)

---

### Requirement: Logout from Sidebar

The sidebar MUST expose a logout action that clears the session and redirects to `/login`.

#### Scenario: Logout from sidebar

- **GIVEN** the user is authenticated and the sidebar is visible
- **WHEN** the user clicks the logout action in the sidebar
- **THEN** the SPA MUST call `POST /api/logout` via the auth store
- **AND** the auth store's `user` MUST be set to `null`
- **AND** the router MUST navigate to `/login`
- **AND** the sidebar and layout chrome MUST no longer be visible

---

### Requirement: Responsive Collapse on Mobile

On viewports narrower than 768px, the sidebar MUST auto-collapse to icon-only mode.

#### Scenario: Mobile viewport auto-collapses sidebar

- **GIVEN** the browser viewport width is less than 768px
- **WHEN** the user loads an authenticated page
- **THEN** the sidebar MUST render in the 64px collapsed state regardless of the `localStorage` value
- **AND** the user MUST still be able to manually expand it via the toggle

---

### Requirement: Router Integration for AppLayout

All authenticated routes MUST be children of an `AppLayout` parent route in the Vue Router configuration.

#### Scenario: Router structure uses AppLayout as parent

- **GIVEN** the router configuration is inspected
- **WHEN** the routes for `/dashboard`, `/clients`, `/products`, `/services`, `/sales` are examined
- **THEN** they MUST be defined as children of a route whose `component` is `AppLayout`
- **AND** the `requiresAuth` meta flag MUST be inherited or explicitly set on each child route

---

### Requirement: Router Integration — Sales Route

The `/sales` route MUST be registered as a child of the `AppLayout` parent route in the Vue Router configuration.

#### Scenario: Router structure includes /sales child route

- **GIVEN** the router configuration is inspected
- **WHEN** the route for `/sales` is examined
- **THEN** it MUST be defined as a child of the route whose `component` is `AppLayout`
- **AND** the `requiresAuth` meta flag MUST be inherited or explicitly set on the `/sales` route
- **AND** the route MUST lazy-load `SalesView.vue` via `() => import('@/views/SalesView.vue')`

## Constraints

- The sidebar toggle key in `localStorage` MUST be `alix:sidebar-collapsed` (string `"true"` / `"false"` or absent).
- `AppSidebar` MUST NOT be rendered on `/login` or any public route.
- The expanded width MUST be 280px and the collapsed width MUST be 64px, per `DESIGN.md`.
- Navigating between authenticated routes MUST NOT re-mount `AppSidebar` (it is outside `<RouterView />`).
- The logout action in the sidebar MUST delegate to `useAuthStore().logout()` — it MUST NOT call `POST /api/logout` directly.
- Sales is the 5th and final nav item for this MVP.
