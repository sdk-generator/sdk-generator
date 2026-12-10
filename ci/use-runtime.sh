#!/usr/bin/env bash
# Select an unpublished runtime for CI or a benchmark before Composer installs.
# No override is applied unless SDK_RUNTIME_REF or SDK_RUNTIME_PATH is set.
set -euo pipefail
directory="${1:-.}"
PHP_CMD="${PHP:-php}"
COMPOSER_CMD="${COMPOSER_BIN:-composer}"
# TYPED_ARRAY_PATH selects an unpublished typed-array the same way (the runtime and generated SDKs require it).
if [[ -n "${TYPED_ARRAY_PATH:-}" ]]; then
  repository=$($PHP_CMD -r 'echo json_encode(["type" => "path", "url" => $argv[1], "options" => ["symlink" => false, "versions" => ["sdk-generator/typed-array" => $argv[2]]]], JSON_THROW_ON_ERROR);' "$TYPED_ARRAY_PATH" "${TYPED_ARRAY_ALIAS:-1.5.0}")
  $COMPOSER_CMD config --working-dir="$directory" repositories.typed-array "$repository"
fi
if [[ -n "${SDK_RUNTIME_PATH:-}" ]]; then
  repository=$($PHP_CMD -r 'echo json_encode(["type" => "path", "url" => $argv[1], "options" => ["symlink" => false, "versions" => ["sdk-generator/sdk-runtime" => $argv[2]]]], JSON_THROW_ON_ERROR);' "$SDK_RUNTIME_PATH" "${SDK_RUNTIME_ALIAS:-2.1.0}")
  $COMPOSER_CMD config --working-dir="$directory" repositories.runtime "$repository"
  $COMPOSER_CMD require --working-dir="$directory" "sdk-generator/sdk-runtime:${SDK_RUNTIME_ALIAS:-2.1.0}" --no-update --no-interaction --quiet
elif [[ -n "${SDK_RUNTIME_REF:-}" ]]; then
  $COMPOSER_CMD config --working-dir="$directory" repositories.runtime vcs https://github.com/sdk-generator/sdk-runtime
  $COMPOSER_CMD require --working-dir="$directory" "sdk-generator/sdk-runtime:dev-$SDK_RUNTIME_REF as ${SDK_RUNTIME_ALIAS:-2.1.0}" --no-update --no-interaction --quiet
fi
