# Alix Sales Challenge

Monorepo con backend Laravel 11 (API REST) y frontend Vue 3 (SPA). Gestión de ventas con reglas de negocio transaccionales.

## Contexto del dominio

Herramienta interna de back-office para un equipo comercial. El sistema modela:

- **Clientes** que compran **productos** (bienes con stock) o **servicios** (asociados obligatoriamente a un producto de soporte — no hay servicio sin producto).
- **Ventas** (`sales`) que agrupan múltiples ítems (`sale_items`) — combinación de productos y servicios — sobre un cliente y fecha determinados.
- Un **vendedor** autenticado (admin) que registra ventas, mantiene el catálogo (clientes / productos / servicios) y consulta un dashboard con KPIs (revenue, ventas por día, top clientes, top productos).

Cosas que **NO es** este sistema:
- No es una tienda pública ni un carrito público — todas las rutas requieren auth.
- Las ventas son **append-only**: no se editan ni se borran. Un error se corrige con una venta compensatoria.
- No hay multi-tenant, no hay roles, no hay checkout.

El corazón del sistema son las **cinco reglas de negocio** que se ejecutan transaccionalmente en `SaleService::create()` (ver sección "Reglas de negocio" más abajo). Cualquier cambio en el flujo de ventas pasa por ahí.

## Layout

```
apps/
  api/     Laravel 11 · PHP 8.2+ · PostgreSQL 16 · Sanctum SPA auth
  web/     Vue 3 · Vite · TypeScript · Pinia · Tailwind v4 · shadcn-vue
docker/    Dockerfiles + entrypoints
openspec/  Spec-Driven Development (proposals + specs por change)
```

No hay `package.json` ni `composer.json` en la raíz. No hay Turborepo/Nx. Cada app se maneja sola.

## Stack

**Backend (`apps/api`)**
- Laravel 11.31, PHP 8.2+, PostgreSQL 16
- Auth: Sanctum 4.0 (SPA cookies httpOnly + CSRF, NO tokens Bearer)
- Testing: PHPUnit 11
- Lint: Laravel Pint

**Frontend (`apps/web`)**
- Vue 3.5 + `<script setup lang="ts">`, TypeScript strict
- Vite 8, pnpm 11 (via corepack)
- Vue Router 4, Pinia 3
- Axios 1.18 (`withCredentials: true`)
- Vee-Validate 4 + Zod 4 para forms
- shadcn-vue 2.7 (sobre reka-ui), AG Grid 36, AG Charts 14
- Tailwind CSS 4.3 (vía `@tailwindcss/vite`, JIT)
- Testing: Vitest 4 + `@vue/test-utils`

## Cómo levantar el proyecto

**Vía Docker (recomendado, todo integrado):**
```bash
docker compose up --build     # primera vez
docker compose up             # subsecuente
docker compose down -v        # limpiar todo incluyendo volúmenes
```

Servicios:
- `api`: http://localhost:8000
- `web`: http://localhost:5173
- `db`: PostgreSQL en `localhost:5433` (host) → `5432` (interno)

El entrypoint del API corre migraciones + seeders automáticamente (idempotente). Usuario admin sembrado: `admin@alix.com` / `password`.

**Vía comandos directos:**
```bash
# Backend
cd apps/api
php artisan serve         # dev server :8000
php artisan migrate       # migraciones
php artisan db:seed       # seed idempotente
php artisan test          # PHPUnit
php artisan pint          # lint + fix

# Frontend
cd apps/web
pnpm install
pnpm run dev              # dev :5173
pnpm run build            # bundle prod (vue-tsc -b + vite build)
pnpm run test             # Vitest
```

## Rutas API

Todas bajo `/api`, en `apps/api/routes/api.php`. Guard: `auth:sanctum` excepto `login` y `health`.

```
POST   /api/login
GET    /api/user           (auth)
POST   /api/logout         (auth)

GET    /api/health         (público)

CRUD /api/clients
CRUD /api/products
CRUD /api/services

GET    /api/sales          (?client_id, ?date_from, ?date_to, ?per_page)
POST   /api/sales          (transactional, aplica reglas)
GET    /api/sales/{id}
# NO existe PATCH ni DELETE de sales — append-only

GET    /api/dashboard      (?period=7d|30d|90d)
```

## Modelo de datos

- `clients`, `products`, `services` → SoftDeletes (permiten historia)
- `sales`, `sale_items` → sin SoftDeletes (financieros, append-only)
- `services.required_product_id` es **obligatorio**: todo servicio requiere un producto
- `sale_items` tiene XOR constraint: `product_id` o `service_id`, nunca los dos
- `sale_items` guarda snapshot: `item_name`, `unit_price`, `subtotal` congelados

## Reglas de negocio (críticas)

Todo en `apps/api/app/Services/SaleService.php`, dentro de una `DB::transaction()`. Cualquier violación lanza excepción tipada y hace rollback:

1. **Secuencia diaria por cliente**: unique `(client_id, sale_date, daily_sequence)`.
2. **Máx 3 clientes distintos por producto por día**: contando venta directa + indirecta vía servicio → `ThreeClientsCapExceededException`.
3. **Stock suficiente**: suma demanda directa + indirecta → `InsufficientStockException`.
4. **Decremento de stock atómico** dentro de la transacción.
5. **Máx 3 compras del mismo producto por cliente por día** → `ClientProductPurchaseCapExceededException`.

**Prevención de deadlocks**: locks `SELECT FOR UPDATE` sobre `products` en orden ASC de `id`. No cambiar el orden sin entender el por qué.

## Convenciones y patrones (ADRs implícitos)

- **Thin controllers**: validación en Form Requests, lógica en Service/Model, salida en JSON Resources.
- **Service layer solo cuando hay transacción + reglas** (ej: `SaleService`). Dashboard es puro `SELECT` → sin Service.
- **JSON Resources sin wrapping** (`JsonResource::withoutWrapping()` en `AppServiceProvider`).
- **`withTrashed()`** en eager-loads de sales/dashboard para no romper historial cuando se soft-deletea un cliente/producto/servicio.
- **Sales son append-only**: no hay update ni delete. Errores se corrigen con una venta compensatoria.

## Frontend — cosas importantes

- **Auth es 100% cookie httpOnly**. No hay tokens en localStorage. Antes del `POST /api/login`, el cliente hace `GET /sanctum/csrf-cookie` para obtener el `XSRF-TOKEN`.
- **Axios cliente** (`src/api/client.ts`): `withCredentials: true`, interceptor 401 → redirect a `/login`, con carve-out `config.silent === true` para probes silenciosas.
- **Router guard** (`src/router/index.ts`): en cold start hace `fetchUser()` silencioso solo si `sessionStorage` tiene hint de sesión activa. Evita 401 noise.
- **Pinia stores** por entidad. Sales store es READ-ONLY (no expone `update`/`remove`).
- **Forms**: Vee-Validate + Zod schema en `src/schemas/`. NO validar a mano.
- **UI**:
  - `Sheet` para crear
  - `Dialog` para ver detalle (read-only, especialmente sales)
  - AG Grid para tablas, AG Charts para dashboard
  - Design tokens en `apps/web/DESIGN.md` (Material Design 3, azul corporativo `#00347f`)
- **Paths alias**: `@/` → `src/` (definido en `vite.config.ts` y `tsconfig.app.json`).

## Testing

- **Backend**: `apps/api/tests/Feature/*Test.php` (PHPUnit). Un test por controller + `AuthTest`.
- **Frontend**: `*.spec.ts` co-ubicados con stores/views (Vitest + jsdom).

## Linting, formateo y git hooks

- **Backend**: `Laravel Pint` (PHP CS Fixer wrapper). Correr con `php artisan pint` desde `apps/api`.
- **Frontend**:
  - `ESLint 9` flat config en `apps/web/eslint.config.js`. Incluye `eslint-plugin-vue` + `@vue/eslint-config-typescript` + `@vue/eslint-config-prettier` (skip-formatting).
  - `Prettier 3` con config en `apps/web/.prettierrc.json` (semi false, single quotes, printWidth 100, trailingComma all).
  - Scripts: `pnpm lint`, `pnpm lint:check`, `pnpm format`, `pnpm format:check`, `pnpm type-check`.
  - Los componentes shadcn en `src/components/ui/` están **excluidos** del lint/format (código copiado upstream, no lo tocamos).
- **Git hooks**: `lefthook.yml` en la raíz. Pre-commit corre en paralelo Pint (backend), ESLint (frontend) y Prettier (frontend) SOLO sobre archivos staged.
- **Setup inicial** (una vez por dev): `brew install lefthook && lefthook install` desde la raíz del repo.

## Reglas de trabajo en este repo

- **No usar `cat`, `grep`, `find`, `sed`, `ls`**. Usar `bat`, `rg`, `fd`, `sd`, `eza`.
- **No hacer build después de cambios** (`pnpm build` / `composer install`) salvo pedido explícito.
- **Nunca commitear proactivamente**. Esperar a que el usuario diga "commit"/"commiteá".
- **Commits**: prefijo `{BRANCH-NAME}: descripción`. Rama actual: `git branch --show-current`. Rama `main` → `main: descripción`. Sin AI attribution ni Co-Authored-By.
- **Nunca abrir PRs**. El usuario los abre. Claude prepara branch + commit + push como mucho.
- **SDD**: cambios grandes pasan por `openspec/` (proposal → spec → design → tasks → apply → verify → archive).

## Puntos ciegos frecuentes

- Modificar `SaleService` sin correr `SaleControllerTest` es garantía de romper alguna regla silenciosamente. Correr los tests.
- Cambiar el orden de locks en `SaleService::create()` = deadlocks bajo concurrencia.
- Agregar campos a `sale_items` sin actualizar el snapshot pattern rompe la integridad histórica.
- Tocar auth flow sin respetar la secuencia `csrf-cookie → login` rompe el 419 (token mismatch).
- Formularios sin schema Zod → validación inconsistente entre front y back.
