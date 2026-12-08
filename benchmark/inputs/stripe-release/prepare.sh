#!/usr/bin/env bash
# Run in the preparation container. /inputs and /recipe are read-only.
set -euo pipefail
export COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_CACHE_DIR=/bench/composer-cache LC_ALL=C
mkdir -p /tmp/stripe-php-conf
printf 'memory_limit=1G\n' > /tmp/stripe-php-conf/memory.ini
export PHP_INI_SCAN_DIR=:/tmp/stripe-php-conf
cd /bench
mkdir -p sources sdk evidence/locks harness
printf '%s  %s\n' 7cff4cc46d0654101a36a3302f7544640f5f73e4f3cad6f264f0e23c19fa1776 /inputs/stripe-spec3.json | sha256sum --check
cp /inputs/stripe-spec3.json /inputs/revisions.json evidence/
cp evidence/stripe-spec3.json stripe-spec3.json
for name in generator-200 generator-candidate runtime-200 runtime-candidate; do
    mkdir "sources/$name"
    tar -xf "/inputs/$name.tar" -C "sources/$name"
done
sed 's/\r$//' /recipe/ci/use-runtime.sh > harness/use-runtime.sh
cp /recipe/benchmark/competitors/stripe-call.php harness/

# The runtime constraint is identical on both generator revisions. The SDK
# runtime constraint is ^2.0.0 (A/B) or ^2.1.0 (C). Install from each exact source.
runtime_pins=(
    guzzlehttp/guzzle:7.17.4 guzzlehttp/promises:2.6.2 guzzlehttp/psr7:2.13.7
    opis/json-schema:2.6.3 opis/string:2.2.0 opis/uri:1.2.0
    psr/http-client:1.0.3 psr/http-factory:1.1.0 psr/http-message:2.0
    ralouphie/getallheaders:3.0.3 sdk-generator/typed-array:1.4.0
    symfony/deprecation-contracts:3.8.1 symfony/polyfill-php80:1.43.0
)
install_package() (
    local directory="$1" lock_name="$2" runtime="$3" version="$4"
    shift 4
    cd "$directory"
    cp composer.json "/bench/evidence/$lock_name.original.json"
    SDK_RUNTIME_PATH="/bench/sources/$runtime" SDK_RUNTIME_ALIAS="$version" bash /bench/harness/use-runtime.sh .
    if [[ -f "/locks/$lock_name.lock" ]]; then
        cp "/locks/$lock_name.lock" composer.lock
        composer install --no-dev --no-interaction --no-progress --prefer-dist
    else
        local constraints=()
        local pin
        for pin in "$@"; do constraints+=(--with "$pin"); done
        composer update --no-dev --no-interaction --no-progress --prefer-dist "${constraints[@]}"
    fi
    composer check-platform-reqs --no-dev
    cp composer.lock "/bench/evidence/locks/$lock_name.lock"
    cp composer.json "/bench/evidence/$lock_name.composer.json"
)
install_package sources/generator-200 generator-200 runtime-200 2.0.0 "${runtime_pins[@]}"
# Match every production generator dependency to the baseline resolution.
mapfile -t generator_pins < <(php -r '
    foreach (json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR)["packages"] as $package) {
        if ($package["name"] !== "sdk-generator/sdk-runtime") {
            echo $package["name"], ":", $package["version"], PHP_EOL;
        }
    }
' evidence/locks/generator-200.lock)
install_package sources/generator-candidate generator-candidate runtime-candidate 2.1.0 "${generator_pins[@]}"

generate_sdk() (
    local variant="$1"
    legacy=()
    generator=generator-candidate
    runtime=runtime-candidate
    version=2.1.0
    case "$variant" in
        A) generator=generator-200; runtime=runtime-200; version=2.0.0 ;;
        B) legacy=(--legacy-inputs) ;;
    esac
    echo "Generating SDK $variant"
    php "sources/$generator/bin/generate-sdk.php" "${legacy[@]}" stripe-spec3.json "sdk/$variant" StripeSDK bench/stripe \
        > "evidence/$variant.generation.log" 2>&1 || { tail -n 40 "evidence/$variant.generation.log"; exit 1; }
    echo "Installing SDK $variant"
    install_package "sdk/$variant" "$variant" "$runtime" "$version" "${runtime_pins[@]}"
    # Verify installation of the exact selected runtime source, independently of its Composer alias.
    diff -qr "sources/$runtime/src" "sdk/$variant/vendor/sdk-generator/sdk-runtime/src"
    php -d opcache.enable_cli=0 harness/stripe-call.php ours "sdk/$variant/vendor/autoload.php"
)
jobs=()
for variant in A B C; do
    generate_sdk "$variant" & jobs+=("$!")
done
status=0
for pid in "${jobs[@]}"; do wait "$pid" || status=1; done
if [[ $status != 0 ]]; then exit "$status"; fi
# No generators, Composer or source writes are involved in measurement.
du -sh sdk/*
