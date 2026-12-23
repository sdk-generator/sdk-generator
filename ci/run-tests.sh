#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

find src bin tests ci -type f -name '*.php' -print0 | xargs -0 -r -n 50 php -l
composer dump-autoload --optimize --strict-psr --strict-ambiguous
options=()
if [[ "${1:-}" == --coverage ]]; then
    mkdir -p coverage
    options+=(--coverage-text --coverage-clover coverage/clover.xml)
fi
vendor/bin/phpunit -c phpunit.xml --fail-on-empty-test-suite "${options[@]}"
