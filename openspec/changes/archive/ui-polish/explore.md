# ui-polish — Explore Phase

**Date**: 2026-06-30
**Branch**: main
**Project**: alix-sales-challenge (Vue 3 + Tailwind v4 + shadcn-vue + AG Grid + AG Charts)

---

## A. Current Pain Points (verified, not assumed)

### A1. Loading state in entity grids

All four entity views (ClientsView, ProductsView, ServicesView, SalesView) pass `:loading="store.loading"` directly to AG Grid. AG Grid Community renders its own built-in loading overlay — a pulsing spinner inside the grid chrome. This is functional but:
- Looks inconsistent with the rest of the design system (it's AG Grid's default theme, not M3/Quartz-themed)
- Gives no meaningful signal about *what* is loading — users may interpret it as "AG Grid is initializing" rather than "data is in flight"
- No skeleton rows visible — the grid area is blank except for the spinner

**Dashboard loading state**: `DashboardView.vue` line 109 renders `<div v-if="dashboardStore.loading" class="text-body-md text-on-surface-variant">Loading dashboard…</div>` — plain text. Not a skeleton, not any visual structure matching what will appear. The KPI cards and chart containers simply do not exist during loading.

### A2. Empty state in entity views

All four entity grids show NOTHING when `items` is empty and not loading. AG Grid renders an empty grid (header + empty rows area) with no messaging. There is no CTA, no illustration hint, no "Create your first client" prompt. The grids technically accept `:row-data="[]"` silently.

**Dashboard empty state**: DashboardView.vue lines 147–151 DO have an empty state: `<div v-if="dashboardStore.current.total_sales === 0" class="text-body-md text-on-surface-variant">No sales in this period — try a different range or create a sale.</div>`. It is minimal text only, renders inline alongside the KPI cards. It is NOT a shared component — it is 4 lines of inline markup.

### A3. No toast / notification system

Zero toast infrastructure exists. After `clientsStore.create()`, `update()`, `remove()` succeed, the Sheet/Dialog closes silently. No `sonner-vue`, `vue-sonner`, shadcn-vue toast, or custom toast is installed or wired. No `useToast()` composable exists anywhere. Store actions throw on error but only the form-level `setErrors()` catches them — no global feedback on success OR on non-form errors (e.g., network error during delete).

Verified: `package.json` deps list — no sonner, no vue-toastification, no vue-hot-toast, no @vueuse/core (which has useEventBus that could relay).

### A4. No route transitions

`AppLayout.vue` line 47: `<RouterView />` is bare — no `<Transition>` wrapper. `App.vue` line 4: `<RouterView />` also bare (used for Login route which is outside AppLayout). All route changes are instant cuts. No `transition-opacity`, no `fade`, nothing.

### A5. Focus-visible gaps

`Button.vue` (shadcn-vue, customized): line 37 already has `focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary` — Button is compliant.

However, the inline HTML cell renderers in all 4 grids use raw `<button>` tags (`class="edit-btn"` / `class="delete-btn"`) injected via `cellRenderer` string return — these have NO focus-visible styles at all. They are keyboard-unreachable by default because AG Grid's keyboard nav does not tab into cell-renderer buttons without extra config. These are a known a11y gap.

The hamburger toggle in `AppLayout.vue` line 29 uses inline Tailwind classes with `hover:bg-surface-container-high transition-colors` but NO `focus-visible:` class. That is a live gap.

`app.css` has NO global `*:focus-visible` rule — there is no baseline. The design system CSS is purely design tokens + typography utilities.

---

## B. Options Per Scope Item

### B1. Loading Skeletons (entity grids)

**Option A — AG Grid `loadingOverlayComponent`**: Replace the default loading overlay by passing a custom Vue component via `loadingOverlayComponent` prop. AG Grid v36 supports this. The skeleton renders inside the grid chrome — rows animate as pulse bars. Keeps the grid mounted and avoids layout shift.

- Pro: grid chrome stays; no flicker between skeleton and real rows; single prop per grid.
- Con: AG Grid's overlay slot is limited — component must be a non-SFC function or registered globally; requires AG Grid-specific API knowledge that might look over-engineered in an interview context.
- Con: `loadingOverlayComponent` in Community (v36) is confirmed available but styling it to match design tokens inside AG Grid's isolated shadow-like rendering requires extra effort.

**Option B — Conditional skeleton above/beside grid**: When `store.loading && store.items.length === 0`, render a Tailwind-animated CSS skeleton INSTEAD of the grid. When loading is false, render the grid. Uses a simple `v-if / v-else` toggle.

- Pro: completely decoupled from AG Grid internals; uses standard Tailwind `animate-pulse` (v4 built-in); zero library dependency.
- Pro: easiest to demo and defend in an interview — it's just HTML + CSS.
- Con: small layout flash when switching from skeleton to grid (grid has its own height initialization).
- Note: Tailwind v4 has `animate-pulse` built in — no `Skeleton` shadcn component is required, but installing it is an option if the skeleton needs the Card-based design.

**Option C — Install shadcn-vue Skeleton component**: `npx shadcn-vue add skeleton`. Adds `components/ui/skeleton/`. Then use it in Option B's conditional rendering.

- Pro: design-system consistent; matches other shadcn-vue components.
- Pro: `<Skeleton class="h-4 w-full" />` is arguably more readable than `<div class="animate-pulse bg-surface-container-high rounded h-4 w-full" />`.
- Con: adds a shadcn-vue component just for one animation class — overkill for what Tailwind v4 gives you natively.

**Recommended**: Option B with raw Tailwind `animate-pulse` — no new lib, defensible as "I used what the stack already provides." Install Skeleton shadcn component only if the reviewer asks "why not shadcn?". Render a fixed-row skeleton (5–6 rows of pulse bars approximating the grid columns) via `v-if` when `loading && items.length === 0`.

---

### B2. Empty States with CTA

**Option A — Shared `EmptyState.vue` component in `components/ui/`**: A single component accepting `icon?`, `title`, `description`, `actionLabel?`, `@action`. All 4 entity views + Dashboard import and use it.

- Pro: DRY, single source of truth; easy to extend; looks polished and interview-ready.
- Pro: demonstrates component design thinking — "I built a reusable primitive."
- Con: 5 call sites all pass slightly different messages + CTA labels — prop drilling is minor but adds boilerplate.
- Note: `components/ui/` is the right place per the existing structure (shadcn primitives live there; a custom primitive belongs alongside them).

**Option B — Inline per-view empty state**: 4–5 lines of markup in each view, like Dashboard already does.

- Pro: zero abstraction, zero shared state risk, fast to implement.
- Con: 4 entity views × ~5 lines = 20 lines of identical markup. Classic Don't-Repeat-Yourself violation. In an interview this is a red flag.

**Option C — Slot pattern on an `EmptyOverlay` component**: A wrapping component with a slot for CTA customization.

- Pro: maximum flexibility.
- Con: over-engineered for 4 static use cases — slot + fallback is complexity nobody asked for.

**Recommended**: Option A — shared `EmptyState.vue` in `components/ui/`. Dashboard already has an inline pattern (the `total_sales === 0` text). For the propose phase, decide whether to REPLACE that inline pattern with the shared component (recommended for consistency) or leave it (it renders alongside charts, not as a standalone state). The shared component is the only defensible choice in an interview where you must demonstrate architecture sense.

---

### B3. Toast Composable `useToast()`

No toast infrastructure exists. Must install something.

**Option A — `vue-sonner`**: NPM package `vue-sonner` (wrapper around Sonner for Vue 3). Provides `<Toaster>` component + `toast()` function. 1.5KB gzip. shadcn-vue's official Sonner adapter is built on top of this.

- Pro: simplest possible API — `toast.success('Client created')` anywhere in a store.
- Pro: Sonner is the de facto standard in the shadcn ecosystem; if the reviewer uses Next.js they'll recognize it.
- Con: adds a new dependency; not already in package.json.

**Option B — `shadcn-vue add sonner`**: Installs shadcn-vue's Sonner adapter (wraps `vue-sonner` under the hood). Adds `components/ui/sonner/`. Follows the existing shadcn-vue pattern for all other components.

- Pro: consistent with how the project installs shadcn-vue components; reviewer sees "Sonner via shadcn-vue" which is the canonical approach.
- Pro: auto-theming via `theme` prop on `<Toaster>`.
- Con: still pulls in `vue-sonner` as the underlying dep — same footprint, more ceremony.

**Option C — Custom `useToast()` with `<TransitionGroup>`**: Pure Vue 3 composable: a `ref<Toast[]>`, `push(toast)`, `remove(id)`, Teleport to `<body>`, Tailwind transition classes.

- Pro: zero deps; demonstrates Vue 3 knowledge.
- Con: building a notification system from scratch for a takehome challenge reads as wasted effort — 150+ lines vs 3 lines with Sonner. An interviewer may penalize "not using available tools."

**Recommended**: Option B — `shadcn-vue add sonner`. WHY: the project already uses shadcn-vue for every other component (button, sheet, dialog, card, badge, tooltip, separator, form, input, label, select). Installing Sonner via the same mechanism is the ONLY choice that is architecturally consistent. Wrapping with a thin `useToast()` composable in `stores/` or `composables/` allows stores to `import { toast }` directly without coupling views to notification logic.

Wire pattern: after `create/update/remove` in each store action succeeds, call `toast.success('...')`. On catch, call `toast.error('...')`. This makes the store the single source of notification truth, not the view.

---

### B4. Route Transitions

**Option A — `<Transition>` wrapper around `<RouterView>` in AppLayout with `transition-opacity` (Tailwind v4)**:

```html
<Transition name="fade" mode="out-in">
  <RouterView :key="$route.path" />
</Transition>
```

CSS in `app.css`:
```css
.fade-enter-active, .fade-leave-active { transition: opacity 150ms ease; }
.fade-enter-from, .fade-leave-to { opacity: 0; }
```

- Pro: 5 lines total; standard Vue 3 pattern; no extra library; `mode="out-in"` prevents overlap.
- Con: `key="$route.path"` forces full component remount on every navigation — AG Grid reinitializes. Must benchmark that this doesn't create a jank on grid views. (Mitigation: the grid already remounts on navigation because it's inside `<RouterView>`. The transition just adds 150ms opacity fade — the remount behavior is unchanged.)

**Option B — CSS-only `transition-opacity` without `<Transition>`**: Add `view-transition-name` CSS on `<main>` and use the View Transitions API.

- Pro: native browser API, zero JS.
- Con: browser support is ~90% but polyfill needed for Firefox ESR; interaction with Vue Router requires `router.onAfterEach` hook or the `@vueuse/router` adapter. Over-engineered for a fade.

**Option C — No transition**: Status quo. Instant cut between routes.

- Pro: zero complexity.
- Con: perceptually "raw" — every navigation is a snap. For a UI polish phase this is a miss.

**Recommended**: Option A — `<Transition name="fade" mode="out-in">` in `AppLayout.vue`. Also wrap `<RouterView>` in `App.vue` (Login transition). Duration 150ms — fast enough to not feel slow, perceptible enough to feel smooth. `mode="out-in"` is mandatory to prevent double-render overlap. Login route uses `App.vue`'s RouterView — needs its own wrapper there.

---

### B5. Focus-Visible Cleanup

**Option A — Tailwind v4 `focus-visible:` utility audit per interactive element**:

Identified gaps:
1. Hamburger toggle button in `AppLayout.vue` — add `focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary`
2. Error banner "Retry" raw `<button>` in all 4 entity views — add same ring classes
3. Sidebar nav links in `AppSidebar.vue` — needs verification
4. AG Grid cell renderer buttons (`edit-btn`, `delete-btn`) — these are injected as HTML strings, cannot receive Tailwind classes directly. Must use a global CSS selector in `app.css` targeting `.edit-btn:focus-visible, .delete-btn:focus-visible` with a `outline` or `box-shadow` ring. This is the only exception to the Tailwind utility approach.

- Pro: surgical, no new library, directly targets the identified gaps.
- Con: requires reading AppSidebar.vue first to confirm nav link focus styles (NOT read in this explore phase — deferred to propose).

**Option B — Global `*:focus-visible` baseline in `app.css`**: Add a catch-all:

```css
*:focus-visible {
  outline: 2px solid var(--color-primary);
  outline-offset: 2px;
}
```

- Pro: zero per-element work; catches everything including future components.
- Con: fights shadcn-vue components that already use `focus-visible:outline-none` (Button, Input, etc.) — the specificity battle is unpredictable in Tailwind v4 `@layer` context. Can produce double rings.

**Recommended**: Option A — per-element Tailwind utilities for HTML-authored elements + one targeted CSS block in `app.css` for the AG Grid inline HTML renderer buttons (which cannot receive Tailwind classes). The Button component is ALREADY compliant — no change needed there.

---

## C. Recommended Approach Summary

| Item | Recommendation | Key WHY |
|------|----------------|---------|
| Loading skeletons | Tailwind `animate-pulse` conditional `v-if` skeleton rows | No new dep; Tailwind v4 built-in; defensible for interview |
| Empty states | Shared `EmptyState.vue` in `components/ui/` with `title`, `description`, `actionLabel?`, `@action` | DRY; demonstrates component architecture thinking; Dashboard inline pattern refactored to use it |
| Toast | `shadcn-vue add sonner` + thin `useToast()` re-export; wire into stores post-mutation | Architecturally consistent with existing shadcn-vue usage; Sonner is the canonical shadcn toast |
| Route transitions | `<Transition name="fade" mode="out-in">` on `<RouterView>` in AppLayout + App.vue | Standard Vue 3; 5 lines; `out-in` prevents overlap |
| Focus-visible | Per-element Tailwind utilities on identified gaps + 1 global CSS block for AG Grid renderer buttons | Surgical; avoids specificity fights; Button already compliant |

---

## D. Risks / Unknowns

1. **`AppSidebar.vue` focus styles NOT read** — explore phase did not read this file. Propose phase must audit sidebar nav links for `focus-visible:` compliance before declaring the a11y pass complete.

2. **AG Grid `loadingOverlayComponent` v36 API** — not explored in depth. If the reviewer specifically asks "why not a custom AG Grid loading overlay?" the answer should be "the conditional v-if approach is simpler and equally effective; the overlay API requires component registration complexity." If propose phase decides to go overlay route, verify the v36 exact prop name (`loadingOverlayComponent` vs `loadingOverlayComponentParams`).

3. **`text-headline-sm` missing from `app.css`** — multiple views use `.text-headline-sm` but this token is NOT defined in `app.css` (only `headline-lg` and `headline-md` are defined). This is a pre-existing bug, NOT introduced by ui-polish. Worth noting but out of scope to fix here unless it causes visible regressions.

4. **Login route fade** — `App.vue` is 4 lines; `<RouterView />` is the only content. Wrapping it in `<Transition>` is trivial but Login↔Dashboard transition needs to be verified visually (the two routes have completely different layouts — a fade avoids the layout clash).

5. **`vue-sonner` peer dependency version** — `shadcn-vue add sonner` may pull a specific version of `vue-sonner`. Since Tailwind v4 is installed (not v3), verify that `sonner`'s built-in styles don't conflict. If they do, the `Toaster` accepts `className` for overriding.

---

## E. Explicitly Out of Scope

The following were considered and explicitly rejected for this change. These answers are ready for interview defense:

- **Dark mode**: The design system has no dark tokens. Adding dark mode requires a complete second @theme block and every component's color choices audited. Scope is 3–5x larger than ui-polish.
- **i18n**: Single-language app by design. Adding vue-i18n would require extracting every string across 12 files. Not requested.
- **Animation library (Motion One, GSAP, etc.)**: A 150ms CSS opacity fade covers the route transition requirement. Adding an animation library for 5 lines of CSS is premature abstraction.
- **Global error boundary**: Vue 3's `app.config.errorHandler` exists but the app already has per-store `error` refs and per-view error banners. A global boundary adds complexity without removing the existing handlers. Not in scope.
- **Offline indicator**: No Service Worker, no `navigator.onLine` watcher requested. The app is a local Docker stack — connectivity is assumed.
- **Skeleton in Dashboard KPI cards**: Dashboard loading state is `loading → text → content` (no skeleton for KPI cards requested). If desired, it follows the same animate-pulse pattern — but the spec says "entity grids" only.
- **AG Grid Enterprise features**: Using Community edition deliberately (ADR-F3). No LicenseManager, no Server Side Row Model beyond what's already implemented.

---

## Artifact References

- File: `openspec/changes/ui-polish/explore.md` (this file)
- Engram: `sdd/ui-polish/explore`
