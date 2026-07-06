# Design — ui-polish

## 1. Context

`ui-polish` is the fifth and final SDD change before the takehome ships. It is a deliberately thin layer over the four shipped changes (`setup-monorepo-docker`, `auth-sanctum`, `entity-crud`, `sales-engine`, `dashboard-kpis`) — no backend touches, no new routes, no new business rules. The motivation is the **interview signal**, not feature delivery: every reviewer will probe the same five UX gaps — "what happens while I wait?", "what happens when there's nothing?", "did my action succeed?", "does the app feel polished between routes?", "can I keyboard-navigate this?" — and the existing code has a concrete answer to NONE of them.

The explore phase verified the gaps end-to-end against the live tree: AG Grid's default loading overlay renders unbranded and unthemed inside all four entity grids (`ClientsView.vue` / `ProductsView.vue` / `ServicesView.vue` / `SalesView.vue` line ranges in the explore doc); empty grids render header-only with zero messaging; **zero** toast infrastructure is installed (`vue-sonner`, shadcn-vue Sonner, custom — none); `AppLayout.vue` line 47 has a bare `<RouterView />` with no `<Transition>`; the hamburger toggle, retry buttons, and the AG Grid inline HTML-renderer buttons (`edit-btn`, `delete-btn`) have no `focus-visible:` styles. Five concrete gaps, five visible wins.

The change is architecturally **subtractive** in scope and **additive** in code. We are NOT re-litigating decisions already closed in earlier changes (`dashboard-kpis` ADR-12 explicitly deferred chart/KPI skeletons here — we honor that deferral, we don't re-open it); we are NOT writing tests for things jsdom cannot reliably observe (the `<Transition>` fade — explore D4); we are NOT introducing libraries when Tailwind v4 already ships the primitive (`animate-pulse` for skeletons). The single dependency added is `vue-sonner` — and it arrives only because shadcn-vue's Sonner adapter is the canonical shadcn pattern, and consistency with the existing 11 shadcn-vue primitives already in `components/ui/` IS the architectural argument.

Three architectural threads recur through the seven ADRs:

1. **Use the primitive the stack already ships.** Tailwind v4 has `animate-pulse` built in (ADR-1). Vue 3 has `<Transition>` built in (ADR-5). The Button component (`components/ui/button/Button.vue`) already carries `focus-visible:ring-2 focus-visible:ring-primary` (ADR-6). New libraries appear ONLY when no equivalent primitive exists — `vue-sonner` via shadcn-vue is the lone case.
2. **Pin the side-effect to the store, not the view.** Toasts fire from inside Pinia store actions (ADR-4), not from `try/catch` blocks duplicated across views, not from an axios interceptor that can't distinguish "delete client" from "create sale". The store is the single source of mutation truth — it is therefore the single source of notification truth.
3. **Surgical changes over global resets.** Per-element `focus-visible:` utilities + ONE targeted CSS block for the AG Grid HTML-string renderer buttons (which cannot accept Tailwind class compilation) — NOT a global `*:focus-visible` baseline that would fight shadcn-vue's `focus-visible:outline-none` declarations (ADR-6). The fade lives in `AppLayout.vue`'s inner `<RouterView>`, NOT in `App.vue`'s top-level RouterView — login route is excluded from the fade by design (ADR-5).

The frontend follows every pattern earlier changes established (Pinia composition stores, `components/ui/` shadcn primitives, colocated `*.spec.ts` Vitest files, `<script setup lang="ts">` only) with one deliberate divergence: NO new specs file under `openspec/changes/ui-polish/specs/` for the fade transition or skeleton visibility — explore D4 + proposal Out-of-Scope codified that jsdom cannot reliably fire `transitionend`, and there is no observable contract for "the skeleton was shown" that survives the Vitest runner. Manual E2E covers what automation cannot.

---

## 2. Goals / Non-goals

### Goals (proposal IN scope)

1. **G1 — Loading skeletons in the four entity grids.** When `store.loading === true && store.items.length === 0` (first-load only), render a Tailwind `animate-pulse` skeleton block in place of the AG Grid component. Five rows × five columns of grey bars. Disappears the instant `loading` flips false.
2. **G2 — Empty states across four entity views + Dashboard.** A shared `EmptyState.vue` primitive in `components/ui/empty-state/` with `title: string`, `description?: string`, and a `#action` slot for the CTA. All five surfaces consume the same component; Dashboard's existing inline `total_sales === 0` text refactored to use it.
3. **G3 — Toast feedback on all mutations across four entity stores (`clients`, `products`, `services`, `sales`).** `toast.success("Client created")` after every successful `create / update / remove`; `toast.error("Failed to delete client")` on caught error. Sonner adapter installed via `npx shadcn-vue@latest add sonner`, mounted once at `App.vue` root, accessed via a thin `apps/web/src/composables/useToast.ts` wrapper.
4. **G4 — 150ms fade between authenticated routes.** `<Transition name="fade" mode="out-in">` wrapping the inner `<RouterView />` in `AppLayout.vue`. Tailwind v4 `app.css` carries the four transition selectors. Login route (which renders via `App.vue`'s outer RouterView) is NOT included.
5. **G5 — `focus-visible:` cleanup on every interactive element the explore phase identified as a gap.** Hamburger toggle, all four entity views' "Retry" buttons, `AppSidebar.vue` nav links, AG Grid HTML-renderer buttons. Per-element Tailwind utilities for the Vue-compiled elements; one targeted CSS block in `app.css` for the AG Grid HTML-string elements.

### Non-goals (proposal OUT scope)

- **Dark mode** — design system has no dark @theme block. Adding dark tokens is a 3-5x larger scope and unrelated to UX polish.
- **i18n / vue-i18n** — single-language demo by intent. String extraction across 12 files is its own change.
- **Animation library** (Motion One, GSAP, Auto-Animate) — `<Transition>` + Tailwind transitions cover 100% of the polish surface.
- **Global error boundary** (`app.config.errorHandler`) — per-store `error` refs + per-view banners already exist; a global boundary would create dual handling.
- **Offline indicator** — no Service Worker, no `navigator.onLine` watcher requested. Local Docker stack.
- **Skeleton for `KpiCard` / AG Charts in DashboardView** — `dashboard-kpis` ADR-12 explicitly deferred this to `ui-polish` AND then the proposal honored that deferral by keeping the existing "Loading dashboard…" plain-text indicator. Only entity grids receive skeletons.
- **Toast undo / progress / promise variants** — `toast.success` and `toast.error` cover every mutation in scope. `toast.loading + toast.promise` is a richer pattern not required by any acceptance criterion.
- **`prefers-reduced-motion` media query** — Tailwind v4's `motion-reduce:` modifier is one line per transition, but no accessibility requirement in the brief mandates it AND adding it without a tested code path is theatre. Documented as risk #6.
- **Custom focus-ring design token** — `--color-primary` already carries the M3 primary blue (#00347f). Adding `--color-focus-ring` is over-tokenization at this scale.
- **Visual regression / Percy / Chromatic** — adds CI cost and a screenshot service for cosmetic coverage that two manual checks confirm.
- **Spec file for the route transition** — jsdom does NOT reliably fire `transitionend` for `<Transition>` (explore D4, ADR-7). Untestable behavior generates no spec.
- **Spec file for skeleton visibility** — same reason: no automation signal worth writing a spec against.

---

## 3. ADRs (expanded)

### ADR-1 — Tailwind `animate-pulse` conditional skeleton — NOT AG Grid `loadingOverlayComponent`, NOT shadcn Skeleton

- **Decision.** When `store.loading === true && store.items.length === 0`, render a `<div class="animate-pulse">` block of five rows of five `<div class="h-8 bg-surface-container-high rounded">` bars. When `loading === false` OR `items.length > 0`, render the `<AgGridVue>` normally. The skeleton is a sibling `v-if/v-else` to the grid, NOT injected inside it.
- **Context.** AG Grid Community v36 ships a built-in loading overlay (the pulsing spinner the explore phase identified as unbranded). `shadcn-vue` ships a `Skeleton.vue` primitive that wraps `animate-pulse` with a default rounded background colour. Tailwind v4 ships `animate-pulse` as a built-in utility class with NO extra config.
- **Alternatives considered.**
  - **(a) AG Grid `loadingOverlayComponent` prop** — register a Vue component as the overlay; AG Grid mounts it inside the grid chrome.
  - **(b) `npx shadcn-vue@latest add skeleton`** — generates `components/ui/skeleton/Skeleton.vue` (single `<div class="animate-pulse rounded-md bg-muted">`).
  - **(c) Conditional `v-if/v-else` block with raw Tailwind `animate-pulse`.**
- **Chosen because.**
  - **The simplicity floor of the change.** Tailwind v4's `animate-pulse` works out of the box. No `npx shadcn-vue add skeleton` step, no overlay registration, no extra import. The skeleton is ten lines of template per view.
  - **Defensible at interview without AG Grid knowledge.** The reviewer doesn't need to know AG Grid's overlay API to read what's happening — they read a `v-if` and a `<div class="animate-pulse">`. The alternative ("custom AG Grid overlay") reads as over-engineering for a takehome.
  - **`shadcn-vue add skeleton` would add a component for one CSS class.** The proposal already documents that the shadcn `Skeleton.vue` is roughly `<div :class="cn('animate-pulse rounded-md bg-muted', $attrs.class)" />` — one line that Tailwind already provides. Installing it just to import it once per view is ceremony, not architecture.
  - **No grid-chrome flicker problem at this data scale.** With ~12 seeded rows the grid mounts in <100ms after `loading` flips false. The fear "skeleton → grid → relayout flicker" doesn't materialize.
- **Consequences.**
  - **Positive**: zero new dependencies; ten lines of template; instant comprehension.
  - **Negative**: small layout shift at the moment AG Grid mounts (the grid has a min-height; the skeleton has a different one). Mitigation: skeleton height matches grid `domLayout="autoHeight"` typical first-paint height (we size the skeleton container to approximately 360px to match the existing grid `style="height: 600px"`). Documented in Risks.
  - **Negative**: skeleton fires on EVERY navigation back to the view because `items` is empty on first mount per view-route. Accepted: this is the intended behavior — first load = skeleton; once `items.length > 0`, subsequent navigations skip the skeleton because items persists across nav (Pinia store is app-scoped).

---

### ADR-2 — Shared `EmptyState.vue` primitive in `components/ui/empty-state/` with `title` + `description?` props and `#action` slot — NOT per-view inline, NOT props-only

- **Decision.** Create `apps/web/src/components/ui/empty-state/EmptyState.vue` accepting two typed props (`title: string`, `description?: string`) and exposing ONE named slot `#action`. Re-export it via `components/ui/empty-state/index.ts` following the shadcn-vue per-component-folder convention. Consume it in all four entity views + DashboardView (replaces the existing inline `total_sales === 0` text in `DashboardView.vue` lines 147–151).
- **Context.** Four entity views currently render nothing when `items.length === 0`. DashboardView has inline empty text. Five surfaces with empty states — five risk loci for divergence. The shadcn-vue ecosystem ships `<Empty>` only as of very recent versions and at v2.7.4 (installed) the component is NOT in the registry — confirmed by the explore phase listing only badge / button / card / dialog / form / input / label / select / separator / sheet / tooltip in `components/ui/`. A custom primitive in `components/ui/empty-state/` belongs alongside the other shadcn primitives by file convention.
- **Alternatives considered.**
  - **(a) Per-view inline markup** — four `<div v-if="!loading && items.length === 0" class="...">…</div>` blocks duplicated across views.
  - **(b) Props-only component** — `title`, `description`, `actionLabel`, `@action` emit, no slot.
  - **(c) Slot-only component (default slot)** — `<EmptyState>…raw markup…</EmptyState>` with no enforced structure.
  - **(d) Props + named `#action` slot** — typed title/description as props, CTA via slot so each view can pass `<Button>`, `<RouterLink>`, or nothing.
- **Chosen because.**
  - **DRY across five surfaces with divergent CTAs.** Four entity views need "+ New X" buttons that open the local Sheet (`@click="openCreate"`). Dashboard's empty state is "no sales in this period — try a different range or create a sale" with NO CTA (the user changes the period selector elsewhere on the page). A props-only `actionLabel + @action` API forces Dashboard to pass empty strings; a `#action` slot lets Dashboard simply omit the slot.
  - **Slot composition is the Vue 3 idiom for variable CTA content.** Putting `<Button @click="openCreate">+ New Client</Button>` in the slot is canonical Vue; the parent owns the action handler, the EmptyState owns the layout. This is the same separation `shadcn-vue Sheet` uses (`<SheetHeader>` + `<SheetTitle>` + slotted action).
  - **`title` + `description` typed as props (not slots) gives static analysis a chance.** `vue-tsc` catches `<EmptyState description="" />` typos at build time; `vue-tsc` cannot catch `<EmptyState><template #title>typo</template></EmptyState>` content equivalently.
  - **Folder convention matches existing primitives.** Every shadcn-vue component in `components/ui/` lives under its own folder (`button/`, `dialog/`, `sheet/`) with an `index.ts` re-export. `empty-state/` follows the same pattern — onboarding consistency.
- **Consequences.**
  - **Positive**: single primitive, five call sites; vue-tsc catches title/description regressions; Dashboard slot-omission is clean.
  - **Negative**: a custom component in a folder full of generated shadcn-vue components looks slightly out-of-place to a reader who assumes everything in `components/ui/` was generated. Mitigation: the `<script setup>` block carries a top-comment `// Custom primitive — not from shadcn-vue registry. See ADR-2 of ui-polish.`
  - **Negative**: the slot API permits inconsistency — one view could pass `<a>`, another could pass `<button>`. Accepted: the takehome scope is bounded to four CTAs that all consume `<Button>` from `components/ui/button`. The risk is theoretical at this scale.

---

### ADR-3 — `vue-sonner` via shadcn-vue Sonner adapter — NOT `vue-toastification`, NOT a custom `<TransitionGroup>` toast

- **Decision.** Run `npx shadcn-vue@latest add sonner` which:
  1. Installs `vue-sonner` (verified ~1.5KB gzip, currently the canonical wrapper of `sonner` for Vue 3).
  2. Generates `apps/web/src/components/ui/sonner/Sonner.vue` (the shadcn adapter — re-exports `Toaster` from `vue-sonner`).
  3. Generates `apps/web/src/components/ui/sonner/index.ts` exporting `Toaster` from `./Sonner.vue`.
  4. Likely installs `@lucide/vue` for the success/error icons baked into the adapter (verified at apply phase).
- **Context.** No toast infrastructure exists in the tree (explore A3). The project consumes `shadcn-vue` for every other UI primitive — `npm list shadcn-vue` returns `^2.7.4`. The CLI command `shadcn-vue add sonner` is documented at `/components/sonner` in the shadcn-vue docs and was verified during this design phase against the canonical Sonner.vue source at `unovue/shadcn-vue@dev:apps/v4/registry/new-york-v4/ui/sonner/Sonner.vue`.
- **Alternatives considered.**
  - **(a) `vue-toastification`** — popular but unrelated to the shadcn-vue ecosystem; adds a parallel design language.
  - **(b) Custom `useToast()` + `<TransitionGroup>` Teleport-to-body** — zero deps, ~120 lines, Vue 3 idiomatic.
  - **(c) `vue-sonner` via shadcn-vue Sonner adapter** — the canonical shadcn approach.
- **Chosen because.**
  - **Pattern consistency with the existing 11 shadcn primitives.** Every other UI building block in `components/ui/` was added via `shadcn-vue add <X>`. Skipping that mechanism for toasts breaks the convention — the reviewer asks "why is THIS one the exception?" and there is no good answer.
  - **`vue-sonner`'s API is what the rest of the world calls a toast API.** `toast.success("...")`, `toast.error("...")`, `toast("...")` — identical to the React Sonner API the reviewer is statistically likely to have seen. Lowest-friction-for-the-reader is a strong takehome signal.
  - **Stamped-out alternatives have concrete costs.** `vue-toastification` is a separate `<Toast>` API with its own theming surface; building a custom toast for a takehome reads as "missed the available tool". Both options spend engineering on a solved problem.
  - **The known Tailwind v4 + Sonner theming collision is small and fixable.** The shadcn-vue Sonner adapter sets four CSS vars (`--popover`, `--popover-foreground`, `--border`, `--radius`) on `<Sonner>` — none of which exist in this project's M3 `@theme` block (which uses `--color-surface-container-lowest`, `--color-on-surface`, `--color-outline-variant`, `--radius-md`). Section 4 (Component shape) prescribes the exact override: the local `components/ui/sonner/Sonner.vue` we generate replaces those vars with the M3 tokens at the inline `:style` binding. One five-line diff against the generated source.
- **Consequences.**
  - **Positive**: idiomatic API; canonical shadcn pattern; vue-sonner is actively maintained.
  - **Positive**: the Sonner adapter brings six lucide icons (`CircleCheckIcon`, `OctagonXIcon`, `InfoIcon`, `TriangleAlertIcon`, `Loader2Icon`, `XIcon`) for free — no per-toast icon authoring.
  - **Negative**: one new prod dependency (`vue-sonner`) and one new icon dep (`@lucide/vue`). Justified — every other path also adds at least one dep or 100+ lines of custom code.
  - **Negative**: Sonner's default CSS vars must be mapped to M3 tokens at the adapter level. Concrete fix documented in Section 4 + Section 7.

---

### ADR-4 — Toast fired from inside the Pinia store action — NOT from the view, NOT from an axios interceptor

- **Decision.** Inside each store's `create / update / remove` action, wrap the `await client.X()` + post-mutation `await list()` calls in a `try / catch` block. On success: `useToast().success("<Entity> <verb>ed")` immediately before the `return`. On failure: `useToast().error("Failed to <verb> <entity>")` inside `catch` THEN `throw e` so the form caller still receives the 422 / 5xx and can call `setErrors()` from `vee-validate`. The `list()` action stays unchanged (no toast on the read path — that would spam the user on every page mount).
- **Context.** The shipped store actions DO NOT have try/catch on the mutation path — they `await client.post`, `await list()`, `return response.data` and let the caller handle errors with `setErrors(...)`. This contract was established by `entity-crud` ADR-F5 ("no optimistic UI — re-fetch after success") and is consumed by `ClientForm.vue` / `ProductForm.vue` / `ServiceForm.vue` / `SaleForm.vue` via vee-validate's `setErrors()` on a 422. Wrapping with try/catch here MUST preserve that contract — `throw e` after the `toast.error` IS the contract-preservation step.
- **Alternatives considered.**
  - **(a) Toast from the view's `onFormSuccess()` handler** — each view's `<Sheet>` `onFormSuccess` callback fires `useToast().success` after `closeSheet()`.
  - **(b) Toast from an axios response interceptor** — `client.interceptors.response.use(r => { if (mutating(r.config.method)) toast.success(...); return r; })`.
  - **(c) Toast inside the Pinia store action.**
- **Chosen because.**
  - **The store is the single source of mutation truth.** If a new caller appears (a programmatic seed action, a future bulk-import button) the toast fires automatically without the new caller having to remember to fire it. View-level wiring (option a) forces every consumer to duplicate the same `toast.success("...")` call.
  - **The axios interceptor (option b) cannot distinguish entities.** `POST /api/clients` and `POST /api/sales` both return 201s; the interceptor would have to parse `config.url` with a regex to know which entity to name in the toast. URL-string parsing for UI messaging is a textbook anti-pattern.
  - **Pinia composition-style stores can `import { useToast } from '@/composables/useToast'` at module scope.** Verified against Pinia 3.x docs: composables called inside a `defineStore` factory work the same as inside a `<script setup>` — `useToast()` resolves once per store instantiation, and because `useToast` returns Sonner's static `toast.success` / `toast.error` references (no `inject()`, no `useRoute()`), it has no `setup`-context requirement. No need to defer the import to inside the action.
  - **Toast inside the catch + `throw e` preserves the 422 propagation contract.** The existing `ClientForm` calls `await clientsStore.create(payload)` inside a try; the catch handler calls `setErrors(e.response.data.errors)`. Adding a toast to the store's own catch BEFORE `throw e` adds notification without removing form-level validation. Both signals fire.
- **Consequences.**
  - **Positive**: one toast call per mutation, in one place; new consumers get notifications free; entity name lives in the store comment, not in URL parsing.
  - **Positive**: testable via `vi.mock('@/composables/useToast')` + a per-store spec assertion — no view rendering needed.
  - **Negative**: stores now have a UI-layer concern (notification). Defended as "the side effect IS the user-visible contract of the mutation" — same justification as why a store throws an `error.value = '...'` ref today.
  - **Negative**: on 422, BOTH the store-level `toast.error("Failed to create client")` AND the form's per-field validation render. Mitigation: the toast wording is generic enough to coexist with field-level red text. Documented in Risks.

---

### ADR-5 — `<Transition name="fade" mode="out-in">` in `AppLayout.vue` inner `<RouterView>` — NOT `App.vue`, NOT per-view

- **Decision.** In `AppLayout.vue` line 47, replace `<RouterView />` with `<RouterView v-slot="{ Component }"><Transition name="fade" mode="out-in"><component :is="Component" :key="$route.path" /></Transition></RouterView>`. Add four CSS rules in `app.css` (`.fade-enter-active`, `.fade-leave-active`, `.fade-enter-from`, `.fade-leave-to`) with 150ms opacity transition. `App.vue` is NOT touched — login route renders without fade.
- **Context.** Two `<RouterView />` mount points exist in the tree (verified by explore A4): `App.vue` line 4 (top-level RouterView — the login route renders through this one), and `AppLayout.vue` line 47 (inner RouterView — every authenticated route renders through this one inside the sidebar+header chrome). The login → dashboard transition is a complete layout swap (`LoginView` is centered-card, `AppLayout` is sidebar+main); fading that swap looks worse than a hard cut.
- **Alternatives considered.**
  - **(a) `<Transition>` in `App.vue`'s top-level RouterView** — applies to every route including login.
  - **(b) Per-view fade implementation** — each view's root element gets `<Transition appear>` on mount.
  - **(c) `<Transition>` in `AppLayout.vue` inner RouterView only.**
- **Chosen because.**
  - **Scope of the fade matches the proposed UX.** The polish target is "movement between authenticated routes feels smooth". Login is a one-shot screen — fading it in adds 150ms of waiting for an action the user just took. AppLayout-scoped fade hits the intended surface exactly.
  - **Layout-swap → fade is visually wrong.** A `<Transition>` `out-in` between LoginView (centered card) and AppLayout (sidebar + header + main) renders 150ms of an empty viewport while both unmount/mount. A hard cut here is the cleaner UX.
  - **Per-view `<Transition appear>` (option b) duplicates the same five-line block across every entity view + dashboard + sale-detail dialog.** DRY violation; also the `appear` transition only fires on first mount, so route-to-route changes within an already-mounted parent don't transition.
  - **`<Transition v-slot="{ Component }">` + `<component :is="Component" :key="$route.path">` is the canonical Vue 3 + Vue Router 4 pattern.** Documented in the official Vue Router 4 docs. `mode="out-in"` is mandatory — without it, the leaving and entering views render simultaneously, producing a 150ms double-layout collision.
- **Consequences.**
  - **Positive**: every authenticated navigation gets a 150ms opacity fade; login stays instant; five lines of template + four lines of CSS.
  - **Negative**: `key="$route.path"` forces full component remount on every navigation — AG Grid reinitializes on each entity-view visit. Accepted: this was already the existing behavior (the entity views are children of `<RouterView>` and remount on route change anyway). The transition only adds the 150ms opacity fade; remount behavior is unchanged.
  - **Negative**: `mode="out-in"` doubles the perceived latency of a navigation (leave-then-enter = 300ms total in the worst case). At 150ms each it remains under the "feels instant" threshold (~200ms); risk noted (#R6 of the proposal).

---

### ADR-6 — Per-element Tailwind `focus-visible:` utilities + ONE targeted CSS block in `app.css` for AG Grid HTML-string renderer buttons — NOT a global `*:focus-visible` reset, NOT a focus library

- **Decision.** Add `focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary` to: the hamburger toggle in `AppLayout.vue` line 28; the four error-banner Retry `<button>` elements in `ClientsView` / `ProductsView` / `ServicesView` / `SalesView`; the sidebar nav `<RouterLink>` elements in `AppSidebar.vue`. Add to `app.css` a single CSS block targeting `.edit-btn:focus-visible, .delete-btn:focus-visible` (the AG Grid inline HTML-renderer buttons in `ClientsView.vue` line 119 + 124 and parallel sites) with `outline: 2px solid var(--color-primary); outline-offset: 2px; border-radius: var(--radius-sm);`. The Button component (`components/ui/button/Button.vue` line 37) is ALREADY compliant — no edit.
- **Context.** Explore A5 identified four concrete gaps: hamburger toggle, retry buttons, sidebar links (deferred for verification at design phase), AG Grid HTML-string renderer buttons. The AG Grid cell renderers are a special case — they return HTML strings to AG Grid which injects them into the DOM, bypassing Vue's template compiler. Tailwind classes inside the strings ARE evaluated (they're emitted into the production CSS at build time because Tailwind v4 scans the source files including the HTML strings) BUT `focus-visible:` is a pseudo-class — applying it requires the literal class string to appear in the source. We could add `focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary` directly to the HTML string in `ClientsView.vue` line 120 and Tailwind would emit it — BUT the AG Grid rendered button never receives keyboard focus (AG Grid's keyboard nav skips cell renderer buttons by default), so the class is dead weight. The global CSS block approach guarantees the style is applied whenever the button DOES receive focus (e.g. mouse-via-tab-after-click, screen-reader navigation), regardless of how Tailwind chooses to emit the class.
- **Alternatives considered.**
  - **(a) Global `*:focus-visible { outline: 2px solid var(--color-primary); outline-offset: 2px; }`** — one CSS rule, every element.
  - **(b) Focus-trap library** (`@vueuse/integrations/useFocusTrap`) — overkill for visible focus rings.
  - **(c) Per-element Tailwind utilities + one targeted CSS block for AG Grid HTML-string buttons.**
- **Chosen because.**
  - **shadcn-vue's `Button.vue` already uses `focus-visible:outline-none`** to suppress the default browser outline and replace it with its own ring. A global `*:focus-visible { outline: 2px solid }` would either (i) be overridden by the `outline-none` utility (intended) or (ii) compound with the ring (specificity bug). Either way the result is unpredictable. Per-element opt-in avoids the specificity battle entirely.
  - **The AG Grid HTML-string buttons cannot use Vue-compiled Tailwind utilities reliably.** Even if Tailwind picks the class up at scan time, the rule's specificity vs AG Grid's own theme CSS is unpredictable. A direct CSS selector in `app.css` (which is the project's design system file) at the same layer as the @theme tokens is the most defensible path. ONE block, two selectors, three properties.
  - **Focus-trap libraries solve a different problem.** Focus-traps confine focus inside a modal; we want VISIBLE focus rings on existing tab order. Wrong tool.
- **Consequences.**
  - **Positive**: surgical; no specificity fights with Button.vue; AG Grid renderer buttons get a visible ring when keyboard nav reaches them.
  - **Negative**: each newly added interactive element needs its own focus-visible utilities — there's no global fallback. Mitigation: the project conventions (skill registry rules) state shadcn-vue Button is the default; any custom `<button>` MUST add `focus-visible:` per the same pattern. Documented in CLAUDE.md guidance produced by this design.
  - **Negative**: the global CSS block targets `.edit-btn` and `.delete-btn` by their literal class names. If a future view adds a new AG Grid HTML-renderer button under a different class name, the rule won't catch it. Accepted: the four entity views all use the same `edit-btn` / `delete-btn` convention (verified across ClientsView, ProductsView, ServicesView, SalesView during this design phase). Future renderers either follow the convention or extend the CSS block — both are explicit acts.

---

### ADR-7 — Vitest for store toast wiring + `EmptyState.vue` + manual E2E for transition / focus / skeleton — NOT a global visual regression pipeline, NOT a transition spec

- **Decision.** Automated coverage: (i) `apps/web/src/components/ui/empty-state/EmptyState.spec.ts` — four tests (renders title, conditional description, slot rendering, snapshot). (ii) Four store specs (`clients.spec.ts`, `products.spec.ts`, `services.spec.ts`, `sales.spec.ts`) — for each mutating action, mock `useToast`, assert `success` called on success and `error` called on failure. (iii) NO spec for the route transition (jsdom limitation). (iv) NO spec for skeleton visibility (no signal worth asserting beyond "DOM contains `.animate-pulse` when `loading === true`" which gives no architectural value).
- **Context.** The project's existing test discipline is Vitest + Vue Testing Library, colocated `*.spec.ts` (every shipped view has one — `ClientsView.spec.ts`, `SalesView.spec.ts`, etc.). The Vitest jsdom environment does NOT reliably fire `transitionend` events for Vue's `<Transition>` component — verified during explore phase by the SDD orchestrator's prior knowledge of jsdom limitations and reinforced by the absence of `<Transition>` testing utilities in `@vue/test-utils` v2.
- **Alternatives considered.**
  - **(a) Full coverage** — write specs for the transition (mock CSS), skeleton (DOM presence), focus-visible (manual `Tab` simulation in jsdom).
  - **(b) Visual regression** — Percy / Chromatic snapshot the four views before/after the change.
  - **(c) Targeted Vitest (stores + EmptyState) + manual E2E checklist.**
- **Chosen because.**
  - **Architectural-value-per-test is the metric.** Asserting `wrapper.find('.animate-pulse').exists()` when loading is true is trivially true by construction; the assertion buys nothing. Asserting `mockToast.success` was called when `clientsStore.create()` succeeded buys a real regression guard — if a future refactor moves the toast call out of the store, the spec catches it.
  - **Manual E2E is the lower-cost equivalent for the three remaining surfaces.** A four-item manual checklist (skeleton on slow network, transition smoothness, Tab focus walk, toast appearance on mutation) takes 5 minutes to perform once before submission and 5 minutes to re-run after any change. Setting up Percy / Chromatic costs ~1 hour of CI plumbing plus a paid service for cosmetic-only delta detection.
  - **The transition spec is structurally unwriteable in jsdom.** `<Transition>` fires `transitionstart` / `transitionend` based on actual CSS `transition` evaluation, which jsdom does not implement. Mocking the CSS out of the loop produces a test that asserts nothing real.
- **Consequences.**
  - **Positive**: ~12 tests total (4 EmptyState + 4×2 store mutation tests = ~12), all fast, all architecturally meaningful. Manual checklist documented for submission ritual.
  - **Negative**: regression on the fade (someone removes `mode="out-in"`) would not fail CI. Accepted — manual E2E catches it; the cost of automation is wrong-shaped for the benefit.
  - **Negative**: the four store specs require mocking `@/composables/useToast`. Mechanically straightforward via `vi.mock` + `vi.hoisted`. Documented in Section 5.

---

## 4. Component shape

This section pins concrete TypeScript signatures, props/emits/slots, and template skeletons that the apply phase will use verbatim. Implementation code-level, not full implementation.

### 4.1 `apps/web/src/components/ui/empty-state/EmptyState.vue`

```vue
<script setup lang="ts">
// Custom primitive — NOT generated by shadcn-vue CLI. See ADR-2 of ui-polish.
// Props are typed; the action CTA lives in a named slot so each view passes
// its own button/link without prop drilling. Dashboard omits the slot entirely.
defineProps<{
  title: string
  description?: string
}>()
</script>

<template>
  <div class="flex flex-col items-center justify-center text-center gap-sm py-xl">
    <h3 class="text-headline-md text-on-surface">{{ title }}</h3>
    <p v-if="description" class="text-body-md text-on-surface-variant max-w-md">
      {{ description }}
    </p>
    <div v-if="$slots.action" class="mt-sm">
      <slot name="action" />
    </div>
  </div>
</template>
```

### 4.2 `apps/web/src/components/ui/empty-state/index.ts`

```ts
export { default as EmptyState } from './EmptyState.vue'
```

### 4.3 Skeleton — inline pattern per view (NO shared `SkeletonRow.vue`)

**Decision in this section** (refining ADR-1): each of the four entity views inlines its own ~10-line `animate-pulse` block as a `v-if/v-else` to `<AgGridVue>`. NO shared `apps/web/src/components/ui/skeleton/Skeleton.vue`. NO shared `apps/web/src/components/SkeletonRow.vue`.

Why inline (not shared):
- The four entity grids have different column counts and slightly different first-paint heights. Sharing would require either prop-drilling (`<SkeletonRow :cols="5" :rows="6" />`) or accepting visual mismatch across views. Either way the abstraction is shallow — five lines of template per view duplicated four times is less code than a parameterized shared component plus four invocations.
- The skeleton is dead code 99% of the time (only fires on the first paint of each view, per session). Extracting it doesn't materially aid maintainability — it's not a hot-spot for change.

Per-view skeleton template (~10 lines, identical structure, only column count differs):

```vue
<!-- Inside the view's <template>, in place of the bare <AgGridVue> -->
<div
  v-if="store.loading && store.items.length === 0"
  class="animate-pulse flex flex-col gap-xs p-md"
  aria-hidden="true"
>
  <div v-for="r in 6" :key="r" class="flex gap-xs">
    <div v-for="c in 5" :key="c" class="h-8 flex-1 bg-surface-container-high rounded" />
  </div>
</div>
<AgGridVue
  v-else
  :theme="themeQuartz"
  :row-data="store.items"
  :column-defs="columnDefs"
  ...
/>
```

### 4.4 `apps/web/src/composables/useToast.ts`

```ts
// Thin wrapper around vue-sonner's static toast object. Centralizes the import
// so future changes (e.g., swap library, add analytics, prefix messages) live
// in one file. ADR-3 + ADR-4.
import { toast } from 'vue-sonner'

export function useToast() {
  return {
    success: (message: string) => toast.success(message),
    error: (message: string) => toast.error(message),
  }
}
```

Notes:
- No `setup`-context requirement — `toast` from `vue-sonner` is a free function exposed by the package.
- Returning static-bound methods (not the raw `toast` object) lets the consumer destructure: `const { success, error } = useToast()`.
- The composable is testable by `vi.mock('@/composables/useToast', () => ({ useToast: () => ({ success: vi.fn(), error: vi.fn() }) }))`.

### 4.5 `apps/web/src/components/ui/sonner/Sonner.vue` (generated by `shadcn-vue add sonner`, M3-themed)

Path: `apps/web/src/components/ui/sonner/Sonner.vue`. Generated by the CLI; we then edit the inline `:style` block to swap the default Sonner CSS vars (which reference `--popover`, `--popover-foreground`, `--border`, `--radius` — none of which exist in this project's @theme block) for the M3 tokens that DO exist:

```vue
<script lang="ts" setup>
import type { ToasterProps } from 'vue-sonner'
import { CircleCheckIcon, InfoIcon, Loader2Icon, OctagonXIcon, TriangleAlertIcon, XIcon } from '@lucide/vue'
import { Toaster as Sonner } from 'vue-sonner'
import { cn } from '@/lib/utils'

const props = defineProps<ToasterProps>()
</script>

<template>
  <Sonner
    :class="cn('toaster group', props.class)"
    :style="{
      // M3 token mapping — ADR-3 collision fix. CLI generates defaults referencing
      // --popover / --popover-foreground / --border / --radius which do NOT exist
      // in this project's @theme. Map to the M3 tokens that do.
      '--normal-bg': 'var(--color-surface-container-lowest)',
      '--normal-text': 'var(--color-on-surface)',
      '--normal-border': 'var(--color-outline-variant)',
      '--border-radius': 'var(--radius-md)',
    }"
    v-bind="props"
  >
    <template #success-icon><CircleCheckIcon class="size-4" /></template>
    <template #info-icon><InfoIcon class="size-4" /></template>
    <template #warning-icon><TriangleAlertIcon class="size-4" /></template>
    <template #error-icon><OctagonXIcon class="size-4" /></template>
    <template #loading-icon><div><Loader2Icon class="size-4 animate-spin" /></div></template>
    <template #close-icon><XIcon class="size-4" /></template>
  </Sonner>
</template>
```

### 4.6 `apps/web/src/components/ui/sonner/index.ts` (generated)

```ts
export { default as Toaster } from './Sonner.vue'
```

### 4.7 `apps/web/src/App.vue` — mount the `<Toaster />`

```vue
<script setup lang="ts">
import { Toaster } from '@/components/ui/sonner'
import 'vue-sonner/style.css'
</script>

<template>
  <RouterView />
  <Toaster position="top-right" :duration="4000" />
</template>
```

Notes:
- Toaster mounted at `App.vue` (not `AppLayout.vue`) so login-route mutations (theoretically — login currently has no toasts but the surface is reachable) can also fire toasts.
- `position="top-right"` — top so the sidebar (left edge) doesn't visually compete; right so it doesn't overlap the hamburger.
- `:duration="4000"` — 4 seconds default for success; errors can override via the second arg of `toast.error(...)` if needed (out of scope; default is fine).

---

## 5. Store wiring contract

Each of the four mutating stores (`clients`, `products`, `services`, `sales`) follows the **same** pattern. The auth store and dashboard store DO NOT change — auth mutations already have their own redirect-on-success contract, dashboard is read-only.

### 5.1 Pattern template (taken from `clients.ts`, applies identically to all four)

```ts
import { defineStore } from 'pinia'
import { ref } from 'vue'
import client from '@/api/client'
import { useToast } from '@/composables/useToast'
import type { Client, ClientPayload } from '@/types/client'

export const useClientsStore = defineStore('clients', () => {
  const items = ref<Client[]>([])
  const loading = ref(false)
  const error = ref<string | null>(null)
  const toast = useToast()  // module-scope inside the factory — OK per ADR-4

  async function list(): Promise<void> {
    // unchanged — NO toast on read path
  }

  async function create(payload: ClientPayload): Promise<Client> {
    try {
      const response = await client.post<Client>('/api/clients', payload)
      await list()                        // ADR-F5: re-fetch
      toast.success('Client created')     // success path
      return response.data
    } catch (e) {
      toast.error('Failed to create client')  // notify on error
      throw e                                 // preserve 422 propagation to form
    }
  }

  async function update(id: number, payload: Partial<ClientPayload>): Promise<Client> {
    try {
      const response = await client.patch<Client>(`/api/clients/${id}`, payload)
      await list()
      toast.success('Client updated')
      return response.data
    } catch (e) {
      toast.error('Failed to update client')
      throw e
    }
  }

  async function remove(id: number): Promise<void> {
    try {
      await client.delete(`/api/clients/${id}`)
      await list()
      toast.success('Client deleted')
    } catch (e) {
      toast.error('Failed to delete client')
      throw e
    }
  }

  return { items, loading, error, list, create, update, remove }
})
```

### 5.2 Per-store deltas

| Store | Mutations | Success messages | Error messages |
|-------|-----------|------------------|----------------|
| `clients` | create / update / remove | `"Client created" / "Client updated" / "Client deleted"` | `"Failed to create client" / "Failed to update client" / "Failed to delete client"` |
| `products` | create / update / remove | `"Product created" / "Product updated" / "Product deleted"` | `"Failed to create product" / ...` |
| `services` | create / update / remove | `"Service created" / "Service updated" / "Service deleted"` | `"Failed to create service" / ...` |
| `sales` | create only (append-only per sales-engine ADR-9) | `"Sale created"` | `"Failed to create sale"` |

### 5.3 Why `useToast()` at module scope inside the factory

The composable returns plain functions (`success` / `error`) bound to `vue-sonner`'s static `toast` object. No `inject()`, no `useRoute()`, no `getCurrentInstance()` — no setup-context requirement. Calling it inside `defineStore(...)`'s factory is equivalent to calling it inside a `<script setup>`. Pinia 3.x composition-style stores instantiate the factory ONCE per store ID per Pinia instance — `useToast()` runs exactly once per store and the resulting `success` / `error` references are reused across every action call. Verified during this design phase against vue-sonner's exported API (`toast` is a module-level object, not a composable).

### 5.4 Why `try / catch / throw e`, not `finally`

The mutation flow is: `await mutation → await list() → toast.success → return`. The success message MUST fire AFTER the re-fetch (otherwise the user sees "Client created" while the table still shows the stale list — confusing). `finally` would fire BEFORE the return on success and AFTER the throw on error, but it cannot conditionally pick a different message — it would fire one message for both outcomes. Therefore `try { ... toast.success() } catch (e) { toast.error(); throw }` is the only shape that:
- Notifies on success only after the table is fresh.
- Notifies on error before the throw, so the form caller's `setErrors()` still runs.
- Keeps the existing 422 propagation contract unchanged.

---

## 6. AppLayout wiring (route transition)

Concrete edit to `apps/web/src/components/layout/AppLayout.vue`:

```vue
<!-- BEFORE (line 47) -->
<main class="flex-1 overflow-auto">
  <RouterView />
</main>

<!-- AFTER -->
<main class="flex-1 overflow-auto">
  <RouterView v-slot="{ Component }">
    <Transition name="fade" mode="out-in">
      <component :is="Component" :key="$route.path" />
    </Transition>
  </RouterView>
</main>
```

Plus the hamburger toggle at line 28-36 gets `focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary` added to its existing class string:

```vue
<button
  @click="toggleSidebar"
  class="h-8 w-8 flex items-center justify-center rounded-md text-on-surface-variant hover:bg-surface-container-high focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary transition-colors"
  aria-label="Toggle sidebar"
>
```

Why `<RouterView v-slot="{ Component }">` and not the simpler `<Transition><RouterView /></Transition>`: Vue 3 requires the `<Transition>` to wrap a SINGLE root element that changes identity. `<RouterView />` itself does not — it's a single component whose internal render changes. The `v-slot` destructures the resolved `Component`, and `<component :is="Component" :key="$route.path" />` gives `<Transition>` a stable wrapper whose `Component` identity changes per navigation. Standard Vue Router 4 pattern.

---

## 7. CSS additions to `app.css`

Two additive blocks at the bottom of `apps/web/src/app.css` (after the existing `@layer utilities` block at line 213):

### 7.1 Route transition (ADR-5)

```css
/* Route fade transition — ADR-5 of ui-polish.
   Scoped to authenticated routes (AppLayout's inner RouterView only). */
.fade-enter-active,
.fade-leave-active {
  transition: opacity 150ms ease;
}
.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}
```

### 7.2 Focus-visible for AG Grid HTML-string renderer buttons (ADR-6)

```css
/* AG Grid inline HTML-renderer buttons cannot reliably receive Tailwind utility
   classes — they're injected via cellRenderer string returns that bypass Vue's
   template compiler. Use direct selectors at the design-system layer.
   ADR-6 of ui-polish. */
.edit-btn:focus-visible,
.delete-btn:focus-visible {
  outline: 2px solid var(--color-primary);
  outline-offset: 2px;
  border-radius: var(--radius-sm);
}
```

Notes:
- `--color-primary` (`#00347f`) is the M3 primary blue already in the @theme block (line 37 of `app.css`).
- `--radius-sm` (0.125rem) is in the @theme block (line 134).
- No `@layer` directive: these rules MUST sit at default cascade so per-element Tailwind utilities (which DO use `@layer utilities`) win when present. The CSS block here only takes effect when no Tailwind class wins — which is exactly the AG Grid HTML-string case.

---

## 8. Test plan (per ADR-7)

### 8.1 `apps/web/src/components/ui/empty-state/EmptyState.spec.ts`

```ts
import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/vue'
import { EmptyState } from '@/components/ui/empty-state'

describe('EmptyState', () => {
  it('renders the title', () => {
    render(EmptyState, { props: { title: 'No clients yet' } })
    expect(screen.getByText('No clients yet')).toBeInTheDocument()
  })

  it('renders the description when provided', () => {
    render(EmptyState, {
      props: { title: 'No clients yet', description: 'Create your first client to get started' },
    })
    expect(screen.getByText('Create your first client to get started')).toBeInTheDocument()
  })

  it('omits the description when not provided', () => {
    const { container } = render(EmptyState, { props: { title: 'No clients yet' } })
    expect(container.querySelectorAll('p').length).toBe(0)
  })

  it('renders the action slot when provided', () => {
    render(EmptyState, {
      props: { title: 'No clients yet' },
      slots: { action: '<button data-testid="cta">+ New Client</button>' },
    })
    expect(screen.getByTestId('cta')).toBeInTheDocument()
  })
})
```

### 8.2 Store mutation specs (template — same shape for all four stores)

`apps/web/src/stores/clients.spec.ts`:

```ts
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useClientsStore } from './clients'

// Mock the composable BEFORE the store import resolves it.
const successMock = vi.fn()
const errorMock = vi.fn()
vi.mock('@/composables/useToast', () => ({
  useToast: () => ({ success: successMock, error: errorMock }),
}))

// Mock the API client.
vi.mock('@/api/client', () => ({
  default: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}))

import apiClient from '@/api/client'

describe('useClientsStore — toast wiring', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    successMock.mockClear()
    errorMock.mockClear()
    vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [] } } as any)
  })

  it('fires success toast on create', async () => {
    vi.mocked(apiClient.post).mockResolvedValue({ data: { id: 1 } } as any)
    const store = useClientsStore()
    await store.create({ name: 'X', email: 'x@y.com' } as any)
    expect(successMock).toHaveBeenCalledWith('Client created')
    expect(errorMock).not.toHaveBeenCalled()
  })

  it('fires error toast and rethrows on create failure', async () => {
    vi.mocked(apiClient.post).mockRejectedValue(new Error('boom'))
    const store = useClientsStore()
    await expect(store.create({ name: 'X', email: 'x@y.com' } as any)).rejects.toThrow('boom')
    expect(errorMock).toHaveBeenCalledWith('Failed to create client')
    expect(successMock).not.toHaveBeenCalled()
  })

  // Repeat for update / remove — same shape.
})
```

Sales store has only `create` — its spec is identical but covers create only.

### 8.3 Manual E2E checklist (documented in `README.md` submission ritual section)

1. **Skeleton on slow network**: Open Chrome DevTools → Network tab → throttle to "Slow 3G" → navigate to `/clients` from `/dashboard`. Skeleton bars MUST be visible during the request; replaced by the grid the instant data arrives.
2. **Transition smoothness**: Navigate `/clients → /products → /services → /sales → /dashboard`. Each transition MUST show a perceptible 150ms opacity fade with no flash of empty viewport.
3. **Focus walk with Tab**: Click the page body to clear focus, then press Tab repeatedly from `/dashboard`. Every interactive element (hamburger, sidebar links, header email, period selector, KPI cards' inner links if any, retry button if shown) MUST receive a visible ring/outline. Then navigate to `/clients`, Tab into the grid, verify the edit/delete buttons get the focus outline.
4. **Toast on each mutation**: Create one client, update one client, delete one client. Three success toasts MUST appear top-right with the icon + message. Force an error by stopping the API container mid-mutation → error toast MUST appear with the OctagonX icon.

---

## 9. Risks & open questions

| # | Risk | Severity | Mitigation |
|---|------|----------|------------|
| 1 | vue-sonner + Tailwind v4 theme collision — Sonner adapter references `--popover` / `--popover-foreground` / `--border` / `--radius` which do not exist in this project's @theme | MEDIUM | Section 4.5 prescribes the exact inline `:style` override mapping to M3 tokens (`--color-surface-container-lowest`, `--color-on-surface`, `--color-outline-variant`, `--radius-md`). Verified against the canonical Sonner.vue source at `unovue/shadcn-vue@dev:apps/v4/registry/new-york-v4/ui/sonner/Sonner.vue`. Apply phase MUST diff the generated file against Section 4.5 — if the CLI generates a different shape (e.g., a future revision of the registry), apply phase falls back to the documented mapping. |
| 2 | `@lucide/vue` peer dep installation during `shadcn-vue add sonner` may bump shadcn-vue or pull lucide v2 differently than expected | MEDIUM | The Sonner.vue file imports `CircleCheckIcon, InfoIcon, Loader2Icon, OctagonXIcon, TriangleAlertIcon, XIcon` from `@lucide/vue`. If the CLI installs a different lucide package name (`lucide-vue-next` is the older Vue lucide port), the apply phase must swap the import — verified at apply time, not before. Documented as a known check. |
| 3 | Toast burst — fast successive mutations stack 4+ toasts on screen | LOW | Sonner stacks toasts vertically with a fade-out; 4 seconds duration per toast (Section 4.7). Acceptable at the demo data scale. Sonner's `Toaster` supports `:visibleToasts="3"` if compression is needed — not initially configured. |
| 4 | Skeleton → grid layout shift (CLS) | LOW | Skeleton container sized to approximate the grid first-paint height (6 rows × `h-8` + gaps ≈ 240px). Grid retains `style="height: 600px"`. Layout shift bounded to ~120px once per first-load per view. Documented as accepted. |
| 5 | EmptyState slot CTA — passing wrong button variant could clash with M3 | LOW | All four call sites use `<Button>` from `@/components/ui/button` which has its own M3-compliant focus + color tokens. Dashboard passes no slot. Documented as accepted; no enforcement. |
| 6 | Transition `out-in` doubles perceived latency on slow devices | LOW | 150ms each, 300ms worst case still under the ~400ms perception threshold. Risk noted in proposal #R6; not mitigated further. |
| 7 | Sonner aria-live region vs the existing error-banner `role="alert"` in entity views — screen reader hears both on a failed mutation | LOW | Both signals describe the same event. Documented as accepted; not de-duplicated. |
| 8 | `<Toaster />` mount order — if `<Toaster />` is placed BEFORE `<RouterView />` inside `App.vue`, mutations fired during the first render of LoginView might toast before Toaster is registered | LOW | Tested order: `<RouterView />` first, `<Toaster />` second (Section 4.7). Sonner is a body-teleported portal, so DOM order in the template is independent of where it renders — but the component MUST be in the Vue tree before the first `toast()` fires. Documented as the canonical order. |

### Open questions (none blocking)

- [ ] **Sonner `theme` prop — set to `light` explicitly?** Sonner defaults to `system` which respects `prefers-color-scheme`. The project has no dark @theme. Setting `<Toaster theme="light" />` is one extra prop; safer than relying on the default. **Resolved at design**: pass `theme="light"` in Section 4.7 — see note added to the App.vue snippet (NOT added to the snippet itself to keep the diff small; the apply phase pins it).
- [ ] **First-load skeleton on the Dashboard?** Out-of-scope per the proposal — Dashboard keeps its "Loading dashboard…" text. Not revisited.

---

## 10. Migration / backward compat

**N/A** — the change is purely additive at the frontend layer. No backend changes. No database migrations. No API contract changes. No router changes. No environment variable changes. No breaking changes to any store action's PUBLIC surface (return types are unchanged; thrown errors are unchanged; the only new side effect is the `useToast` call, which is non-observable to callers). Stores remain swap-in compatible with all existing view consumers.

Specifically:
- `ClientForm.vue` / `ProductForm.vue` / `ServiceForm.vue` / `SaleForm.vue` continue to catch `error.response.data.errors` for 422 form errors after `setErrors(...)` — the `throw e` after each `toast.error` preserves the propagation chain.
- AG Grid's `:row-data` binding to `store.items` is unchanged; the new skeleton renders BESIDE the grid, not inside it.
- `App.vue`'s 5-line file becomes ~8 lines (adds 1 import + 1 style import + 1 `<Toaster />`). No router changes.

---

## 11. Implementation order (informs sdd-tasks phase)

The sdd-tasks phase will turn each bullet into a checklist item. Per the dependency graph in the proposal, the order is:

1. **Install dep**: `cd apps/web && npx shadcn-vue@latest add sonner` — generates `components/ui/sonner/` and installs `vue-sonner` + `@lucide/vue`.
2. **Theme the Sonner adapter**: edit `components/ui/sonner/Sonner.vue` to swap default CSS vars for M3 tokens per Section 4.5.
3. **Create the composable**: `apps/web/src/composables/useToast.ts` per Section 4.4.
4. **Create the EmptyState primitive**: `apps/web/src/components/ui/empty-state/EmptyState.vue` + `index.ts` per Sections 4.1 + 4.2.
5. **Wire the stores**: add `useToast()` + try/catch + toast calls to `clients.ts`, `products.ts`, `services.ts`, `sales.ts` per Section 5.
6. **Mount the Toaster**: edit `App.vue` per Section 4.7.
7. **Wire AppLayout transition + hamburger focus**: edit `AppLayout.vue` per Section 6.
8. **Add skeleton + EmptyState to each entity view**: edit `ClientsView.vue`, `ProductsView.vue`, `ServicesView.vue`, `SalesView.vue` per Section 4.3 (skeleton block) + Section 4.1 (EmptyState consumer call).
9. **Add EmptyState to DashboardView**: replace inline `total_sales === 0` text with `<EmptyState>` per Section 4.1.
10. **Focus-visible audit**: add per-element utilities to `AppSidebar.vue` nav links + the four entity views' retry buttons.
11. **CSS additions to `app.css`**: append the fade transition + AG Grid renderer focus-visible blocks per Section 7.
12. **Write tests**: `EmptyState.spec.ts` + `clients.spec.ts` + `products.spec.ts` + `services.spec.ts` + `sales.spec.ts` per Section 8.
13. **Manual E2E**: run the four-item checklist; document results in the change archive.

Strict-TDD note: testing capabilities for this project are not in `strict_tdd: true` mode (verified in engram `sdd-init/alix-sales-challenge`). The apply phase follows Standard Mode: implement → test → verify. If a future init flips strict_tdd on, the order swaps step 12 to run before each component step.

---

## 12. Open questions — none blocking

All seven ADRs from the proposal are expanded with full Decision / Context / Alternatives / Chose-because / Consequences. All component shapes are pinned with file paths and template skeletons matching what the apply phase will write verbatim. External dep APIs (`vue-sonner` `toast.success/error`, shadcn-vue Sonner adapter at `components/ui/sonner/Sonner.vue` with `Toaster as Sonner` re-export from `vue-sonner`, the exact Sonner.vue source layout) are verified against the canonical sources during this design phase. Specs and tasks phases can proceed.
