# Design System Specification

## Purpose

Defines the observable contract between `DESIGN.md` (canonical token source) and the runtime Vue application (`apps/web/`).
Covers the Tailwind v4 setup, the `@theme` block that exposes colors / typography / rounded / spacing tokens, the font-loading strategy via `@fontsource`, and the smoke landing page used to validate the system end-to-end.
Does NOT prescribe component implementations — those land in later changes (`auth-sanctum`, `entities-crud`, `sales-listing`, `dashboard`).

## Requirements

### Requirement: Token Source Contract

`DESIGN.md` at the repository root MUST be the canonical source of truth for all design tokens. The values exposed at runtime in `apps/web/src/app.css` MUST be a faithful manual transcription of the `DESIGN.md` frontmatter.

#### Scenario: DESIGN.md exists at the repo root

- GIVEN the repository has been cloned to a clean directory
- WHEN the root directory is inspected
- THEN `DESIGN.md` MUST be present
- AND `DESIGN.md` MUST contain a YAML frontmatter block with the top-level keys `colors`, `typography`, `rounded`, and `spacing`

#### Scenario: Token values in app.css match DESIGN.md

- GIVEN `DESIGN.md` declares a token value (color, typography style, rounded radius, or spacing step)
- WHEN `apps/web/src/app.css` is inspected
- THEN the corresponding CSS variable inside `@theme` MUST match the value declared in `DESIGN.md`
- AND any divergence MUST be documented inline in `app.css` as a code comment explaining why

---

### Requirement: Tailwind v4 Installation

The `apps/web/` package MUST use Tailwind v4 wired through the official Vite plugin. There MUST be no `tailwind.config.ts` or `tailwind.config.js` file — configuration lives in CSS via `@theme`.

#### Scenario: Tailwind v4 and Vite plugin are declared as dependencies

- GIVEN `apps/web/package.json` is inspected
- WHEN the `dependencies` and `devDependencies` sections are read
- THEN `tailwindcss` MUST be declared at version `^4` (or any equivalent v4 semver range)
- AND `@tailwindcss/vite` MUST be declared

#### Scenario: Vite config registers the Tailwind plugin

- GIVEN `apps/web/vite.config.ts` is inspected
- WHEN the file content is read
- THEN the file MUST import the `@tailwindcss/vite` plugin
- AND the plugin MUST be invoked inside the `plugins` array of the Vite config

#### Scenario: No legacy v3 config file is present

- GIVEN `apps/web/` is inspected
- WHEN the directory listing is read
- THEN neither `tailwind.config.ts` nor `tailwind.config.js` MUST be present

#### Scenario: Tailwind entry directive is imported

- GIVEN `apps/web/src/app.css` is inspected
- WHEN the file content is read
- THEN the first non-comment statement MUST be `@import "tailwindcss";`

---

### Requirement: Color Tokens Exposure

All 47 Material Design 3 color tokens declared in `DESIGN.md` MUST be exposed as CSS variables under a single `@theme` block in `apps/web/src/app.css`. Each color MUST follow the Tailwind v4 naming convention (`--color-<name>`).

#### Scenario: All M3 color tokens are exposed

- GIVEN `apps/web/src/app.css` is inspected
- WHEN the `@theme` block is read
- THEN ALL of the following 47 CSS variables MUST be defined with the values from `DESIGN.md`:
  - Surface family (8): `--color-surface`, `--color-surface-dim`, `--color-surface-bright`, `--color-surface-container-lowest`, `--color-surface-container-low`, `--color-surface-container`, `--color-surface-container-high`, `--color-surface-container-highest`
  - On-surface family (4): `--color-on-surface`, `--color-on-surface-variant`, `--color-inverse-surface`, `--color-inverse-on-surface`
  - Outline family (2): `--color-outline`, `--color-outline-variant`
  - Tint / Variant (2): `--color-surface-tint`, `--color-surface-variant`
  - Primary family (5): `--color-primary`, `--color-on-primary`, `--color-primary-container`, `--color-on-primary-container`, `--color-inverse-primary`
  - Secondary family (4): `--color-secondary`, `--color-on-secondary`, `--color-secondary-container`, `--color-on-secondary-container`
  - Tertiary family (4): `--color-tertiary`, `--color-on-tertiary`, `--color-tertiary-container`, `--color-on-tertiary-container`
  - Error family (4): `--color-error`, `--color-on-error`, `--color-error-container`, `--color-on-error-container`
  - Primary-fixed family (4): `--color-primary-fixed`, `--color-primary-fixed-dim`, `--color-on-primary-fixed`, `--color-on-primary-fixed-variant`
  - Secondary-fixed family (4): `--color-secondary-fixed`, `--color-secondary-fixed-dim`, `--color-on-secondary-fixed`, `--color-on-secondary-fixed-variant`
  - Tertiary-fixed family (4): `--color-tertiary-fixed`, `--color-tertiary-fixed-dim`, `--color-on-tertiary-fixed`, `--color-on-tertiary-fixed-variant`
  - Background (2): `--color-background`, `--color-on-background`
- AND no token MUST be omitted
- NOTE: `--color-scrim` and `--color-shadow` from the full M3 palette are intentionally NOT included — `DESIGN.md` does not declare them. If the design language adds them later, this requirement and the count update together.

#### Scenario: Tailwind color utilities resolve to the tokens

- GIVEN the Vite dev server is running and the smoke page is loaded
- WHEN an element using the utility class `bg-primary` is inspected in the browser
- THEN its computed `background-color` MUST equal the value of `--color-primary` (`#00347f`)
- AND an element using `text-on-surface` MUST have `color` equal to `--color-on-surface` (`#191c1e`)

---

### Requirement: Typography Tokens Exposure

All 8 typography styles declared in `DESIGN.md` MUST be exposed both as font-related `@theme` tokens AND as semantic utility classes in `apps/web/src/app.css`.

#### Scenario: All typography styles have @theme tokens

- GIVEN `apps/web/src/app.css` is inspected
- WHEN the `@theme` block is read
- THEN font-family tokens MUST include `--font-sans` (Inter) and `--font-mono` (JetBrains Mono)
- AND for EACH of the 8 typography styles (`display-lg`, `headline-lg`, `headline-md`, `body-lg`, `body-md`, `body-sm`, `label-md`, `data-mono`) the following MUST be derivable: font-family, font-size, font-weight, line-height, and letter-spacing (where declared in `DESIGN.md`)

#### Scenario: Semantic typography utility classes exist

- GIVEN `apps/web/src/app.css` is inspected
- WHEN the file content is read
- THEN utility class selectors MUST exist for each of the 8 styles using the pattern `.text-<style-name>` (e.g. `.text-display-lg`, `.text-body-md`, `.text-data-mono`)
- AND each class MUST apply the font-family, font-size, font-weight, line-height, and letter-spacing values declared for that style in `DESIGN.md`

#### Scenario: Typography utility renders correctly

- GIVEN the Vite dev server is running and the smoke page is loaded
- WHEN an element using `.text-body-md` is inspected in the browser
- THEN its computed `font-family` MUST contain `Inter`
- AND its computed `font-size` MUST be `14px`
- AND its computed `line-height` MUST be `20px`

---

### Requirement: Rounded & Spacing Tokens Exposure

The rounded scale and spacing scale declared in `DESIGN.md` MUST be exposed as `@theme` tokens in `apps/web/src/app.css`.

#### Scenario: Rounded scale tokens exist

- GIVEN `apps/web/src/app.css` is inspected
- WHEN the `@theme` block is read
- THEN the following `--radius-*` (or Tailwind v4 equivalent `--rounded-*`) tokens MUST be defined with values from `DESIGN.md`:
  - `sm` → `0.125rem`
  - `DEFAULT` → `0.25rem`
  - `md` → `0.375rem`
  - `lg` → `0.5rem`
  - `xl` → `0.75rem`
  - `full` → `9999px`

#### Scenario: Spacing scale tokens exist

- GIVEN `apps/web/src/app.css` is inspected
- WHEN the `@theme` block is read
- THEN the following `--spacing-*` tokens MUST be defined with values from `DESIGN.md`:
  - `xs` → `4px`
  - `sm` → `8px`
  - `md` → `16px`
  - `lg` → `24px`
  - `xl` → `32px`
  - `gutter` → `20px`
  - `container-margin` → `32px`

#### Scenario: Tailwind utilities resolve to the rounded values

- GIVEN the Vite dev server is running and the smoke page is loaded
- WHEN an element using `rounded-md` is inspected in the browser
- THEN its computed `border-radius` MUST be `0.375rem` (or `6px`)

---

### Requirement: Font Loading via @fontsource

Fonts MUST be loaded from `@fontsource` npm packages with the weights actually used in the design system, NOT from a CDN.

#### Scenario: @fontsource packages are installed

- GIVEN `apps/web/package.json` is inspected
- WHEN the `dependencies` section is read
- THEN `@fontsource/inter` MUST be declared
- AND `@fontsource/jetbrains-mono` MUST be declared

#### Scenario: Only the required weights are imported

- GIVEN `apps/web/src/main.ts` is inspected
- WHEN the import statements are read
- THEN the file MUST import EXACTLY `@fontsource/inter/400.css`, `@fontsource/inter/500.css`, `@fontsource/inter/600.css`, and `@fontsource/inter/700.css`
- AND the file MUST import EXACTLY `@fontsource/jetbrains-mono/500.css`
- AND NO `@fontsource/inter/*-italic.css` or other unused weight files MUST be imported

#### Scenario: No Google Fonts CDN is referenced

- GIVEN the application source code (`apps/web/src/**`, `apps/web/index.html`) is inspected
- WHEN all `<link>` tags, `@import` statements, and `url()` references are read
- THEN no reference to `fonts.googleapis.com` or `fonts.gstatic.com` MUST be present

#### Scenario: Fonts load from the local bundle in the browser

- GIVEN the Vite dev server is running and the smoke page is loaded
- WHEN the browser DevTools Network tab is inspected
- THEN font requests MUST originate from the local dev server (e.g. `localhost:5173/@fs/...`)
- AND no font request MUST go to `fonts.googleapis.com` or `fonts.gstatic.com`

---

### Requirement: Font Family Resolution

The Tailwind utilities `font-sans` and `font-mono` MUST resolve to Inter and JetBrains Mono respectively.

#### Scenario: font-sans resolves to Inter

- GIVEN the Vite dev server is running and the smoke page is loaded
- WHEN an element using the utility class `font-sans` is inspected in the browser
- THEN its computed `font-family` MUST list `Inter` as the first family in the stack

#### Scenario: font-mono resolves to JetBrains Mono

- GIVEN the Vite dev server is running and the smoke page is loaded
- WHEN an element using the utility class `font-mono` is inspected in the browser
- THEN its computed `font-family` MUST list `JetBrains Mono` as the first family in the stack

---

### Requirement: Smoke Page Validates Tokens End-to-End

The default landing page (`apps/web/src/App.vue` or `apps/web/src/views/Home.vue`) MUST render a minimal visual proof that the design system is wired correctly. This page is throw-away and will be removed in `auth-sanctum`.

#### Scenario: Typography samples render

- GIVEN the application is running at `http://localhost:5173`
- WHEN the landing page is loaded in the browser
- THEN one visible text sample MUST appear for EACH of the 8 typography styles, with its style name as the rendered text (e.g. "display-lg sample", "body-md sample")
- AND each sample MUST visually apply the correct font, size, weight, and line-height per `DESIGN.md`

#### Scenario: Color swatch grid renders

- GIVEN the application is running at `http://localhost:5173`
- WHEN the landing page is loaded in the browser
- THEN a swatch grid MUST be visible containing AT LEAST 6 swatches: `primary`, `secondary`, `tertiary`, `error`, `surface`, `outline`
- AND each swatch MUST use the matching `bg-*` Tailwind utility and label itself with the token name in legible contrast text

#### Scenario: Page is removed signal

- GIVEN the landing page is rendered
- WHEN a code comment in the Vue component is inspected
- THEN a comment MUST mark the file as "smoke / throw-away — removed in auth-sanctum"

---

### Requirement: README Documents the Design Tokens Contract

The `README.md` MUST contain a "Design Tokens" section that explains the source-of-truth contract and the manual-translation policy.

#### Scenario: Design Tokens section exists

- GIVEN `README.md` is inspected
- WHEN the document is read
- THEN a section titled "Design Tokens" (or equivalent) MUST be present
- AND it MUST reference `DESIGN.md` as the canonical source
- AND it MUST state that values are manually transcribed into `apps/web/src/app.css` (no build script)
- AND it MUST instruct contributors to update both `DESIGN.md` and `app.css` when changing a token
