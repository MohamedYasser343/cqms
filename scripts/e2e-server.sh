#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
if [[ -f bootstrap/cache/config.php ]]; then
  echo "Run E2E from an uncached checkout so production database configuration cannot be reused." >&2
  exit 1
fi
export DB_URL=
cqms_test_port="${CQMS_E2E_PORT:-8097}"
export PHP_CLI_SERVER_WORKERS=5
export APP_ENV=testing APP_DEBUG=false DB_CONNECTION=sqlite DB_DATABASE="$PWD/storage/cqms-e2e.sqlite" SESSION_DRIVER=file CACHE_STORE=array APP_URL="http://127.0.0.1:$cqms_test_port"
if [[ "${CQMS_REUSE_TEST_DB:-0}" != 1 ]]; then
  rm -f "$DB_DATABASE" "$DB_DATABASE-wal" "$DB_DATABASE-shm"
  touch "$DB_DATABASE"
  php artisan migrate --force --no-interaction >/tmp/cqms-e2e-migrate.log
  php artisan cqms:test-seed >/tmp/cqms-e2e-seed.log
fi
# Cache compiled PHP across requests, as on the production PHP-FPM host.
# Keep timestamp validation enabled so this remains safe for local development.
cd public
exec php -d opcache.enable_cli=1 -d opcache.validate_timestamps=1 -d opcache.revalidate_freq=0 \
  -S "127.0.0.1:$cqms_test_port" -t . \
  ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
