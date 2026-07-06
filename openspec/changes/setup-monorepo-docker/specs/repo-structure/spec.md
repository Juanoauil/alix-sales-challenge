# Repo Structure Specification

## Purpose

Defines the layout invariants, tooling prerequisites, and content requirements for the monorepo.
Covers directory structure, gitignore rules, base image pinning, and README content.
Does NOT specify internal file contents beyond what is observable from the repo root.

## Requirements

### Requirement: Directory Layout

The repository root MUST contain the required top-level entries for the monorepo to be valid.

#### Scenario: Required top-level entries exist

- GIVEN the repository has been cloned to a clean directory
- WHEN the root directory is inspected
- THEN the following entries MUST be present:
  `apps/api/`, `apps/web/`, `docker/`, `docker-compose.yml`, `README.md`, `.gitignore`, `.env.example`
- AND `apps/api/` MUST be a Laravel 11 application root (contains `artisan`, `composer.json`, `app/`, `routes/`)
- AND `apps/web/` MUST be a Vite + Vue 3 application root (contains `package.json`, `vite.config.ts`, `src/`)

---

### Requirement: Laravel Skeleton Completeness

The `apps/api/` directory MUST be a fresh Laravel 11 install with Sanctum and the users-table migration included.

#### Scenario: Sanctum is installed

- GIVEN `apps/api/composer.json` is inspected
- WHEN the `require` section is read
- THEN `laravel/sanctum` MUST be listed as a dependency

#### Scenario: Users migration exists

- GIVEN `apps/api/database/migrations/` is inspected
- WHEN the directory listing is read
- THEN a migration file matching `*_create_users_table.php` MUST be present

#### Scenario: Health route is defined

- GIVEN `apps/api/routes/api.php` is inspected
- WHEN the file content is read
- THEN a route for `GET /api/health` MUST be defined and MUST return a JSON response

---

### Requirement: Vue Skeleton Completeness

The `apps/web/` directory MUST be a fresh Vite + Vue 3 + TypeScript strict install with the required dependencies.

#### Scenario: Required dependencies are declared

- GIVEN `apps/web/package.json` is inspected
- WHEN the `dependencies` and `devDependencies` sections are read
- THEN ALL of the following MUST be present:
  `vue`, `vite`, `@vitejs/plugin-vue`, `typescript`, `pinia`, `vue-router`,
  `tailwindcss`, `shadcn-vue` (or `@shadcn/vue`), `ag-grid-vue3`, `ag-charts-vue3`

#### Scenario: TypeScript strict mode is enabled

- GIVEN `apps/web/tsconfig.json` is inspected
- WHEN the `compilerOptions` section is read
- THEN `"strict": true` MUST be present

#### Scenario: pnpm lockfile is present

- GIVEN `apps/web/` is inspected
- WHEN the directory listing is read
- THEN `pnpm-lock.yaml` MUST be present
- AND `package-lock.json` and `yarn.lock` MUST NOT be present

---

### Requirement: Gitignore Coverage

The root `.gitignore` MUST prevent secrets, build outputs, and dependency directories from being committed.

#### Scenario: Environment files are ignored

- GIVEN the root `.gitignore` is inspected
- WHEN its contents are read
- THEN `.env` MUST be listed (or matched by a glob) in `.gitignore`
- AND `apps/api/.env` MUST NOT be tracked by git
- AND `apps/web/.env` MUST NOT be tracked by git (if present)

#### Scenario: Dependency directories are ignored

- GIVEN the root `.gitignore` is inspected
- WHEN its contents are read
- THEN `vendor/` MUST be listed
- AND `node_modules/` MUST be listed

#### Scenario: Build outputs are ignored

- GIVEN the root `.gitignore` is inspected
- WHEN its contents are read
- THEN `apps/web/dist/` (or equivalent Vite build output) MUST be covered
- AND `apps/api/public/build/` (or equivalent Laravel asset build output) MUST be covered

#### Scenario: `.env.example` files are tracked

- GIVEN the repository has been cloned
- WHEN `git ls-files` is run
- THEN `apps/api/.env.example` MUST appear in the output
- AND at least one `.env.example` at `apps/api/.env.example` MUST be present and non-empty

---

### Requirement: Base Image Version Pinning

All Docker base images MUST be pinned to specific minor versions to ensure reproducible builds.

#### Scenario: Docker Compose references pinned images

- GIVEN `docker-compose.yml` and files in `docker/` are inspected
- WHEN all `image:` and `FROM` directives are read
- THEN each image reference MUST include an explicit tag (e.g., `php:8.4-cli-alpine`, `node:22-alpine`, `postgres:16-alpine`)
- AND NO image reference MUST use the `latest` tag or omit the tag entirely

---

### Requirement: Git Repository State

The repository MUST be a valid Git repository with `main` as the default branch.

#### Scenario: Git repository is initialized

- GIVEN the project root is inspected
- WHEN `git status` is run
- THEN the command MUST succeed (exit code 0) and report the working tree state
- AND the current branch MUST be `main`

---

### Requirement: README Content

The `README.md` MUST contain actionable setup instructions covering prerequisites, boot command, port map, and troubleshooting.

#### Scenario: Prerequisites section exists

- GIVEN `README.md` is inspected
- WHEN the document is read
- THEN a section titled "Prerequisites" (or equivalent) MUST be present
- AND it MUST list Docker (or Docker Desktop / OrbStack) as a requirement

#### Scenario: Single-command boot is documented

- GIVEN `README.md` is inspected
- WHEN the document is read
- THEN the exact command `docker compose up --build` MUST appear

#### Scenario: Port map is documented

- GIVEN `README.md` is inspected
- WHEN the document is read
- THEN the port assignments for `web` (5173), `api` (8000), and `db` (5433) MUST appear

#### Scenario: Troubleshooting section exists

- GIVEN `README.md` is inspected
- WHEN the document is read
- THEN a "Troubleshooting" section (or equivalent) MUST be present with at least one entry
