#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
out="${1:-$(mktemp -d)}"
if (( $# > 2 )) || [[ -n "${2:-}" && "$2" != --analyse-only ]]; then
    echo "Usage: $0 [output-directory] [--analyse-only]" >&2
    exit 2
fi
echo "Checking generated SDKs in $out"
sources=()
for spec in tests/fixtures/*.{json,yaml,raml,har} tests/fixtures/raml-*/api.raml tests/fixtures/multifile-accounts/api.json; do
    case "$spec" in
        */accounts-openapi31.json) name=Accounts ;;
        */catalog-openapi31.json) name=Catalog ;;
        */casafari-openapi31.json) name=Casafari ;;
        *) name="Fixture${#sources[@]}" ;;
    esac
    options=()
    case "$spec" in
        */multifile-accounts/*|*/server-routes-*) options+=(--resolve-local-references) ;;
    esac
    echo "$spec"
    php bin/generate-sdk.php "${options[@]}" "$spec" "$out/$name" "Example\\$name" "example/${name,,}"
    sources+=("$out/$name/src")
done

# Analyse all fixtures together, in distinct namespaces, with the published runtime.
vendor/bin/phpstan analyse --level=max --no-progress --memory-limit=2G "${sources[@]}"

if [[ "${2:-}" != --analyse-only ]]; then
    for name in Accounts Catalog Casafari; do
        bash ci/install-generated.sh "$out/$name" "$name"
    done
fi
