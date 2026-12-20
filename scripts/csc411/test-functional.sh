#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
php vendor/bin/phpunit --colors=never
npm run test:e2e:headed -- "$@"
