# Proposal: Setup Monorepo + Docker Skeleton

## Intent

Bootstrap the repo so every subsequent change (auth, CRUDs, sales, dashboard) has a working substrate. Without this, no feature work can run end-to-end. A reviewer must be able to clone, run `docker compose up --build`, and reach both the Vue page and the Laravel health endpoint with zero local setup beyond Docker.

The scaffolding also wires the **design system tokens** (colors, typography, rounded scale, spacing scale) into the Vue app from the very first commit. Design tokens are foundational, not deferred — a senior frontend stack ships with a design system in place, not bolted on later. The canonical source for tokens is `DESIGN.md` at the repo root (M3-aligned color palette, Inter + JetBrains Mono typography, 8px linear spacing, soft 4px roundedness). These are translated once into `apps/web/src/app.css` and exposed via Tailwind v4 `@theme` directives.

## Scope

### In Scope
- Monorepo layout: `apps/api/` (Laravel), `apps/web/` (Vue 3 + Vite), `docker/` (Dockerfiles + nginx config), `docker-compose.yml` at root.
- Laravel skeleton with Sanctum installed, `User` model + users-table migration only, health route `GET /api/health` returning JSON 200.
- Vue 3 + Vite + TypeScript strict skeleton with Pinia, Vue Router, Tailwind v4, shadcn-vue initialized, AG Grid + AG Charts installed (NOT used yet).
- Three services in `docker compose`: `api` (Laravel `php artisan serve` on port 8000), `web` (Vite dev with HMR), `db` (Postgres 16).
- Hot reload working for both `api` (volume mount; `artisan serve` re-reads PHP files per request) and `web` (Vite HMR over the host).
- `.env.example` for `api` and `web`, both checked in; `.env` gitignored.
- `README.md` with prerequisites, single-command boot, port map, and troubleshooting.

#### Design Tokens (foundational, added 2026-06-29)
- **Tailwind v4** installed in `apps/web` via the official Vite plugin (`@tailwindcss/vite`).
- **`apps/web/src/app.css`** authored as the single CSS entry point, containing:
  - `@import "tailwindcss";` directive
  - `@theme { ... }` block exposing all 47 M3 color tokens from `DESIGN.md` as CSS variables (e.g. `--color-primary`, `--color-on-surface`, `--color-error-container`).
  - Typography utilities mapped from the 8 typography styles in `DESIGN.md` (`display-lg`, `headline-lg/md`, `body-lg/md/sm`, `label-md`, `data-mono`) — exposed both as `@theme` font-family/size/weight/line-height tokens AND as semantic utility classes (e.g. `.text-display-lg`).
  - Rounded scale (`sm`, `DEFAULT`, `md`, `lg`, `xl`, `full`) and spacing scale (`xs`, `sm`, `md`, `lg`, `xl`, `gutter`, `container-margin`) as `@theme` tokens.
- **`@fontsource/inter`** installed and imported with weights **400, 500, 600, 700** only.
- **`@fontsource/jetbrains-mono`** installed and imported with weight **500** only.
- Tailwind theme wired so utility classes resolve: `font-sans` → Inter, `font-mono` → JetBrains Mono.
- A throw-away `App.vue` landing page that renders one sample of each typography style and a small swatch grid of the primary semantic colors — pure smoke test, removed in `auth-sanctum`.

### Out of Scope
- Login screen, auth flow, registration — deferred to `auth-sanctum`.
- Clients/Products/Services/Sales entities, migrations, seeders — later changes.
- Any AG Grid / AG Charts usage — only dependency install.
- CI/CD, production Dockerfiles, deployment.
- shadcn-vue component implementations beyond the initial CLI init (components are pulled per-feature in later changes).
- Dark theme — `DESIGN.md` describes a single light palette; dark mode is a future concern.

## Capabilities

### New Capabilities
- `dev-environment`: Single-command Docker Compose stack (api + web + db) with hot reload, health endpoint, and skeleton landing page.
- `design-system`: Design tokens (colors, typography, rounded, spacing, fonts) wired into the Vue app from day one. Source of truth is `DESIGN.md`; runtime values live in `apps/web/src/app.css` via Tailwind v4 `@theme`.

### Modified Capabilities
- None.

## Approach

Hand-rolled `docker-compose.yml` (not Sail) using official `php:8.4-cli-alpine` + `node:22-alpine` + `postgres:16-alpine` base images. The api container runs `php artisan serve --host=0.0.0.0 --port=8000` (single-process Laravel dev server — analogous to `node server.js` with Express). Vite dev server runs inside the `web` container with the project mounted as a volume and `--host 0.0.0.0` for HMR through Docker. pnpm as the JS package manager.

**Design tokens approach.** Tailwind v4 is CSS-first: the design system lives in `apps/web/src/app.css` inside a single `@theme` block. There is no `tailwind.config.ts` (legacy v3 pattern). The `DESIGN.md` frontmatter (YAML) is the canonical documentation; values are **manually transcribed once** into `app.css` (47 colors + 8 typography styles + rounded + spacing scales). No build script parses the YAML — that would be over-engineering for tokens that change rarely; the redundancy is acceptable. Fonts come from **`@fontsource`** npm packages (not Google Fonts CDN), imported with selective weights to keep bundle predictable. Inter is the system sans, JetBrains Mono is the system mono (used for currency, IDs, SKU codes — data alignment in tables).

## Affected Areas

| Area | Impact | Description |
|------|--------|-------------|
| `apps/api/` | New | Laravel skeleton + Sanctum + health route |
| `apps/web/` | New | Vue 3 + Vite + TS + Pinia + Tailwind v4 + shadcn-vue |
| `apps/web/src/app.css` | New | CSS entry point with `@theme` block (47 colors + typography + rounded + spacing from `DESIGN.md`) |
| `apps/web/src/main.ts` | New | Imports `app.css` and `@fontsource` font weights |
| `apps/web/package.json` | New | Includes `@fontsource/inter`, `@fontsource/jetbrains-mono`, `tailwindcss@^4`, `@tailwindcss/vite` |
| `apps/web/vite.config.ts` | New | Registers `@tailwindcss/vite` plugin |
| `docker/` | New | `api.Dockerfile`, `web.Dockerfile` (no nginx.conf — `artisan serve` is single-process) |
| `docker-compose.yml` | New | Root orchestration file |
| `DESIGN.md` | Referenced | Source of truth for the design tokens — manual translation target |
| `README.md` | Modified | Setup, run, ports, troubleshooting, design tokens section pointing to `DESIGN.md` |
| `.gitignore` | Modified | Add `.env`, `vendor/`, `node_modules/`, build outputs |

## Risks

| Risk | Likelihood | Mitigation |
|------|------------|------------|
| ARM-Mac image compatibility | Med | Pin `linux/arm64`-aware official images; smoke-test on Apple Silicon |
| Vite HMR fails over Docker volume | Med | Use polling fallback (`CHOKIDAR_USEPOLLING`) and `--host 0.0.0.0` |
| Postgres port 5432 collision on host | Low | Expose to `5433:5432` on host; document |
| Hot-reload perf via mounted volumes | Med | Mount only source dirs; cache `vendor/` + `node_modules/` in named volumes |
| PHP/Node base image bloat | Low | Use `-alpine` / `-slim` variants |
| `@fontsource` bundle bloat | Low | Import only required weights (Inter 400/500/600/700 + JetBrains Mono 500); each woff2 file is ~20-30 KB |
| `DESIGN.md` ↔ `app.css` drift over time | Med | Document the manual-translation contract in README; future change can introduce a script if scale demands it |
| Tailwind v4 still maturing | Low | v4 is stable as of 2025; CSS-first approach is the official path going forward |

## Rollback Plan

This is the first change. Rollback = delete `apps/`, `docker/`, `docker-compose.yml`, revert `.gitignore` and `README.md`. Run `git restore .` and `git clean -fd` from a clean checkout of the prior commit. No data, no migrations applied yet — safe to wipe.

## Dependencies

- Docker Desktop / OrbStack installed on the reviewer's machine.
- Ports 5173 (web), 8000 (api), 5433 (db) available on host.

## Tradeoffs — Confirmed (Infrastructure, 2026-06-26)

All four tradeoffs were reviewed and CONFIRMED by the user on 2026-06-26.

- **A — Hand-rolled `docker-compose.yml` (not Sail)**. CONFIRMED. The compose file IS the evidence reviewers evaluate; Sail hides it behind a wrapper, doesn't show technical judgment, couples the repo to Laravel, and limits control over PHP version / extensions / layer caching. Hand-rolled is also more reliable on ARM-Mac.
- **B — `php artisan serve` (not PHP-FPM + Nginx, not Octane)**. CONFIRMED. Single-process Laravel dev server analogous to `node server.js` with Express — matches the candidate's Node.js/Express experience and is defensible from that angle. PHP-FPM + Nginx is the production-grade pattern but adds complexity (unix sockets, fastcgi, two processes) that is out of scope for a dev environment in a challenge. README will document "for prod, switch the Dockerfile target to PHP-FPM + Nginx or Octane".
- **C — pnpm**. CONFIRMED. Content-addressable store, fast, lockfile-friendly, ideal for monorepos.
- **D — Postgres 16-alpine**. CONFIRMED. Driver maturity, stable, no feature need for 17.

## Tradeoffs — Confirmed (Design Tokens, 2026-06-29)

All four tradeoffs were reviewed and CONFIRMED by the user on 2026-06-29.

- **E — Tailwind v4 CSS-first with `@theme` directive (not v3 with JS config)**. CONFIRMED. v4 is the current generation; tokens live in native CSS instead of a TypeScript config file, which reduces config surface and integrates seamlessly with runtime CSS variables. Defense in interview: "elegí v4 porque mueve la config a CSS nativo, lo que reduce el surface de configuración y se integra mejor con CSS variables del runtime". v3's JS config is legacy.
- **F — `@fontsource/*` (npm packages) (not Google Fonts CDN `<link>`)**. CONFIRMED. Predictable bundle size, offline-first, pinned version, tree-shakeable by weight. CDN introduces DNS latency, fails offline, leaves the project vulnerable to upstream changes by Google. Only the weights actually used are imported (Inter 400/500/600/700 + JetBrains Mono 500) — keeps bundle small.
- **G — Separate spec `design-system` (not extending `repo-structure`)**. CONFIRMED. `repo-structure` defines "the monorepo looks like this"; `design-system` defines "design decisions materialize like this in the Vue app". Distinct domains → distinct specs. Cleaner separation of concerns; each spec has a single responsibility.
- **H — Manual translation of `DESIGN.md` YAML → `apps/web/src/app.css` (not a build script that parses the YAML)**. CONFIRMED. YAGNI for 47 colors + 8 typography styles that change once in a blue moon. `DESIGN.md` stays the canonical documentation; `app.css` carries the runtime values. The drift risk is acknowledged and documented. If future scale demands automation, a script is justified then — not today.

## Success Criteria

### Infrastructure
- [ ] `git clone && docker compose up --build` brings up all three services with no manual steps.
- [ ] `http://localhost:5173` renders an "Alix Sales" placeholder page.
- [ ] `curl http://localhost:8000/api/health` returns `{"status":"ok"}` with HTTP 200.
- [ ] Editing `apps/web/src/App.vue` hot-reloads in the browser within 2s.
- [ ] Editing `apps/api/routes/api.php` is reflected on the next request without rebuild (artisan serve re-reads files per request).
- [ ] `docker compose down -v` cleanly removes containers and volumes.
- [ ] README documents the exact commands and ports.

### Design Tokens
- [ ] `apps/web/src/app.css` exposes all 47 M3 color tokens from `DESIGN.md` as `@theme` CSS variables.
- [ ] All 8 typography styles (`display-lg`, `headline-lg/md`, `body-lg/md/sm`, `label-md`, `data-mono`) are available as Tailwind utilities AND as `@theme` font tokens.
- [ ] Rounded scale (`sm`/`DEFAULT`/`md`/`lg`/`xl`/`full`) and spacing scale (`xs`/`sm`/`md`/`lg`/`xl`/`gutter`/`container-margin`) match the values in `DESIGN.md`.
- [ ] Inter and JetBrains Mono load from `@fontsource` (zero Google Fonts CDN calls in DevTools Network tab).
- [ ] `font-sans` utility resolves to Inter; `font-mono` resolves to JetBrains Mono.
- [ ] The smoke landing page renders one sample of each of the 8 typography styles correctly and a swatch grid of the primary semantic colors (`primary`, `secondary`, `tertiary`, `error`, `surface`, `outline`).
- [ ] README has a "Design Tokens" section pointing to `DESIGN.md` and explaining the manual-translation contract.
