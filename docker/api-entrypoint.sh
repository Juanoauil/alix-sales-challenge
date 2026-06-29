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

# 2. Generate APP_KEY if missing
if [ -z "${APP_KEY:-}" ] || ! grep -q '^APP_KEY=base64:' .env 2>/dev/null; then
  echo "generating APP_KEY..."
  php artisan key:generate --no-interaction --force
fi

# 3. Run migrations (idempotent)
echo "running migrations..."
php artisan migrate --force

# 4. Hand off to artisan serve as PID 1
echo "starting artisan serve on 0.0.0.0:8000"
exec php artisan serve --host=0.0.0.0 --port=8000
