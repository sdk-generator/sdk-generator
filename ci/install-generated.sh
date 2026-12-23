#!/usr/bin/env bash
set -euo pipefail

# The SDK is an independent Composer project, resolved from Packagist.
composer validate --working-dir="$1" --strict --no-check-lock
composer install --working-dir="$1" --no-dev --no-interaction --prefer-dist --no-progress
composer dump-autoload --working-dir="$1" --no-dev --optimize --strict-psr --strict-ambiguous
php "$(dirname "$0")/../tests/preview-smoke.php" "$1" "$2"
