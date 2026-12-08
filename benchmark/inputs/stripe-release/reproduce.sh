#!/usr/bin/env bash
# Usage: bash reproduce.sh GENERATOR_REPO RUNTIME_REPO STRIPE_REPO NEW_OUTPUT
set -euo pipefail
export LC_ALL=C

# Git for Windows must preserve Linux container paths passed to docker.exe.
if command -v cygpath >/dev/null; then
    docker() { MSYS2_ARG_CONV_EXCL='*' command docker "$@"; }
    docker_path() { cygpath -am "$1"; }
else
    docker_path() { printf '%s\n' "$1"; }
fi
[[ $# == 4 ]] || { head -n 2 "$0"; exit 2; }
generator="$(cd "$1" && pwd)"
runtime="$(cd "$2" && pwd)"
stripe="$(cd "$3" && pwd)"
mkdir "$4"
output="$(cd "$4" && pwd)"
here="$(cd "$(dirname "$0")" && pwd)"
recipe="$(cd "$here/../../.." && pwd)"
locks="$here/../results/2026-12-08-stripe-release/locks"
inputs="$output/inputs"
mkdir "$inputs"

generator_200=2cdc585cf22af13f2a6676d55850406a00bb3e6b
generator_candidate=1fd6c8fb9e671ff1e21a84da40d3761b79c1b3ee
runtime_200=7627a2a6765a157db30268bb9b471975cf1f198a
runtime_candidate=5848aa85ef9d65334fbaef53782f66df897e8fa7
contract=6872378a0b0e7db9619f5527300197cf7efccb48
[[ "$(git -C "$generator" rev-parse 'v2.0.0^{commit}')" == "$generator_200" ]]
[[ "$(git -C "$runtime" rev-parse 'v2.0.0^{commit}')" == "$runtime_200" ]]
git -C "$generator" archive --output="$inputs/generator-200.tar" "$generator_200"
git -C "$generator" archive --output="$inputs/generator-candidate.tar" "$generator_candidate"
git -C "$runtime" archive --output="$inputs/runtime-200.tar" "$runtime_200"
git -C "$runtime" archive --output="$inputs/runtime-candidate.tar" "$runtime_candidate"
git -C "$stripe" show "$contract:contract/stripe-spec3.json" > "$inputs/stripe-spec3.json"

if [[ -z "${STRIPE_IMAGE:-}" ]]; then
    STRIPE_IMAGE=sdk-stripe-release-replay:8.4.28
    docker build --platform linux/amd64 --tag "$STRIPE_IMAGE" --file "$(docker_path "$here/Dockerfile")" "$(docker_path "$here")"
fi
docker_image="$(docker image inspect "$STRIPE_IMAGE" --format '{{.Id}}')"
docker_server="$(docker version --format '{{.Server.Version}}')"
cat > "$inputs/revisions.json" <<JSON
{
  "generator-200": "$generator_200",
  "generator-candidate": "$generator_candidate",
  "runtime-200": "$runtime_200",
  "runtime-candidate": "$runtime_candidate",
  "contract": "$contract",
  "docker_image": "$docker_image",
  "docker_server": "$docker_server"
}
JSON

session="sdk-stripe-$(date +%Y%m%d%H%M%S)-$RANDOM"
docker volume create "$session"
docker run --rm --name "$session-prep" \
    --mount "type=volume,source=$session,target=/bench" \
    --mount "type=bind,source=$(docker_path "$inputs"),target=/inputs,readonly" \
    --mount "type=bind,source=$(docker_path "$recipe"),target=/recipe,readonly" \
    --mount "type=bind,source=$(docker_path "$locks"),target=/locks,readonly" \
    --entrypoint bash "$docker_image" \
    -lc 'sed "s/\r$//" /recipe/benchmark/inputs/stripe-release/prepare.sh > /tmp/prepare.sh && bash /tmp/prepare.sh' \
    2>&1 | tee "$output/prepare.log"

cpu=()
if [[ -n "${STRIPE_CPU:-}" ]]; then cpu=(--cpuset-cpus "$STRIPE_CPU"); fi
container="$session-measure"
docker run --rm -d --name "$container" --network none --read-only "${cpu[@]}" \
    --tmpfs '/measure:rw,nosuid,nodev,size=512m' \
    --mount "type=volume,source=$session,target=/bench,readonly" \
    --mount "type=bind,source=$(docker_path "$here"),target=/recipe,readonly" \
    --entrypoint sleep "$docker_image" infinity
trap 'docker stop "$container" >/dev/null' EXIT
docker exec "$container" bash -lc '
    set -e
    mkdir /measure/harness
    cp /recipe/call.php /recipe/measure.php /measure/harness/
    for file in /measure/harness/*.php; do php -l "$file"; done
    php /measure/harness/measure.php /measure/series-1 20261208 60
    php /measure/harness/measure.php /measure/series-2 20261209 60
    bash /recipe/manifest.sh > /measure/environment.txt
    php /recipe/profile.php /measure/profile-harness
    php /measure/profile-harness/measure.php /measure/profile 20261210 48
'
docker exec "$container" cat /measure/environment.txt > "$output/environment.txt"
for series in series-1 series-2 profile; do
    mkdir "$output/$series"
    for file in raw.jsonl run.json preflight.json; do
        docker exec "$container" cat "/measure/$series/$file" > "$output/$series/$file"
    done
    if [[ "$series" == profile ]]; then
        "${STRIPE_PYTHON:-python3}" "$here/summarize-profile.py" "$output/$series/raw.jsonl" > "$output/$series/SUMMARY.md"
    else
        "${STRIPE_PYTHON:-python3}" "$here/summarize.py" "$output/$series" > "$output/$series/SUMMARY.md"
    fi
done
printf 'Replay results: %s\n' "$output"
printf 'Prepared Docker volume: %s\n' "$session"
