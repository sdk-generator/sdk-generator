#!/usr/bin/env bash
# Select an unpublished runtime for CI or a benchmark before Composer installs.
# No override is applied unless SDK_RUNTIME_REF or SDK_RUNTIME_PATH is set.
set -euo pipefail
directory="${1:-.}"
if [[ -n "${SDK_RUNTIME_PATH:-}" ]]; then
  repository=$(php -r 'echo json_encode(["type" => "path", "url" => $argv[1], "options" => ["symlink" => false, "versions" => ["sdk-generator/sdk-runtime" => $argv[2]]]], JSON_THROW_ON_ERROR);' "$SDK_RUNTIME_PATH" "${SDK_RUNTIME_ALIAS:-2.1.0}")
  composer config --working-dir="$directory" repositories.runtime "$repository"
  composer require --working-dir="$directory" "sdk-generator/sdk-runtime:${SDK_RUNTIME_ALIAS:-2.1.0}" --no-update --no-interaction --quiet
elif [[ -n "${SDK_RUNTIME_REF:-}" ]]; then
  composer config --working-dir="$directory" repositories.runtime vcs https://github.com/sdk-generator/sdk-runtime
  composer require --working-dir="$directory" "sdk-generator/sdk-runtime:dev-$SDK_RUNTIME_REF as ${SDK_RUNTIME_ALIAS:-2.1.0}" --no-update --no-interaction --quiet
fi
