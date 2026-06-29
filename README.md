# Alix Sales Challenge

> Sales management application — Vue 3 SPA + Laravel API + Postgres, fully dockerized.

A take-home coding challenge built for the AlixPartners Elevation Frontend Engineer (Vue) position. The repo is engineered as a complete dev environment: clone, copy the env file, run one command, and the full stack is up.

## Tech Stack

| Layer | Technology |
|-------|------------|
| Frontend | Vue 3 (Composition API + `<script setup lang="ts">`), Vite 8, TypeScript strict, Pinia, Vue Router, Tailwind v4 (CSS-first), shadcn-vue, AG Grid, AG Charts |
| Fonts | `@fontsource/inter` (400/500/600/700) + `@fontsource/jetbrains-mono` (500) — bundled, no CDN |
| Backend | Laravel 11, PHP 8.4, Sanctum |
| Database | PostgreSQL 16 |
| Container runtime | Docker Compose (hand-rolled, not Sail) |
| Package manager (JS) | pnpm (via corepack) |
| Package manager (PHP) | Composer 2 |

## Prerequisites

- **Docker Desktop** or **OrbStack** running. Nothing else — no local PHP, no local Node, no local Postgres.
- **Ports free on the host**: `5173` (web), `8000` (api), `5433` (db). If any are taken, see Troubleshooting.

## Quick Start

```bash
git clone <repo-url> alix-sales-challenge
cd alix-sales-challenge
cp .env.example .env
docker compose up --build
```

That's it. The first build pulls the base images and installs dependencies (~3–7 minutes depending on bandwidth). Subsequent boots are seconds.

When the stack is up you'll see:
- `db` becomes healthy first (`pg_isready` passes).
- `api` waits for the db, generates `APP_KEY`, runs `php artisan migrate --force`, then `php artisan serve` on `:8000`.
- `web` starts the Vite dev server on `:5173`.

Open `http://localhost:5173` in your browser. You'll see the design-system smoke page (typography samples + color swatch grid) — a throw-away page that proves the design tokens are wired and is removed in the next change (`auth-sanctum`).

## Port Map

| Service | Host port | Container port | URL |
|---------|-----------|----------------|-----|
| `web` (Vite dev server) | 5173 | 5173 | http://localhost:5173 |
| `api` (Laravel) | 8000 | 8000 | http://localhost:8000 |
| `db` (Postgres) | 5433 | 5432 | `psql -h localhost -p 5433 -U alix -d alix` |

Database creds are dev-only — see `.env.example`.

## Demo Credentials

| Email | Password |
|-------|----------|
| `admin@alix.com` | `password` |

> Credentials are hardcoded in `apps/api/database/seeders/DatabaseSeeder.php` for the challenge demo. Do NOT use in production.

## Health Check

```bash
curl http://localhost:8000/api/health
# → {"status":"ok"}
```

## Design Tokens

The design system is **foundational**, not bolted on. From day one, the Vue app is wired to a Material Design 3-aligned token system.

**Source of truth**: [`DESIGN.md`](./DESIGN.md) at the repo root contains the canonical YAML frontmatter (47 color tokens + 8 typography styles + rounded + spacing scales) plus the brand/layout/elevation/component guidance.

**Runtime values**: [`apps/web/src/app.css`](./apps/web/src/app.css) carries the tokens as CSS variables inside a single Tailwind v4 `@theme { ... }` block. Utility classes like `bg-primary`, `text-on-surface`, `rounded-md`, and the semantic `.text-display-lg` / `.text-body-md` / `.text-data-mono` are generated from those tokens.

**Manual translation contract**: values in `DESIGN.md` are **manually transcribed** into `app.css`. There is no build script that parses the YAML. This is a deliberate decision — see "Tradeoffs & Decisions" below. **When you change a token, update both files.** A code review catches drift.

Fonts (Inter + JetBrains Mono) load from `@fontsource` npm packages — never from Google Fonts CDN. The Network tab during local dev should show zero requests to `fonts.googleapis.com` or `fonts.gstatic.com`.

## Project Structure

```
alix-sales-challenge/
├── apps/
│   ├── api/                 # Laravel 11 application
│   │   ├── app/             # Domain code (controllers, services, models)
│   │   ├── bootstrap/       # Laravel 11 minimal bootstrap (app.php with withRouting)
│   │   ├── config/
│   │   ├── database/
│   │   │   └── migrations/  # Schema (users-table from skeleton)
│   │   ├── routes/
│   │   │   └── api.php      # API routes (currently: /api/health)
│   │   └── .env.example     # Laravel-convention env file (also consumed by Docker)
│   └── web/                 # Vue 3 SPA
│       ├── src/
│       │   ├── components/
│       │   │   └── ui/      # shadcn-vue components (added per-feature)
│       │   ├── lib/
│       │   │   └── utils.ts # shadcn cn() helper
│       │   ├── App.vue      # Smoke landing page (throw-away)
│       │   ├── app.css      # Tailwind v4 entry + @theme block (design tokens)
│       │   └── main.ts      # Mounts app, imports @fontsource weights
│       ├── components.json  # shadcn-vue config (created manually — see note below)
│       ├── vite.config.ts   # Vite + Tailwind v4 plugin + Docker HMR config
│       └── package.json
├── docker/
│   ├── api.Dockerfile       # php:8.4-cli-alpine + extensions + composer + entrypoint
│   ├── web.Dockerfile       # node:22-alpine + corepack pnpm + vite dev
│   └── api-entrypoint.sh    # wait-for-db + key:generate + migrate --force + serve
├── docker-compose.yml       # api + web + db services on alix_net bridge
├── .env.example             # Root env file (Compose auto-discovery target)
├── .gitignore               # Blocks AI/SDD tooling, deps, build outputs, .env
├── DESIGN.md                # Canonical design tokens + brand/layout/component guidance
└── README.md                # You are here
```

### Note on `components.json` (shadcn-vue)

`shadcn-vue@2.7.4` CLI does not yet support Tailwind v4 — it validates for a `tailwind.config.{ts,js}` file that doesn't exist in our setup. To unblock the scaffold, `components.json`, `src/components/ui/`, and `src/lib/utils.ts` were created manually with the equivalent output of `pnpm dlx shadcn-vue@latest init`. When the shadcn-vue CLI catches up with Tailwind v4, we'll switch back to running it.

## Troubleshooting

### `Bind for 0.0.0.0:5433 failed: port is already allocated`
Another Postgres is running on `5433` (or another service). Change the host-side port in `docker-compose.yml` under `db.ports`: e.g. `"5434:5432"`. The container port stays `5432`; only the host mapping changes. Reach the db on the new port from your host tools.

### HMR not refreshing on macOS
Docker on macOS does not propagate inotify events through bind-mounts. The web service already sets `CHOKIDAR_USEPOLLING=true` and Vite's `server.watch.usePolling`. If HMR still misbehaves, restart the `web` service: `docker compose restart web`.

### `pg_isready` loop never exits in the api logs
The api entrypoint waits up to 30 seconds for `db` to accept connections. If it times out:
1. Check db logs: `docker compose logs db`.
2. Confirm `DB_USERNAME`/`DB_PASSWORD`/`DB_DATABASE` in `.env` match what the db container expects (`POSTGRES_*` mapping in `docker-compose.yml`).
3. If you renamed the db service, the entrypoint hard-codes `DB_HOST=db` — keep the service name or update the entrypoint.

### Builds are slow / file watching feels sluggish on macOS
The default bind-mount on macOS is consistency `consistent`. For source dirs you can add `:delegated` to relax the consistency model:
```yaml
volumes:
  - ./apps/web:/app:delegated
```
This is documented but not enabled by default — applies to most use cases without trade-offs for dev.

### `npm install` instead of `pnpm install`
Don't — pnpm is enforced via the `packageManager` field in `apps/web/package.json` and corepack. Use `docker compose exec web pnpm install`. The repo intentionally has no `package-lock.json` or `yarn.lock`.

### After a `composer require` or `pnpm add` on the host, the container doesn't see the new dep
Vendor and node_modules live in NAMED volumes (`api_vendor`, `web_node_modules`) so host changes don't reach them. Always install deps from inside the container:
```bash
docker compose exec api composer require <package>
docker compose exec web pnpm add <package>
```

## Teardown

```bash
docker compose down -v
```

The `-v` flag removes named volumes (`db_data`, `api_vendor`, `web_node_modules`) — fully resets the environment. Omit `-v` to preserve the database between boots.

## Tradeoffs & Decisions

Every technical decision below was deliberate and is defensible in an architecture review. Full rationale lives in the planning docs (local, not committed).

### Infrastructure (confirmed 2026-06-26)

- **Hand-rolled `docker-compose.yml`, not Laravel Sail.** Sail wraps Compose behind `./vendor/bin/sail` and hides the technical choices. For a sales challenge the compose file IS the evidence; Sail removes the evidence. Hand-rolled is also more reliable on Apple Silicon and decouples the repo from a Laravel-only workflow.
- **`php artisan serve`, not PHP-FPM + Nginx, not Octane.** Single-process Laravel dev server — analogous to `node server.js` with Express, which matches the candidate's Node background. FPM+Nginx is the prod-grade pattern but adds two processes, a unix socket, and fastcgi config that buy nothing in dev. The README note above documents the prod-swap path.
- **pnpm, not npm or yarn.** Content-addressable global store → fastest installs, lowest disk usage. Strict node_modules layout catches phantom-dependency bugs. Excellent for monorepos. Via corepack so we don't `npm install -g pnpm` in the Dockerfile.
- **Postgres 16-alpine, not 17.** Driver maturity across pdo_pgsql + Laravel + ecosystem tooling. No feature in this project needs 17. Alpine for size + multi-arch.

### Design Tokens (confirmed 2026-06-29)

- **Tailwind v4 CSS-first with `@theme`, not v3 JS config.** v4 moves theme configuration to native CSS via the `@theme` directive — no `tailwind.config.ts` file. Benefits: tokens live in CSS (the language they apply to), runtime-inspectable as CSS variables, smaller config surface, integrates natively with runtime theme switching. v3's JS config is legacy.
- **`@fontsource/*` (npm), not Google Fonts CDN.** Predictable bundle (each weight ~20–30 KB), offline-first, version pinned by `package.json`, tree-shakeable per weight. CDN introduces DNS+TLS round-trips on first paint, fails offline, depends on Google's uptime. Only the weights we use are imported (Inter 400/500/600/700, JetBrains Mono 500).
- **Separate `design-system` spec, not extending `repo-structure`.** Two distinct capabilities = two specs. `repo-structure` answers "where do files live"; `design-system` answers "how do design decisions materialize in the Vue runtime". Cleaner evolution for future changes.
- **Manual translation of `DESIGN.md` YAML → `app.css`, not a build script.** 47 colors + 8 typography styles + 6 rounded + 7 spacing = ~68 stable values. Automation would add a parser + script + npm script + CI check + pre-commit hook + docs — cost outweighs benefit. The drift risk is acknowledged and mitigated by code review. If the system grows to 500+ tokens or multi-theme, a script becomes justified — not today (YAGNI).

## Auth

The app uses **Laravel Sanctum SPA cookies** (stateful, not tokens).

### How the SPA cookie flow works

1. `GET /sanctum/csrf-cookie` — Sanctum sets the `XSRF-TOKEN` cookie (JS-readable).
2. `POST /api/login` — axios sends `X-XSRF-TOKEN` header (auto-read from cookie by axios when `withCredentials: true`). Server sets `laravel_session` cookie (HttpOnly).
3. Subsequent `/api/*` requests carry both cookies; Sanctum recognizes the session.
4. `POST /api/logout` — invalidates the session.

### Vite proxy

In dev, the Vue app at `localhost:5173` calls the API via relative URLs (`/api/*`, `/sanctum/*`). Vite proxies them to `http://api:8000` (Docker DNS). This avoids cross-origin cookie issues that would otherwise cause silent 419 CSRF mismatches.

### Running auth tests

```sh
# Backend (7 PHPUnit feature tests)
docker compose exec api php artisan test --filter=AuthTest

# Frontend (LoginView component test via Vitest)
docker compose exec web pnpm vitest run
```

### Troubleshooting auth

- **419 CSRF mismatch on login** — confirm `GET /sanctum/csrf-cookie` was called before the POST. Check axios `withCredentials: true` is set on the client instance.
- **401 on every `/api/user` after a successful login** — `EnsureFrontendRequestsAreStateful` is not registered. Check `apps/api/bootstrap/app.php` has `$middleware->statefulApi()`.
- **Cookies appear in DevTools but axios doesn't send `X-XSRF-TOKEN` header** — cookies are scoped to `localhost:8000` instead of `localhost:5173`. Use the Vite proxy (already configured) — axios baseURL must be `''` (relative), not `http://localhost:8000`.
- **`SANCTUM_STATEFUL_DOMAINS` not matching** — `.env` must include `localhost:5173` (and ideally `localhost` for tools like Postman).

---

## License

Project-only. Code for evaluation by AlixPartners.
