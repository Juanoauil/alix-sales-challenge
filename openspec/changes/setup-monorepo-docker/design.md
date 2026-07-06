# Design: Setup Monorepo + Docker Skeleton

## 1. Architecture Overview

This change delivers a hand-rolled Docker Compose stack of three services (`api`, `web`, `db`) on a single Compose bridge network, with source bind-mounts for hot reload, named volumes for `vendor/`/`node_modules/`/Postgres data, and an entrypoint that auto-runs Laravel migrations against a healthy Postgres before starting `php artisan serve`.

### Container topology

```mermaid
flowchart LR
    Host[Developer Host<br/>macOS / Linux]
    subgraph compose_net[Docker Compose Bridge Network: alix_net]
        web[web<br/>node:22-alpine<br/>:5173<br/>volume: ./apps/web:/app<br/>+ web_node_modules]
        api[api<br/>php:8.4-cli-alpine<br/>:8000<br/>volume: ./apps/api:/app<br/>+ api_vendor]
        db[(db<br/>postgres:16-alpine<br/>:5432<br/>volume: db_data)]
    end

    Host -- :5173 --> web
    Host -- :8000 --> api
    Host -- :5433 --> db

    web -. http://api:8000 .-> api
    api -. host=db port=5432 .-> db
```

Service hostnames inside `alix_net`: `web`, `api`, `db`. Host port bridge: `5173`, `8000`, `5433`.

---

## 2. Service-by-Service Design

### 2.1 `api` service

**Container**
- Base image: `php:8.4-cli-alpine` (pinned minor; alpine ships multi-arch manifests including `linux/arm64` — Apple Silicon safe).
- Working directory: `/app` (Laravel root). Chosen over `/var/www/html` because we are NOT running FPM+Nginx; `/app` is convention-neutral and matches the bind-mount target.
- User: `root` inside the container. RATIONALE: dev-only; entrypoint must write to `storage/`, `bootstrap/cache/`, and run `composer install` against the `api_vendor` volume on first boot. Non-root would require an extra `chown` dance against a host bind-mount and add complexity for zero security gain in local dev. ADR-008 captures this.

**Layers (build order, why each layer)**
1. `FROM php:8.4-cli-alpine` — base.
2. `RUN apk add --no-cache` system deps: `postgresql-dev`, `postgresql-client`, `libzip-dev`, `oniguruma-dev`, `bash`, `git`, `unzip`. RATIONALE: `postgresql-dev` provides C headers needed at build time by `docker-php-ext-install pdo_pgsql`; `postgresql-client` provides the `pg_isready` binary that the entrypoint shell uses at runtime to wait for the db service. `bash` for the entrypoint script; `git`/`unzip` for composer.
3. `RUN docker-php-ext-install` PHP extensions: `pdo_pgsql` (Postgres driver), `mbstring` (Laravel string ops), `zip` (composer artifacts), `bcmath` (Laravel numeric helpers), `pcntl` (queue worker readiness for future). RATIONALE: each is a hard requirement for Laravel 11 + Postgres, or a future-proofing extension that costs <5s to install once.
4. `COPY --from=composer:2 /usr/bin/composer /usr/bin/composer` — pull composer binary from official image (cleaner than wget).
5. `WORKDIR /app`.
6. `COPY apps/api/composer.json apps/api/composer.lock /app/` — dep manifests only (layer cache hit unless deps change).
7. `RUN composer install --no-interaction --no-scripts --no-autoloader --prefer-dist` — install vendor BEFORE copying source so the layer caches.
8. `COPY apps/api /app` — full source (invalidated on any code change but composer layer above is cached).
9. `RUN composer dump-autoload --optimize` — finalize autoloader after source is present.
10. `COPY docker/api-entrypoint.sh /usr/local/bin/entrypoint.sh && chmod +x` — install entrypoint.
11. `ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]`.

Note: at runtime, the bind-mount `./apps/api:/app` shadows the COPY'd source — that is intentional. The COPY exists only so the image is self-contained for CI / non-mounted use; in local dev the bind-mount wins. The `api_vendor` volume preserves the `vendor/` from the build layer instead of letting an empty host `vendor/` shadow it.

**Runtime command**
- `ENTRYPOINT` runs `docker/api-entrypoint.sh` which:
  1. Waits for `db` to accept TCP connections on port 5432 (poll `pg_isready -h db -U $DB_USERNAME` every 1s, max 30 iterations).
  2. If `APP_KEY` env var is empty, runs `php artisan key:generate --no-interaction --force` (writes to `.env`).
  3. Runs `php artisan migrate --force` — idempotent; safe on every restart.
  4. `exec php artisan serve --host=0.0.0.0 --port=8000` — `exec` replaces the shell so signals (SIGTERM from `docker compose down`) reach Laravel directly.

**Volumes**
- Source: `./apps/api:/app` (host bind-mount → hot reload).
- Vendor cache: named volume `api_vendor:/app/vendor` — shields the host filesystem from millions of small PHP files; also prevents an empty host `vendor/` (gitignored) from shadowing the image's vendor directory.
- Storage (optional, future): named volume `api_storage:/app/storage` could persist logs across rebuilds, but for this change we leave `storage/` on the bind-mount — simpler and useful for inspecting logs from the host. ADR-009 documents this.

**Env (read from `.env` at repo root via Compose `env_file`)**
- `APP_NAME=Alix`
- `APP_ENV=local`
- `APP_KEY=` (generated on first boot)
- `APP_DEBUG=true`
- `APP_URL=http://localhost:8000`
- `DB_CONNECTION=pgsql`
- `DB_HOST=db`
- `DB_PORT=5432`
- `DB_DATABASE=alix`
- `DB_USERNAME=alix`
- `DB_PASSWORD=secret`
- `SANCTUM_STATEFUL_DOMAINS=localhost:5173` (set now; consumed in next change).

**Healthcheck**
- `test: ["CMD", "wget", "--spider", "-q", "http://localhost:8000/api/health"]`
- `interval: 10s`, `timeout: 3s`, `retries: 5`, `start_period: 30s` (first migration may take a few seconds).

**Dependencies / startup ordering**
- `depends_on: db: { condition: service_healthy }` — entrypoint also re-checks with `pg_isready` for belt-and-braces.

---

### 2.2 `web` service

**Container**
- Base image: `node:22-alpine` (LTS, multi-arch).
- Working directory: `/app`.
- User: `root` (same rationale as `api`; dev-only).

**Layers (build order, why each layer)**
1. `FROM node:22-alpine`.
2. `RUN apk add --no-cache bash` — entrypoint readability and parity with `api`.
3. `RUN corepack enable && corepack prepare pnpm@latest --activate` — pnpm via Node's official corepack (no manual install, version-pinned by the project's `packageManager` field once `pnpm init` runs).
4. `WORKDIR /app`.
5. `COPY apps/web/package.json apps/web/pnpm-lock.yaml /app/` — dep manifests only (cache hit unless deps change).
6. `RUN pnpm install --frozen-lockfile` — install BEFORE copying source for layer cache.
7. `COPY apps/web /app` — full source.
8. `EXPOSE 5173`.
9. `CMD ["pnpm", "dev", "--host", "0.0.0.0"]`.

**Runtime command**
- `pnpm dev --host 0.0.0.0` — Vite dev server listening on all interfaces so Docker port-publish reaches it.
- A future production target would `pnpm build` and serve `dist/` via nginx — out of scope (mentioned in ADR-010).

**Volumes**
- Source: `./apps/web:/app`.
- node_modules cache: named volume `web_node_modules:/app/node_modules` — same rationale as `api_vendor` (perf + prevents host shadow).

**Env**
- `VITE_API_URL=http://localhost:8000` (browser-facing — the browser runs on host, so it talks to `localhost:8000`, NOT `http://api:8000`).
- `CHOKIDAR_USEPOLLING=true` — Docker volumes drop inotify events on macOS; polling is the reliable fallback.
- `CHOKIDAR_INTERVAL=300` — 300ms polling interval; balances CPU vs HMR latency.

**Healthcheck**
- `test: ["CMD", "wget", "--spider", "-q", "http://localhost:5173/"]`
- `interval: 10s`, `timeout: 3s`, `retries: 5`, `start_period: 20s` (Vite cold-start can take ~10s).

**Dependencies / startup ordering**
- `depends_on: api: { condition: service_started }` — `web` doesn't strictly need `api` (the SPA loads statically), but logical for compose ordering and clearer logs.

---

### 2.3 `db` service

**Container**
- Image: `postgres:16-alpine` (no Dockerfile — official image).
- Working directory: image default.
- User: image default (`postgres`).

**Runtime command**
- Default `docker-entrypoint.sh postgres` — handled by the official image.

**Volumes**
- Data: named volume `db_data:/var/lib/postgresql/data` — survives `stop`/`start`; removed by `down -v` (per spec).

**Env**
- `POSTGRES_DB=${DB_DATABASE}` (= `alix`)
- `POSTGRES_USER=${DB_USERNAME}` (= `alix`)
- `POSTGRES_PASSWORD=${DB_PASSWORD}` (= `secret`)

**Healthcheck**
- `test: ["CMD-SHELL", "pg_isready -U $POSTGRES_USER -d $POSTGRES_DB"]`
- `interval: 5s`, `timeout: 3s`, `retries: 5`, `start_period: 10s`.

**Dependencies / startup ordering**
- None upstream. `db` is the root of the dependency tree.

---

## 3. Networking Design

Compose creates an implicit bridge network `alix_net` (named explicitly in compose for clarity). All three services attach by default.

Inside the network — service-name DNS:
| From | To | URL |
|------|-----|-----|
| `web` container | `api` container | `http://api:8000` (only used for server-side calls; SPA browser uses host port) |
| `api` container | `db` container | `db:5432` |
| browser on host | `web` | `http://localhost:5173` |
| browser on host | `api` | `http://localhost:8000` |
| host `psql` client | `db` | `localhost:5433` (maps to container `5432`) |

Host port mappings:
| Service | Host | Container |
|---------|------|-----------|
| web | 5173 | 5173 |
| api | 8000 | 8000 |
| db | 5433 | 5432 |

**CORS**: the browser at `http://localhost:5173` will call `http://localhost:8000`. Laravel 11's default `config/cors.php` allows `*` origins for `api/*` paths — sufficient for this change. The `auth-sanctum` change will tighten `SANCTUM_STATEFUL_DOMAINS=localhost:5173` and switch to credentialed CORS — **explicitly out of scope here**, only the env var is pre-seeded.

---

## 4. Migration Strategy

**Decision**: migrations run automatically on `api` container startup via the entrypoint shell script. A reviewer must NOT need to run a second command (per the proposal's success criterion).

**Entrypoint script — pseudocode**
```
#!/usr/bin/env bash
set -euo pipefail

# 1. Wait for db
i=0
until pg_isready -h "${DB_HOST:-db}" -p "${DB_PORT:-5432}" -U "${DB_USERNAME:-alix}" >/dev/null 2>&1; do
  i=$((i+1))
  if [ "$i" -ge 30 ]; then
    echo "db never became ready"; exit 1
  fi
  sleep 1
done

# 2. Generate APP_KEY if missing
if [ -z "${APP_KEY:-}" ] || ! grep -q '^APP_KEY=base64:' .env 2>/dev/null; then
  php artisan key:generate --no-interaction --force
fi

# 3. Run migrations (idempotent)
php artisan migrate --force

# 4. Hand off to artisan serve as PID 1
exec php artisan serve --host=0.0.0.0 --port=8000
```

**Idempotency**: `php artisan migrate --force` checks the `migrations` table; safe to run on every restart. `key:generate` is guarded by the grep to avoid rotating the key on every boot (which would invalidate sessions).

---

## 5. Hot Reload Strategy

**Web (Vite HMR over Docker)**
- Env: `CHOKIDAR_USEPOLLING=true`, `CHOKIDAR_INTERVAL=300`.
- `vite.config.ts` must set:
  - `server.host: '0.0.0.0'` (listen on all interfaces).
  - `server.watch.usePolling: true` and `interval: 300` (filesystem polling — Docker volumes lose inotify on macOS).
  - `server.hmr.host: 'localhost'` and `server.hmr.clientPort: 5173` (the HMR websocket URL the browser uses — must be the HOST-facing address, not the container hostname).
  - `server.strictPort: true` (fail fast on port collision instead of silently bumping).

**API hot reload**
- `php artisan serve` is a single-process dev server that re-reads each PHP file per request — no opcache enabled in CLI by default. The bind-mount `./apps/api:/app` is sufficient; **no entrypoint reload, no nodemon equivalent needed**. Editing `routes/api.php` and hitting the route returns the new response immediately.

---

## 6. Dockerfile Structure (outlines — no full content)

### `docker/api.Dockerfile`
- Single stage `FROM php:8.4-cli-alpine`.
- ARGs: none for this change (production target would add `APP_ENV`).
- ENVs: `COMPOSER_ALLOW_SUPERUSER=1`, `PATH` extended for composer.
- Key RUNs (in this order):
  1. `apk add` system deps (postgresql-dev, postgresql-client, libzip-dev, oniguruma-dev, bash, git, unzip). `postgresql-client` is the package that ships `pg_isready` — needed by the entrypoint at runtime.
  2. `docker-php-ext-install` extensions (pdo_pgsql, mbstring, zip, bcmath, pcntl). Each justified above.
  3. `COPY --from=composer:2` the composer binary.
  4. Copy manifests → `composer install --no-scripts --no-autoloader`.
  5. Copy full source → `composer dump-autoload --optimize`.
- ENTRYPOINT: `/usr/local/bin/entrypoint.sh`.
- No CMD — entrypoint exec's the serve command.

A production target (out of scope, mentioned in README) would replace `cli` with `fpm` and add an nginx sidecar, OR install Laravel Octane on RoadRunner.

### `docker/web.Dockerfile`
- Single stage `FROM node:22-alpine`.
- ARGs: none.
- ENVs: `NODE_ENV=development`.
- Key RUNs:
  1. `apk add bash`.
  2. `corepack enable && corepack prepare pnpm@latest --activate`.
  3. Copy manifests → `pnpm install --frozen-lockfile`.
  4. Copy full source.
- CMD: `["pnpm", "dev", "--host", "0.0.0.0"]`.

A production target would add a builder stage running `pnpm build`, then a runtime stage `FROM nginx:alpine` serving `/dist`. Out of scope.

---

## 7. `docker-compose.yml` Shape

Top-level keys:
- `services:` → `api`, `web`, `db`.
- `volumes:` → `db_data`, `api_vendor`, `web_node_modules` (all named, default driver).
- `networks:` → `alix_net` (default bridge, named for clarity).

Indicative structure per service (described — not written):

**`api`**:
- `build:` → context `.`, dockerfile `docker/api.Dockerfile`.
- `ports:` → `"8000:8000"`.
- `volumes:` → `./apps/api:/app`, `api_vendor:/app/vendor`.
- `env_file:` → `./.env` (root single source of truth).
- `environment:` → overrides for `DB_HOST=db` (in case .env says otherwise for host tools).
- `depends_on:` → `db: { condition: service_healthy }`.
- `healthcheck:` → wget spider on `/api/health`.
- `networks:` → `[alix_net]`.

**`web`**:
- `build:` → context `.`, dockerfile `docker/web.Dockerfile`.
- `ports:` → `"5173:5173"`.
- `volumes:` → `./apps/web:/app`, `web_node_modules:/app/node_modules`.
- `env_file:` → `./.env`.
- `environment:` → `CHOKIDAR_USEPOLLING=true`, `VITE_API_URL=http://localhost:8000`.
- `depends_on:` → `api: { condition: service_started }`.
- `healthcheck:` → wget spider on `:5173`.
- `networks:` → `[alix_net]`.

**`db`**:
- `image:` → `postgres:16-alpine`.
- `ports:` → `"5433:5432"`.
- `volumes:` → `db_data:/var/lib/postgresql/data`.
- `environment:` → `POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD` from `.env`.
- `healthcheck:` → `pg_isready`.
- `networks:` → `[alix_net]`.

Volumes block: `db_data: {}`, `api_vendor: {}`, `web_node_modules: {}` — defaults.

Networks block: `alix_net: { driver: bridge }`.

---

## 8. Env File Design

**Decision**: a single `.env.example` at the repo root, copied to `.env` (gitignored) by the reviewer once. Compose reads `./.env` automatically and passes selected variables to each service via `env_file`.

**Why single-root** (over per-service `.env.example` in `apps/api/.env.example` + `apps/web/.env.example`):
- The reviewer runs ONE command: `cp .env.example .env`. Two `.env.example` files = two copies, easy to miss one.
- Compose's automatic `.env` discovery only sees the root file. Per-service files would need explicit `env_file:` paths anyway.
- Variables shared between services (e.g. `DB_DATABASE`) live in one place — no risk of drift.

**Constraint** (called out by repo-structure spec): the spec requires `apps/api/.env.example` to exist and be tracked. RESOLUTION: keep BOTH — root `.env.example` is the operational source for Compose, and `apps/api/.env.example` is the Laravel-convention file generated by `laravel new` (kept as-is for spec compliance and to allow running Laravel outside Docker if a developer wants). The root file is what `docker compose up` consumes.

**Sensitive defaults**: `DB_PASSWORD=secret` is acceptable for local dev. README MUST state "these defaults are dev-only; do NOT reuse in any deployed environment". `APP_KEY` is left blank in `.env.example` and generated on first boot.

**`.env.example` variables (root)**:
```
# App
APP_NAME=Alix
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost:8000

# Database (shared between api and db services)
DB_CONNECTION=pgsql
DB_HOST=db
DB_PORT=5432
DB_DATABASE=alix
DB_USERNAME=alix
DB_PASSWORD=secret

# Sanctum (pre-seeded for next change)
SANCTUM_STATEFUL_DOMAINS=localhost:5173

# Web
VITE_API_URL=http://localhost:8000
```

---

## 9. README Outline

Required sections (in order):

1. **Project Overview** — one paragraph: what this is, who it's for.
2. **Tech Stack** — Laravel 11 / Vue 3 / Postgres 16 / Docker / pnpm.
3. **Prerequisites** — Docker Desktop or OrbStack. Ports 5173, 8000, 5433 free.
4. **Quick Start** — exact commands: `cp .env.example .env` then `docker compose up --build`. Expected output checkpoints (db ready, api migrating, web Vite "ready in Xms").
5. **Port Map** — table: web 5173, api 8000, db 5433.
6. **Demo Credentials** — placeholder section ("filled in by `auth-sanctum`").
7. **Troubleshooting** — at minimum:
   - Port 5433 already in use → change host side of `db.ports`.
   - HMR not working on macOS → confirm `CHOKIDAR_USEPOLLING=true`.
   - `pg_isready` loop never exits → check `DB_USERNAME` matches `POSTGRES_USER`.
   - Slow file watching → consider `delegated` mount on macOS.
8. **Project Structure** — annotated tree of top-level dirs.
9. **Tradeoffs & Decisions** — the four confirmed tradeoffs with one-line "why" each (interview-defense ready):
   - Hand-rolled `docker-compose.yml` over Sail — compose IS the evidence.
   - `php artisan serve` over FPM+Nginx — single-process dev server analogous to `node server.js`.
   - pnpm over npm/yarn — content-addressable, fast, monorepo-friendly.
   - Postgres 16 over 17 — driver maturity, no feature need for 17.

---

## 10. Risks → Concrete Mitigations

| Risk | Mitigation (concrete) |
|------|----------------------|
| ARM-Mac image compatibility | Use `alpine` variants (multi-arch manifests cover `linux/arm64`). Document tested versions in README. Pin minor: `php:8.4-cli-alpine`, `node:22-alpine`, `postgres:16-alpine`. |
| Vite HMR over Docker volume | Env `CHOKIDAR_USEPOLLING=true` + `CHOKIDAR_INTERVAL=300` + Vite config `server.watch.usePolling: true`, `server.host: '0.0.0.0'`, `server.hmr.host: 'localhost'`, `server.hmr.clientPort: 5173`. |
| Port collisions (5433/8000/5173) | README troubleshooting documents how to change the HOST side of each `ports:` mapping. `server.strictPort: true` in Vite to fail fast instead of silently bumping. |
| Hot-reload perf via volumes | Named volumes for `vendor/` (`api_vendor`) and `node_modules/` (`web_node_modules`) so massive dep trees stay off the host filesystem. macOS users may add `:delegated` consistency to the source mount if needed (documented in troubleshooting). |
| Image bloat | `-alpine` variants. Single-stage dev Dockerfiles. Multi-stage prod targets explicitly deferred. |
| `vendor/` shadowing by empty host dir | Bind-mount `./apps/api:/app` PLUS named volume `api_vendor:/app/vendor` — the named volume takes precedence at the nested path, preserving the built `vendor/`. Same pattern for `web_node_modules`. |
| Postgres 16 image first-boot slow init | `start_period: 10s` on healthcheck. `api` entrypoint has its own 30-iteration wait loop as belt-and-braces. |
| Reviewer forgets to `cp .env.example .env` | README quick-start lists the copy as step 1. Optional future enhancement: a Makefile `make up` that does both — out of scope. |

---

## 11. Sequence Diagram — Cold Boot

```mermaid
sequenceDiagram
    actor Dev
    participant Docker as Docker Engine
    participant db as db (postgres:16)
    participant api as api (php artisan serve)
    participant web as web (vite dev)
    participant Browser

    Dev->>Docker: docker compose up --build
    Docker->>db: create & start container
    loop pg_isready every 5s
        db->>db: healthcheck
    end
    Docker->>api: build image, start container
    api->>db: entrypoint.sh — pg_isready loop (every 1s)
    db-->>api: ready
    api->>db: php artisan migrate --force
    db-->>api: users table created
    api->>api: exec php artisan serve :8000
    Docker->>web: build image, start container
    web->>web: pnpm dev --host 0.0.0.0 :5173
    Dev->>Browser: open http://localhost:5173
    Browser->>web: GET /
    web-->>Browser: Vue SPA HTML + HMR client
    Dev->>api: curl http://localhost:8000/api/health
    api-->>Dev: 200 {"status":"ok"}
```

---

## 12. Architecture Decision Records (ADRs)

### ADR-001: Hand-rolled `docker-compose.yml` over Laravel Sail
- **Decision**: Author a plain `docker-compose.yml` with our own Dockerfiles. Do NOT use Sail.
- **Rationale**: This is a sales challenge; the compose file IS the artifact a reviewer evaluates. Sail wraps Compose behind `./vendor/bin/sail`, hides the technical choices, couples the repo to a Laravel-only workflow, and constrains control over PHP version, extensions, and layer caching. Sail is also less reliable on Apple Silicon historically. Hand-rolled shows judgment and is portable beyond Laravel.
- **Alternative considered**: Sail (rejected — hides evidence; less control).
- **Consequences**: We own the Dockerfiles forever. Slightly more upfront work — but the upfront work IS the deliverable.

### ADR-002: `php artisan serve` over PHP-FPM + Nginx (or Octane)
- **Decision**: Run `php artisan serve --host=0.0.0.0 --port=8000` as the `api` container's main process.
- **Rationale**: Single-process Laravel dev server analogous to `node server.js` + Express — matches the candidate's Node.js background and is defensible from that angle. FPM+Nginx is the production-grade pattern but adds two processes, a unix socket, fastcgi config, and an nginx site config — complexity that buys nothing for a dev environment. Octane (RoadRunner/Swoole) is a performance play that is orthogonal to "make a reviewer's clone work in one command".
- **Alternative considered**: PHP-FPM + Nginx (rejected — overkill for dev), Octane (rejected — adds runtime concepts unrelated to the challenge).
- **Consequences**: Single-process means no concurrency past Laravel's request lifecycle; fine for a reviewer hitting one endpoint at a time. README documents the prod-swap path.

### ADR-003: pnpm over npm and yarn
- **Decision**: pnpm via `corepack`. Lockfile `pnpm-lock.yaml` committed.
- **Rationale**: Content-addressable global store → fastest installs and lowest disk usage. Strict node_modules layout catches phantom-dependency bugs at install time. Excellent for monorepos (we'll likely add workspaces later). Corepack means we don't `npm install -g pnpm` in the Dockerfile.
- **Alternative considered**: npm (rejected — slower, no symlink isolation), yarn (rejected — pnpm covers the same use cases with smaller install footprint).
- **Consequences**: Reviewer must understand `pnpm install` instead of `npm install`. Documented in README.

### ADR-004: Postgres 16-alpine over Postgres 17
- **Decision**: Pin `postgres:16-alpine`.
- **Rationale**: Driver maturity across pdo_pgsql, Laravel, ORMs, and ecosystem tooling. No feature in this project needs 17. Alpine variant for image size + multi-arch.
- **Alternative considered**: Postgres 17 (rejected — newer is not better when nothing needs the new features).
- **Consequences**: When a future feature needs PG17 (e.g. logical replication improvements), we upgrade in one place.

### ADR-005: Migrations run on `api` entrypoint, not as a manual command
- **Decision**: `docker/api-entrypoint.sh` waits for db, then runs `php artisan migrate --force`, then `exec`s `php artisan serve`.
- **Rationale**: Proposal success criterion: "single command boot". A reviewer must NOT have to also run `docker compose exec api php artisan migrate`. `migrate --force` is idempotent (checks the `migrations` table) so re-running on every restart is safe.
- **Alternative considered**: Document a second manual step (rejected — violates single-command criterion). Init-container pattern (rejected — adds a service for marginal isolation gain in dev).
- **Consequences**: First-boot is ~5s slower while migrations run. Acceptable.

### ADR-006: Named volumes for `vendor/` and `node_modules/` over bind-mount everything
- **Decision**: Bind-mount source dirs, but mount NAMED volumes for `vendor/` and `node_modules/` on top.
- **Rationale**: (1) Bind-mounting dep trees with hundreds of thousands of small files to macOS is brutally slow — named volumes live in the Docker VM's native filesystem. (2) Without the named volume, an empty host `vendor/` (gitignored) would shadow the image's pre-built `vendor/`, breaking the container. The named volume preserves what the image built.
- **Alternative considered**: Bind-mount everything (rejected — perf disaster on macOS, also breaks vendor). Don't mount source at all and rebuild on every change (rejected — kills hot reload).
- **Consequences**: After a `composer require` or `pnpm add` on the host, the reviewer must run it INSIDE the container (`docker compose exec api composer require ...`) so the named volume gets the change. Documented in troubleshooting.

### ADR-007: Single root `.env.example` over per-service env files
- **Decision**: One `.env.example` at the repo root, consumed by Compose's automatic `.env` discovery, distributed to services via `env_file:` and `environment:`. Keep `apps/api/.env.example` as Laravel's convention file (also tracked) but the root file is the operational source.
- **Rationale**: Reviewer runs `cp .env.example .env` ONCE. Shared vars like `DB_DATABASE` live in one place — no drift between `apps/api/.env.example` and `apps/web/.env.example`. The repo-structure spec explicitly requires `apps/api/.env.example` to exist; we keep it as the Laravel-default file for spec compliance and out-of-Docker dev, but it is NOT what Compose consumes.
- **Alternative considered**: Per-service `.env.example` files only (rejected — two copies, drift risk, Compose doesn't auto-discover service-level files).
- **Consequences**: Slight conceptual duplication (root `.env` + `apps/api/.env.example`). README clarifies that the root is the operational file.

### ADR-008: Run containers as `root` in dev
- **Decision**: No `USER` directive in either Dockerfile.
- **Rationale**: Dev only. Bind-mounts with mismatched UIDs cause endless `chown` pain on macOS. There is zero security boundary worth defending — the host is the developer's laptop. Production target would add a non-root user.
- **Alternative considered**: Non-root user matching host UID (rejected — adds `ARG UID=1000` plumbing and breaks for users with non-1000 UIDs).
- **Consequences**: README notes "dev-only image; prod target hardens user".

### ADR-009: Keep `storage/` on bind-mount (no named volume)
- **Decision**: Do NOT create an `api_storage` named volume. `storage/` lives under the bind-mount `./apps/api:/app`.
- **Rationale**: Logs are useful to inspect from the host (`tail -f apps/api/storage/logs/laravel.log` — read with `bat`/`rg` per project rules). Storage is small in this challenge (no uploaded files yet). Performance impact negligible.
- **Alternative considered**: Named volume `api_storage` (rejected — hides logs from host inspection without clear benefit).
- **Consequences**: First boot writes `.gitignore`'d log files into the host workspace. Already covered by Laravel's bundled `storage/.gitignore`.

### ADR-010: Single-stage dev Dockerfiles, no multi-stage prod target now
- **Decision**: Both Dockerfiles are single-stage, dev-only.
- **Rationale**: Scope is "challenge dev environment". A multi-stage prod target (builder + nginx + non-root + asset precompile) is significant work, untested in this challenge, and would be evaluated against criteria the reviewer never set. Mention the prod-evolution path in README.
- **Alternative considered**: Add a `prod` stage now (rejected — out of scope, untested = liability).
- **Consequences**: A future change `prod-dockerfiles` will add `AS builder` + `AS runtime` stages.

### ADR-011: Tailwind v4 CSS-first with `@theme` over Tailwind v3 JS config
- **Decision**: Install `tailwindcss@^4` + `@tailwindcss/vite`. Declare ALL design tokens (colors, typography, rounded, spacing, fonts) in a single `@theme { ... }` block inside `apps/web/src/app.css`. NO `tailwind.config.ts` / `tailwind.config.js` file.
- **Rationale**: Tailwind v4 (released 2025) moves theme configuration to native CSS via the `@theme` directive, eliminating the JS config file. Benefits: (1) tokens live in the same language they apply to — CSS — removing the JS↔CSS round-trip; (2) the design system becomes runtime-inspectable as CSS variables (`var(--color-primary)`) without any compile step; (3) smaller surface area to configure and to defend in an interview ("look at this single CSS file — that's the entire design system"); (4) integrates natively with future use cases like theme switching at runtime by toggling CSS variables. v3's JS config is the legacy pattern and not where the ecosystem is heading.
- **Alternative considered**: Tailwind v3 + `tailwind.config.ts` (rejected — legacy, two-file source of truth, requires build to inspect, less senior-coded as of 2026).
- **Consequences**: Junior devs unfamiliar with v4 will need a 10-minute brief on `@theme`. Some shadcn-vue templates still assume v3; we adapt copy-pasted snippets when needed. The `@theme` block grows to ~80 lines for this design system — readable, single source of truth.

### ADR-012: `@fontsource/*` (npm) over Google Fonts CDN `<link>`
- **Decision**: Add `@fontsource/inter` and `@fontsource/jetbrains-mono` to `dependencies`. Import ONLY the weights actually used: Inter 400, 500, 600, 700 + JetBrains Mono 500. Import in `apps/web/src/main.ts` so Vite bundles the woff2 files alongside the app.
- **Rationale**: CDN-served fonts via `<link rel="stylesheet" href="https://fonts.googleapis.com/...">` introduce DNS+TLS round-trips on first paint, fail completely offline, depend on Google's uptime, and pin nothing — Google can change the font, weights, or URL without warning. `@fontsource` packages the woff2 files in the npm registry, version-pinned by `package.json`, tree-shakeable per weight (each import line corresponds to one weight file ~20-30 KB), works offline, and serves through the same origin as the app (no CORS, no preconnect dance). For a sales-oriented enterprise app where reliability and predictability matter more than saving 100 KB across a hypothetical browser cache, `@fontsource` wins on every axis except "smallest possible cold-start bytes for first-ever visitor". The smallest-bytes argument is itself weak: enterprise users return daily; cached fonts apply equally to both approaches after first visit.
- **Alternative considered**: Google Fonts `<link>` (rejected — uptime, version-drift, offline-fail). `<link>` to self-hosted in `public/fonts/` (rejected — manual font management, no version pin, more files to maintain than letting npm do it).
- **Consequences**: Bundle includes 5 woff2 files (~120 KB total). All weights load from same-origin in DevTools Network tab — easy to verify "no CDN" in the spec scenario.

### ADR-013: Separate `design-system` spec, not extending `repo-structure`
- **Decision**: Create `openspec/changes/setup-monorepo-docker/specs/design-system/spec.md` as a NEW capability spec. Do NOT add design-token requirements to the existing `repo-structure` spec.
- **Rationale**: The two specs answer different questions. `repo-structure` answers "where do files live and how is the monorepo organized?" — a structural / DevOps concern. `design-system` answers "how do design decisions materialize in the Vue runtime?" — a frontend / UX concern. Mixing them would (a) bloat `repo-structure` with concerns it never had (font loading, Tailwind theming), (b) make it harder to evolve either independently in later changes — e.g. a future `design-system-v2` change cleanly delta-specs against `design-system`, not against half of `repo-structure`, and (c) violate the "specs as capabilities" principle: each spec represents a single coherent capability. Two capabilities = two specs.
- **Alternative considered**: Add 8 new requirements to `repo-structure` (rejected — bloats unrelated capability; obscures the design system as a first-class concern; harder to evolve).
- **Consequences**: One additional spec file. Later changes that touch design tokens delta-spec against `design-system` directly.

### ADR-014: Manual translation of `DESIGN.md` YAML → `apps/web/src/app.css` (no build script)
- **Decision**: `DESIGN.md` frontmatter is the canonical documentation. Values are manually transcribed ONCE into the `@theme` block of `apps/web/src/app.css`. No npm script, no Vite plugin, no Node CLI parses the YAML at build time.
- **Rationale**: The design system has 47 colors + 8 typography styles + 6 rounded steps + 7 spacing steps — ~68 values that change very rarely (any change is a design decision that already requires a code review). Automation would add: a YAML parser dep, a script (`tools/sync-tokens.mjs`), a npm script (`pnpm tokens:sync`), a CI check, a pre-commit hook, and documentation explaining when to run it. Cost: complexity and a maintenance burden. Benefit: removing redundancy across two files. The cost outweighs the benefit at 68 values. The risk — drift between `DESIGN.md` and `app.css` — is real but mitigated by (a) documenting the contract in README, (b) keeping the files visually similar (key/value order), and (c) the design system being mature enough that token changes are rare. If the system scales to 500+ tokens or starts to support multiple themes (light/dark/brand-variants), a build script becomes justified — but YAGNI for this challenge.
- **Alternative considered**: A Node script that parses `DESIGN.md` frontmatter and emits `app.css` (rejected — over-engineering for 72 stable values; introduces dependency on YAML parser; adds a build step contributors must remember). A Vite plugin that re-runs on save (rejected — same reasons + extra dev-time complexity). Use Style Dictionary (rejected — Style Dictionary is the right tool for cross-platform multi-format token output; we have ONE platform and ONE format).
- **Consequences**: Contributors must update both `DESIGN.md` and `app.css` when changing a token. The README "Design Tokens" section makes this explicit. Code review catches drift — values are visually inspectable in either file.

---

## 13. Design Tokens Architecture

This section describes how the design system materializes at runtime. The canonical source is `DESIGN.md` at the repo root; the runtime values live in `apps/web/src/app.css`. The relationship is **documentation → manual transcription → runtime CSS** (per ADR-014).

### 13.1 Source of truth flow

```mermaid
flowchart LR
    designmd[DESIGN.md<br/>YAML frontmatter<br/>47 colors + 8 typography<br/>+ rounded + spacing] --> appcss[apps/web/src/app.css<br/>@theme block<br/>CSS variables]
    appcss --> tw[Tailwind v4 CSS-first<br/>generates utilities<br/>at build time]
    tw --> sfc[Vue SFC templates<br/>class='bg-primary text-on-surface']
    appcss --> css[Runtime CSS variables<br/>var(--color-primary)]
    fontsource[npm: @fontsource/inter<br/>@fontsource/jetbrains-mono] --> maints[apps/web/src/main.ts<br/>import statements] --> bundle[Vite bundle<br/>same-origin woff2]
```

### 13.2 `apps/web/src/app.css` structure (outline — not full content)

```css
/* 1. Tailwind entry — MUST be first non-comment statement */
@import "tailwindcss";

/* 2. @fontsource imports go in main.ts, NOT here.
      Reason: main.ts is the JS entry; Vite handles font bundling from
      there. Keeping CSS imports in CSS would require a different
      resolution strategy. */

/* 3. The single @theme block — the entire design system */
@theme {
  /* --- Color tokens (47 from DESIGN.md / M3 palette) --- */
  --color-surface: #f7f9fb;
  --color-surface-dim: #d8dadc;
  /* ... 49 more colors, grouped by family with section comments ... */

  /* --- Font families --- */
  --font-sans: "Inter", ui-sans-serif, system-ui, sans-serif;
  --font-mono: "JetBrains Mono", ui-monospace, "SF Mono", Menlo, monospace;

  /* --- Typography tokens (per-style font-size, line-height, weight, tracking) --- */
  --font-size-display-lg: 36px;
  --font-weight-display-lg: 700;
  --line-height-display-lg: 44px;
  --letter-spacing-display-lg: -0.02em;
  /* ... 7 more styles ... */

  /* --- Rounded scale --- */
  --radius-sm: 0.125rem;
  --radius-DEFAULT: 0.25rem;
  --radius-md: 0.375rem;
  --radius-lg: 0.5rem;
  --radius-xl: 0.75rem;
  --radius-full: 9999px;

  /* --- Spacing scale (Tailwind v4 already provides 4px base scale;
        we extend with the named tokens from DESIGN.md) --- */
  --spacing-xs: 4px;
  --spacing-sm: 8px;
  --spacing-md: 16px;
  --spacing-lg: 24px;
  --spacing-xl: 32px;
  --spacing-gutter: 20px;
  --spacing-container-margin: 32px;
}

/* 4. Semantic typography utilities (one per DESIGN.md style).
      These compose the granular @theme tokens into a single class
      so templates can write `.text-body-md` instead of repeating
      font-size + line-height + weight on every element. */
@layer utilities {
  .text-display-lg {
    font-family: var(--font-sans);
    font-size: var(--font-size-display-lg);
    font-weight: var(--font-weight-display-lg);
    line-height: var(--line-height-display-lg);
    letter-spacing: var(--letter-spacing-display-lg);
  }
  /* ... 7 more semantic typography utilities ... */
}
```

The `.text-<style>` utilities are intentional: shadcn-vue components and our own SFCs reference design-system styles by name (`text-body-md`), not by raw size (`text-[14px] leading-[20px]`). When `DESIGN.md` changes `body-md` from 14px to 15px, ONE token changes and every consumer updates automatically.

### 13.3 Font import strategy (`apps/web/src/main.ts`)

```ts
// Tailwind + design tokens (must precede component imports)
import "./app.css";

// @fontsource — explicit weight imports.
// Why explicit: importing the package root (@fontsource/inter) would
// pull all 9 weights * 2 styles = 18 woff2 files. We use 4 weights of
// Inter and 1 of JetBrains Mono — explicit imports bundle exactly that.
import "@fontsource/inter/400.css";
import "@fontsource/inter/500.css";
import "@fontsource/inter/600.css";
import "@fontsource/inter/700.css";
import "@fontsource/jetbrains-mono/500.css";

// Vue + plugins
import { createApp } from "vue";
import { createPinia } from "pinia";
import App from "./App.vue";
import router from "./router";

createApp(App).use(createPinia()).use(router).mount("#app");
```

### 13.4 Naming conventions (token → utility)

| Token category | `@theme` variable pattern | Tailwind utility examples |
|----------------|---------------------------|---------------------------|
| Color | `--color-<name>` | `bg-primary`, `text-on-surface`, `border-outline` |
| Font family | `--font-<family>` | `font-sans`, `font-mono` |
| Font size | `--font-size-<name>` | (consumed by semantic utility `.text-<name>`) |
| Rounded | `--radius-<name>` | `rounded`, `rounded-md`, `rounded-full` |
| Spacing | `--spacing-<name>` | `p-md`, `gap-gutter`, `mx-container-margin` |

Color naming follows M3 conventions verbatim from `DESIGN.md` (e.g. `--color-on-primary-fixed-variant`). Long names; faithful to the design language. Aliases like `bg-brand` are explicitly NOT introduced — adds a translation layer between design and code with no upside.

### 13.5 The smoke landing page

`apps/web/src/App.vue` (or a `views/Home.vue` mounted at `/`) is a throw-away page that:
- Renders one `<p>` (or appropriate semantic tag) per typography style with the style name as content (`<p class="text-display-lg">display-lg sample</p>`).
- Renders a 6-cell swatch grid: `primary`, `secondary`, `tertiary`, `error`, `surface`, `outline`. Each swatch uses the matching `bg-<token>` utility and labels itself in legible contrast text (`text-on-<token>` where it exists, otherwise dark slate).
- Contains a top-of-file Vue comment: `<!-- smoke / throw-away — removed in auth-sanctum -->`.

Purpose: visual proof that tokens are wired AND a fast manual regression check during early development.

### 13.6 What is NOT covered by this change

- shadcn-vue component implementations (only the CLI init runs in this change; actual components are pulled per-feature in later changes).
- Dark theme. `DESIGN.md` describes a single light palette. Adding dark mode would mean a second `@theme` block guarded by `[data-theme=dark]` or `prefers-color-scheme`, plus a corresponding palette in `DESIGN.md`. Out of scope; potential future change `design-system-dark`.
- Animation tokens (motion durations, easings). Not in `DESIGN.md` today. Component-level transitions land with each feature change.
- Custom font foundry — Inter and JetBrains Mono are both Open Font License, no licensing concern.

---

## Open Questions

- [ ] None blocking. Design is implementable as-is.

## Migration / Rollout

This is the first change. No data to migrate. Rollback path: `git restore .` + `git clean -fd` from a clean checkout of the prior commit (also documented in the proposal).
