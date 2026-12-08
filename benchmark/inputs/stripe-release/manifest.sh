#!/usr/bin/env bash
# Run after timing in the same container. /bench must remain read-only.
set -euo pipefail
export LC_ALL=C
cd /bench
printf '[System]\n'
uname -a
cat /etc/os-release
grep -m1 '^model name' /proc/cpuinfo
grep '^Cpus_allowed_list:' /proc/self/status
for path in /sys/fs/cgroup/cpu.max /sys/fs/cgroup/memory.max; do
    if [[ -r "$path" ]]; then printf '%s: ' "$path"; cat "$path"; fi
done
dpkg-query -W git unzip libicu-dev libzip-dev libc6
printf '\n[PHP and Composer]\n'
php -v
php --ini
php -m
COMPOSER_ALLOW_SUPERUSER=1 composer --version
sha256sum "$(command -v php)" "$(command -v composer)"
printf '\n[Inputs and code]\n'
cat evidence/revisions.json
printf '\n'
sha256sum stripe-spec3.json evidence/locks/*.lock /measure/harness/*.php
for variant in A B C; do
    (
        cd "sdk/$variant"
        printf '%s\n' "$variant"
        for directory in src vendor/sdk-generator/sdk-runtime/src; do
            printf '%s files/bytes/sha256: ' "$directory"
            find "$directory" -type f -name '*.php' -printf '%s\n' | awk '{total += $1} END {printf "%d %d ", NR, total}'
            find "$directory" -type f -name '*.php' -print0 | sort -z | xargs -0 sha256sum | sha256sum
        done
        php -r '
            $packages = json_decode(file_get_contents("vendor/composer/installed.json"), true, flags: JSON_THROW_ON_ERROR);
            foreach ($packages["packages"] as $package) {
                printf("%s %s %s\n", $package["name"], $package["version"], $package["dist"]["reference"] ?? "-");
            }
        ' > "/measure/$variant.packages.txt"
        cat "/measure/$variant.packages.txt"
    )
done
for variant in B C; do
    diff -u <(grep -v '^sdk-generator/sdk-runtime ' /measure/A.packages.txt) \
        <(grep -v '^sdk-generator/sdk-runtime ' "/measure/$variant.packages.txt")
done
