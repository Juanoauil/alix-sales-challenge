# Tasks: Setup Monorepo + Docker Skeleton

> Source artifacts: `proposal.md`, `specs/dev-environment/spec.md`, `specs/repo-structure/spec.md`, `specs/design-system/spec.md`, `design.md`.
> Order is dependency-respecting: do top to bottom. Each task has a verification step (a command, a file inspection, or a browser check) tied to the spec scenario it satisfies.

---

## 1. Project Bootstrap

- [x] **1.1** Confirm `main` branch exists and the working tree is clean.
  - Verify: `git status` exits 0; `git branch --show-current` returns `main`.
  - Satisfies: `repo-structure / Git Repository State`.

- [x] **1.2** Confirm root-level files already present: `.gitignore`, `README.md`, `DESIGN.md`.
  - Verify: `eza .gitignore README.md DESIGN.md` lists all three.

- [x] **1.3** Create the empty top-level directories that will be populated below.
  - Create: `apps/`, `docker/`.
  - Verify: `eza -d apps docker` lists both.

---

## 2. Laravel API Scaffold (`apps/api/`)

- [x] **2.1** Generate a fresh Laravel 11 application at `apps/api/`.
  - Use `composer create-project laravel/laravel apps/api "^11"` (or `laravel new apps/api` if Laravel installer is present).
  - Verify: `apps/api/artisan` exists; `apps/api/composer.json` declares `laravel/framework: ^11`.
  - Satisfies: `repo-structure / Directory Layout`.

- [x] **2.2** Install Sanctum.
  - Run inside `apps/api/`: `composer require laravel/sanctum`.
  - Verify: `apps/api/composer.json` `require` section includes `laravel/sanctum`.
  - Satisfies: `repo-structure / Laravel Skeleton Completeness — Sanctum is installed`.

- [x] **2.3** Confirm the users-table migration exists from the Laravel skeleton.
  - Verify: `eza apps/api/database/migrations/` shows a file matching `*_create_users_table.php`.
  - Satisfies: `repo-structure / Laravel Skeleton Completeness — Users migration exists`.

- [x] **2.4** Configure Postgres in `apps/api/.env.example` and set Sanctum stateful domain.
  - Edit `apps/api/.env.example`: set `DB_CONNECTION=pgsql`, `DB_HOST=db`, `DB_PORT=5432`, `DB_DATABASE=alix`, `DB_USERNAME=alix`, `DB_PASSWORD=secret`. Add `SANCTUM_STATEFUL_DOMAINS=localhost:5173`.
  - Verify: `bat apps/api/.env.example` shows the lines above.
  - Satisfies: `repo-structure / Gitignore Coverage — .env.example files are tracked`.

- [x] **2.5** Add the health route `GET /api/health` returning JSON `{"status":"ok"}`.
  - Edit `apps/api/routes/api.php` (or `bootstrap/app.php` if Laravel 11 API routing requires enabling): register `Route::get('/health', fn () => response()->json(['status' => 'ok']));`.
  - Ensure API routes file is enabled in `bootstrap/app.php` (`->withRouting(api: __DIR__.'/../routes/api.php', ...)`).
  - Verify: after Docker boot, `curl http://localhost:8000/api/health` returns `200 {"status":"ok"}`.
  - Satisfies: `repo-structure / Laravel Skeleton — Health route is defined` + `dev-environment` health scenario.

---

## 3. Vue Frontend Scaffold (`apps/web/`)

- [x] **3.1** Generate a fresh Vite + Vue 3 + TypeScript project at `apps/web/`.
  - Use `pnpm create vite apps/web --template vue-ts`.
  - Verify: `apps/web/package.json` exists; `apps/web/vite.config.ts` exists; `apps/web/src/main.ts` exists.
  - Satisfies: `repo-structure / Directory Layout` + `repo-structure / Vue Skeleton Completeness`.

- [x] **3.2** Enable TypeScript strict mode.
  - Edit `apps/web/tsconfig.app.json` (or `tsconfig.json`): ensure `"strict": true` is present under `compilerOptions`.
  - Verify: `bat apps/web/tsconfig.app.json | rg '"strict": true'`.
  - Satisfies: `repo-structure / TypeScript strict mode is enabled`.

- [x] **3.3** Install runtime + dev dependencies.
  - Run inside `apps/web/`:
    `pnpm add pinia vue-router @fontsource/inter @fontsource/jetbrains-mono ag-grid-vue3 ag-charts-vue3 shadcn-vue`
    `pnpm add -D tailwindcss@^4 @tailwindcss/vite`
  - Verify: `bat apps/web/package.json` shows ALL declared dependencies; `pnpm-lock.yaml` is present.
  - Satisfies: `repo-structure / Required dependencies are declared` + `repo-structure / pnpm lockfile is present` + `design-system / Tailwind v4 + Vite plugin declared` + `design-system / @fontsource packages installed`.

- [x] **3.4** Verify no `npm` / `yarn` lockfile exists.
  - Verify: `! eza apps/web/package-lock.json apps/web/yarn.lock 2>/dev/null`.
  - Satisfies: `repo-structure / pnpm lockfile is present (negative scenario)`.

- [x] **3.5** Register the Tailwind v4 plugin in Vite config.
  - Edit `apps/web/vite.config.ts`: import `tailwindcss from "@tailwindcss/vite"` and include it inside `plugins: [vue(), tailwindcss()]`.
  - Verify: `rg "@tailwindcss/vite" apps/web/vite.config.ts`.
  - Satisfies: `design-system / Vite config registers the Tailwind plugin`.

- [x] **3.6** Ensure NO legacy Tailwind v3 config file is created.
  - Verify: `! eza apps/web/tailwind.config.ts apps/web/tailwind.config.js 2>/dev/null`.
  - Satisfies: `design-system / No legacy v3 config file is present`.

- [x] **3.7** Initialize shadcn-vue (CLI init only — no components added).
  - Run `pnpm dlx shadcn-vue@latest init` from `apps/web/`. Choose defaults aligned with our setup (Vue, TypeScript, the `app.css` path we'll create in §4, base color resolves to our `--color-primary`).
  - Verify: shadcn-vue config file (e.g. `components.json`) is created under `apps/web/`; `apps/web/src/components/ui/` directory exists (may be empty initially).
  - Satisfies: proposal scope "shadcn-vue initialized".

- [x] **3.8** Configure Vite for Docker hot reload.
  - Edit `apps/web/vite.config.ts` `server` block:
    `server: { host: '0.0.0.0', strictPort: true, watch: { usePolling: true, interval: 300 }, hmr: { host: 'localhost', clientPort: 5173 } }`.
  - Verify: `rg "usePolling" apps/web/vite.config.ts`.
  - Satisfies: `dev-environment` HMR scenarios.

---

## 4. Design Tokens Wiring (`apps/web/src/app.css` + `main.ts`)

- [x] **4.1** Create `apps/web/src/app.css` with the Tailwind entry directive as the first statement.
  - First non-comment line: `@import "tailwindcss";`.
  - Verify: `bat apps/web/src/app.css | head -5` shows `@import "tailwindcss";` as first non-comment line.
  - Satisfies: `design-system / Tailwind entry directive is imported`.

- [x] **4.2** Add the `@theme { ... }` block with ALL 47 M3 color tokens.
  - Faithful transcription from `DESIGN.md` frontmatter `colors:` (every key → `--color-<key>: <hex>;`). See `design.md §13.2` for structure.
  - Group with comments by family (Surface, On-surface, Outline, Tint/Variant, Primary, Secondary, Tertiary, Error, Primary-fixed, Secondary-fixed, Tertiary-fixed, Background).
  - Verify: `rg --count "\-\-color\-" apps/web/src/app.css` returns `47`.
  - Satisfies: `design-system / All M3 color tokens are exposed`.

- [x] **4.3** Add font-family tokens to the `@theme` block.
  - `--font-sans: "Inter", ui-sans-serif, system-ui, sans-serif;`
  - `--font-mono: "JetBrains Mono", ui-monospace, "SF Mono", Menlo, monospace;`
  - Verify: `rg "\-\-font\-sans|\-\-font\-mono" apps/web/src/app.css`.
  - Satisfies: `design-system / All typography styles have @theme tokens (font families part)`.

- [x] **4.4** Add per-style typography tokens for the 8 styles (display-lg, headline-lg/md, body-lg/md/sm, label-md, data-mono).
  - For each: `--font-size-<style>`, `--font-weight-<style>`, `--line-height-<style>`, and `--letter-spacing-<style>` where declared in `DESIGN.md`.
  - Verify: `rg --count "\-\-font\-size\-" apps/web/src/app.css` returns at least `8`.
  - Satisfies: `design-system / All typography styles have @theme tokens (per-style part)`.

- [x] **4.5** Add rounded scale tokens to the `@theme` block.
  - `--radius-sm: 0.125rem;`, `--radius-DEFAULT: 0.25rem;`, `--radius-md: 0.375rem;`, `--radius-lg: 0.5rem;`, `--radius-xl: 0.75rem;`, `--radius-full: 9999px;`.
  - Verify: `rg "\-\-radius\-" apps/web/src/app.css | wc -l` returns `6`.
  - Satisfies: `design-system / Rounded scale tokens exist`.

- [x] **4.6** Add spacing scale tokens to the `@theme` block.
  - `--spacing-xs: 4px;`, `--spacing-sm: 8px;`, `--spacing-md: 16px;`, `--spacing-lg: 24px;`, `--spacing-xl: 32px;`, `--spacing-gutter: 20px;`, `--spacing-container-margin: 32px;`.
  - Verify: `rg "\-\-spacing\-" apps/web/src/app.css | wc -l` returns at least `7`.
  - Satisfies: `design-system / Spacing scale tokens exist`.

- [x] **4.7** Add semantic typography utility classes inside `@layer utilities`.
  - One `.text-<style>` class per typography style (8 total). Each applies font-family + font-size + font-weight + line-height + letter-spacing using the `@theme` variables.
  - Verify: `rg "\.text\-(display\-lg|headline\-lg|headline\-md|body\-lg|body\-md|body\-sm|label\-md|data\-mono)" apps/web/src/app.css | wc -l` returns `8`.
  - Satisfies: `design-system / Semantic typography utility classes exist`.

- [x] **4.8** Import `app.css` and the exact `@fontsource` weights in `apps/web/src/main.ts`.
  - First import: `import "./app.css";`.
  - Followed by:
    `import "@fontsource/inter/400.css";`
    `import "@fontsource/inter/500.css";`
    `import "@fontsource/inter/600.css";`
    `import "@fontsource/inter/700.css";`
    `import "@fontsource/jetbrains-mono/500.css";`
  - Verify: `rg "@fontsource" apps/web/src/main.ts | wc -l` returns `5`.
  - Verify: `! rg "italic|@fontsource/inter/(100|200|300|800|900)" apps/web/src/main.ts`.
  - Satisfies: `design-system / Only the required weights are imported`.

- [x] **4.9** Verify no Google Fonts reference exists anywhere.
  - Verify: `! rg -i "fonts\.googleapis|fonts\.gstatic" apps/web/`.
  - Satisfies: `design-system / No Google Fonts CDN is referenced`.

---

## 5. Smoke Landing Page

- [x] **5.1** Replace the Vite default `apps/web/src/App.vue` with the smoke page.
  - The page renders:
    - One element per typography style with the style name as text: `<p class="text-display-lg">display-lg sample</p>` (8 elements total).
    - A 6-cell swatch grid for `primary`, `secondary`, `tertiary`, `error`, `surface`, `outline`. Each swatch uses the `bg-<token>` utility and labels itself in contrast text.
    - Page title: "Alix Sales".
  - First line of the file: `<!-- smoke / throw-away — removed in auth-sanctum -->`.
  - Verify: open `apps/web/src/App.vue` in editor; visually inspect rendered page after Docker boot.
  - Satisfies: `design-system / Typography samples render`, `design-system / Color swatch grid renders`, `design-system / Page is removed signal`, and the proposal success criterion "renders an Alix Sales placeholder page".

- [x] **5.2** Remove the default Vite `HelloWorld.vue` and any other scaffolded sample components if they conflict.
  - Verify: `eza apps/web/src/components/` shows only `ui/` (from shadcn init) or is empty.

---

## 6. Docker Infrastructure

- [x] **6.1** Author `docker/api.Dockerfile` per `design.md §6` (single-stage, php:8.4-cli-alpine, extensions, composer, entrypoint).
  - Pinned base: `FROM php:8.4-cli-alpine`.
  - Verify: `bat docker/api.Dockerfile | rg "FROM php:8.4-cli-alpine"`.
  - Satisfies: `repo-structure / Base Image Version Pinning`.

- [x] **6.2** Author `docker/web.Dockerfile` per `design.md §6` (single-stage, node:22-alpine, corepack pnpm, install, CMD `pnpm dev --host 0.0.0.0`).
  - Pinned base: `FROM node:22-alpine`.
  - Verify: `bat docker/web.Dockerfile | rg "FROM node:22-alpine"`.

- [x] **6.3** Author `docker/api-entrypoint.sh` per `design.md §4` pseudocode.
  - Steps: wait pg_isready (30 iterations × 1s), generate `APP_KEY` if missing, `php artisan migrate --force`, `exec php artisan serve --host=0.0.0.0 --port=8000`.
  - Make executable: chmod is handled inside the Dockerfile after COPY.
  - Verify: `bat docker/api-entrypoint.sh | rg "pg_isready|artisan migrate|artisan serve"`.
  - Satisfies: `dev-environment` migration + boot scenarios.

- [x] **6.4** Author `docker-compose.yml` per `design.md §7` (three services, three named volumes, one bridge network, all healthchecks, all depends_on, all env_file).
  - Pinned db image: `image: postgres:16-alpine`.
  - Verify: `bat docker-compose.yml | rg "postgres:16-alpine"`.
  - Satisfies: `repo-structure / Base Image Version Pinning` + `dev-environment` boot/network/health scenarios.

- [x] **6.5** Author root `.env.example` per `design.md §8` template (APP_*, DB_*, SANCTUM_STATEFUL_DOMAINS, VITE_API_URL).
  - Verify: `bat .env.example | rg "VITE_API_URL=http://localhost:8000"`.

- [x] **6.6** Update root `.gitignore` to cover `.env`, `vendor/`, `node_modules/`, build outputs (`apps/web/dist/`, `apps/api/public/build/`).
  - Verify: `rg "^\.env$|^vendor/|^node_modules/" .gitignore`.
  - Verify: `rg "apps/web/dist|apps/api/public/build" .gitignore`.
  - Satisfies: `repo-structure / Gitignore Coverage` (all four scenarios).

---

## 7. Validation (manual smoke + scenario coverage)

- [x] **7.1** Copy `.env.example` to `.env`. Run `docker compose up --build` from repo root.
  - Verify: all three services reach `healthy` (or `running` for `db` once `pg_isready` passes). No error in logs.
  - Satisfies: `dev-environment` single-command boot.
  - Outcome: PASS round 8. db Healthy, api Started + entrypoint passed (pg_isready → APP_KEY → migrate → artisan serve), web Vite ready in 226ms.

- [x] **7.2** `curl http://localhost:8000/api/health` returns `200` with `{"status":"ok"}`.
  - Satisfies: `dev-environment` health endpoint + proposal success criterion.
  - Outcome: PASS — `{"status":"ok"}` HTTP 200.

- [x] **7.3** Open `http://localhost:5173` in a browser.
  - Verify: the smoke landing page renders with the 8 typography samples and 6-color swatch grid.
  - Verify in DevTools Console: no errors.
  - Satisfies: `dev-environment` Vue placeholder page + `design-system / Smoke Page Validates Tokens End-to-End`.
  - Outcome: PASS — user-verified visually; all 8 typography samples + 6 swatches render with correct M3 colors.

- [x] **7.4** Open DevTools Network tab, hard-reload the page (Cmd+Shift+R).
  - Verify: NO requests to `fonts.googleapis.com` or `fonts.gstatic.com`.
  - Verify: font requests resolve to `localhost:5173/...` (same-origin).
  - Satisfies: `design-system / Fonts load from the local bundle in the browser`.
  - Outcome: PASS — user-verified.

- [x] **7.5** Inspect an element using `bg-primary` in DevTools.
  - Verify: computed `background-color` equals `rgb(0, 52, 127)` (hex `#00347f`).
  - Inspect an element using `font-sans` → computed `font-family` lists `Inter` first.
  - Inspect an element using `font-mono` → computed `font-family` lists `JetBrains Mono` first.
  - Inspect `rounded-md` element → computed `border-radius` is `0.375rem` (`6px`).
  - Inspect `.text-body-md` element → computed `font-size: 14px`, `line-height: 20px`, `font-family` contains `Inter`.
  - Satisfies: `design-system` runtime scenarios for color/typography/rounded/font-family.
  - Outcome: PASS — user-verified (colors match exactly, Inter visible in sans, JetBrains Mono visible in data-mono).

- [x] **7.6** Edit `apps/web/src/App.vue` (change a sample text). Save.
  - Verify: browser updates within 2 seconds without full reload (HMR overlay or just patched DOM).
  - Satisfies: `dev-environment` Vite HMR + proposal success criterion.
  - Outcome: PASS — user-verified.

- [x] **7.7** Edit `apps/api/routes/api.php` to change the health JSON (e.g. add `"hot_reload_test":"v1.0"`). Save.
  - Verify: `curl http://localhost:8000/api/health` on the next call returns the updated payload — no rebuild, no restart.
  - Satisfies: `dev-environment` artisan-serve hot reload + proposal success criterion.
  - Outcome: PASS — added `hot_reload_test:"v1.0"`, curl returned `{"status":"ok","hot_reload_test":"v1.0"}` next request; reverted afterwards.

- [x] **7.8** Tear down: `docker compose down -v`.
  - Verify: containers removed; named volumes (`db_data`, `api_vendor`, `web_node_modules`) removed (run `docker volume ls` and confirm none of those remain).
  - Satisfies: `dev-environment` clean teardown + proposal success criterion.
  - Outcome: PASS — 3 containers stopped + removed, 3 volumes removed, alix_net network removed.

---

## 8. README Completion

- [x] **8.1** Populate `README.md` per `design.md §9` outline.
  - Sections: Project Overview, Tech Stack, Prerequisites, Quick Start, Port Map (5173/8000/5433), Demo Credentials (placeholder), Troubleshooting (≥4 entries: port collision, HMR macOS, pg_isready loop, slow watching), Project Structure, Tradeoffs & Decisions (mentions all four infra tradeoffs A-D).
  - Verify: `bat README.md | rg "docker compose up --build"`.
  - Verify: `bat README.md | rg "5173|8000|5433"`.
  - Verify: `bat README.md | rg "Prerequisites|Troubleshooting"`.
  - Satisfies: `repo-structure / README Content` (all four scenarios).

- [x] **8.2** Add the "Design Tokens" section to `README.md`.
  - Reference `DESIGN.md` as canonical source.
  - State explicitly: values are manually transcribed into `apps/web/src/app.css` (no build script).
  - Instruct contributors to update BOTH `DESIGN.md` and `app.css` when changing a token.
  - Verify: `bat README.md | rg "Design Tokens|DESIGN\.md"`.
  - Satisfies: `design-system / README Documents the Design Tokens Contract`.

- [x] **8.3** Mention the 8 design-tokens tradeoffs (E-H) briefly in the "Tradeoffs & Decisions" section.
  - One line each: Tailwind v4 CSS-first, @fontsource over CDN, separate design-system spec, manual YAML→CSS translation.
  - Verify: `bat README.md | rg "Tailwind v4|fontsource|design-system"`.

---

## 9. Final State Update

- [x] **9.1** Update `openspec/changes/setup-monorepo-docker/state.yaml`: set `tasks.status: complete`, add `confirmed_at: 2026-06-29`.
- [x] **9.2** Persist the final state of all four artifacts (proposal/spec/design/tasks) to engram with their respective topic keys (upsert behavior).
- [x] **9.3** Stop. Do NOT commit. Do NOT open a PR. Hand back to user for review.

---

## Notes for `sdd-apply`

- Tasks 2.1 and 3.1 require network access (composer + pnpm) — run only after confirming the dev machine is online.
- Tasks 2.5 (health route) and 5.1 (smoke page) are the only files in this change with non-mechanical content; the rest is configuration following the design.
- The smoke landing page WILL be deleted in `auth-sanctum`; do not invest in its polish beyond what spec §Smoke Page demands.
- If `pnpm create vite` (3.1) or `composer create-project` (2.1) prompts interactively, prefer non-interactive flags (`pnpm create vite apps/web --template vue-ts -- --silent` if available, or pre-answer with flags).
- Strict TDD Mode is DISABLED for this project (see `sdd-init/alix-sales-challenge`). Standard mode: implement, then manually verify per §7.
