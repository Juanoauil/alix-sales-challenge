#!/usr/bin/env bash
set -euo pipefail

# 1. Wait for db to accept connections
i=0
until pg_isready -h "${DB_HOST:-db}" -p "${DB_PORT:-5432}" -U "${DB_USERNAME:-alix}" >/dev/null 2>&1; do
  i=$((i+1))
  if [ "$i" -ge 30 ]; then
    echo "db never became ready after 30 attempts" >&2
    exit 1
  fi
  echo "waiting for db (${i}/30)..."
  sleep 1
done
echo "db is ready"

# 2. Ensure .env exists (Laravel needs the file to read AND write APP_KEY)
if [ ! -f .env ]; then
  echo "creating .env from .env.example..."
  cp .env.example .env
fi

# 3. Generate APP_KEY if missing
if ! grep -q '^APP_KEY=base64:' .env; then
  echo "generating APP_KEY..."
  php artisan key:generate --no-interaction --force
fi

# 4. Run migrations (idempotent)
echo "running migrations..."
php artisan migrate --force

# 5. Seed database (idempotent — DatabaseSeeder skips if users already exist)
echo "seeding database..."
php artisan db:seed --force

# 6. Hand off to artisan serve as PID 1
echo "starting artisan serve on 0.0.0.0:8000"
exec php artisan serve --host=0.0.0.0 --port=8000
