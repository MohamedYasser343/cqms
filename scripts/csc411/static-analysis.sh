#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
php "${1:?Provide the PHPStan 2.4.0 PHAR path}" analyse \
    --level=0 --memory-limit=512M --no-progress --no-ansi \
    app/Domain/Money.php app/Domain/SaleDiscount.php app/Domain/DailyOperations.php app/Domain/Operations.php
