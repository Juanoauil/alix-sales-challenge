# Dev Environment Specification

## Purpose

Defines the observable behavior of the Docker Compose development stack:
boot sequence, service health, hot reload, networking, data persistence, and teardown.
Does NOT prescribe Dockerfile implementation — that is design-phase territory.

## Requirements

### Requirement: Cold Boot

The stack MUST reach a fully operational state via a single command with no prerequisite local tooling beyond Docker.

#### Scenario: First-time build succeeds within timeout

- GIVEN a clean checkout with no local build cache
- WHEN `docker compose up --build` is executed at the repo root
- THEN all three services (`api`, `web`, `db`) MUST be running within 120 seconds
- AND no service exits with a non-zero code during startup

#### Scenario: Subsequent boot uses cache

- GIVEN the images have been built previously and source files have not changed
- WHEN `docker compose up` is executed (no `--build`)
- THEN all three services MUST be running within 30 seconds

---

### Requirement: API Health Endpoint

The `api` service MUST expose a health endpoint that returns a machine-readable OK response.

#### Scenario: Health endpoint returns 200 OK

- GIVEN the `api` container is running and healthy
- WHEN `GET http://localhost:8000/api/health` is requested
- THEN the response status MUST be `200 OK`
- AND the response body MUST be `{"status":"ok"}`
- AND the `Content-Type` header MUST be `application/json`

#### Scenario: Health endpoint is reachable on the internal network

- GIVEN the `api` and `web` containers are running
- WHEN a request is made to `http://api:8000/api/health` from inside the `web` container
- THEN the response status MUST be `200 OK`

---

### Requirement: Web Placeholder Page

The `web` service MUST serve a Vue 3 placeholder page on its designated port.

#### Scenario: Vue index page is served

- GIVEN the `web` container is running and healthy
- WHEN `GET http://localhost:5173/` is requested
- THEN the response status MUST be `200 OK`
- AND the response body MUST contain a valid HTML document loading a Vue 3 application

---

### Requirement: Hot Module Replacement — Web

The `web` service MUST support Vite HMR so file edits are reflected in the browser without a full page reload.

#### Scenario: Editing App.vue triggers HMR

- GIVEN the `web` container is running and a browser has the page open
- WHEN `apps/web/src/App.vue` is saved with a visible text change
- THEN the browser MUST reflect the change within 2 seconds
- AND the page MUST NOT perform a full reload (HMR, not page refresh)

---

### Requirement: Hot Reload — API

The `api` service MUST reflect PHP file changes on the next request without requiring a container rebuild or restart.

#### Scenario: Editing routes/api.php is reflected on next request

- GIVEN the `api` container is running with the source directory mounted as a volume
- WHEN `apps/api/routes/api.php` is saved with a change to a route response
- THEN `GET` to that route on the next request MUST return the updated response
- AND no container restart or rebuild SHALL be required

---

### Requirement: Internal Service Networking

Services MUST communicate over Docker's internal Compose network using service names as hostnames.

#### Scenario: Web container reaches api by hostname

- GIVEN the `api` and `web` containers are on the same Compose network
- WHEN a request is issued from the `web` container to `http://api:8000`
- THEN the `api` container MUST respond as it would to any external request

#### Scenario: API container reaches db by hostname

- GIVEN the `api` and `db` containers are on the same Compose network
- WHEN the `api` container attempts a database connection to host `db` on port `5432`
- THEN the connection MUST be accepted by the `db` container

---

### Requirement: Startup Dependency and Migration

The `api` container MUST wait for the `db` container to be healthy before running migrations on startup.

#### Scenario: Migrations run after db is ready

- GIVEN the `db` container is not yet healthy
- WHEN `docker compose up --build` is executed
- THEN the `api` container MUST NOT attempt to run migrations until the `db` healthcheck passes
- AND once `db` is healthy, the `users` table migration MUST be applied automatically

#### Scenario: Users table exists after boot

- GIVEN the stack has completed cold boot
- WHEN a query `SELECT 1 FROM users LIMIT 1` is executed against the `db` container
- THEN the query MUST succeed without a "relation does not exist" error

---

### Requirement: Data Persistence

Database data MUST survive a stop/start cycle via a named Docker volume.

#### Scenario: Data persists across stop and start

- GIVEN the stack is running and a row has been inserted into any table
- WHEN `docker compose stop` is executed followed by `docker compose start`
- THEN the previously inserted row MUST still be present
- AND the named volume MUST NOT have been removed

---

### Requirement: Teardown

`docker compose down -v` MUST fully clean up all running containers, networks, and named volumes.

#### Scenario: Full teardown removes all resources

- GIVEN the stack is running with at least one named volume containing data
- WHEN `docker compose down -v` is executed
- THEN all containers MUST be removed
- AND all Compose-managed networks MUST be removed
- AND all named volumes defined in the compose file MUST be removed

---

### Requirement: Port Map

Each service MUST be reachable on its designated host port.

| Service | Host Port | Container Port |
|---------|-----------|----------------|
| `web`   | 5173      | 5173           |
| `api`   | 8000      | 8000           |
| `db`    | 5433      | 5432           |

#### Scenario: All three ports are accessible on the host

- GIVEN the stack is running
- WHEN `localhost:5173`, `localhost:8000`, and `localhost:5433` are probed (e.g., `curl` / `psql`)
- THEN each port MUST accept connections and respond with a valid protocol response
