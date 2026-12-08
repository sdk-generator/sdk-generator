#!/usr/bin/env bash
# PokeAPI: ours, OpenAPI Generator and Fern, 7 interleaved runs, one fresh PHP process per sample.
# Usage: WORK=/dir PHP='php' bash run-pokeapi.sh   (WORK as left by setup.sh)
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
WORK="${WORK:?Set WORK to the directory setup.sh filled}"
PHP="${PHP:-php}"
RUNS="${RUNS:-7}"
TOOLS="${TOOLS:-ours legacy oag fern}"
rm -f "$WORK"/results-pokemon.jsonl "$WORK"/results-list.jsonl
for run in $(seq 1 "$RUNS"); do
  for sc in pokemon list; do
    [[ $sc == pokemon ]] && n=500 || n=2000
    read -ra tools <<< "$TOOLS"
    for ((index=0; index<${#tools[@]}; ++index)); do
      t="${tools[(run + index) % ${#tools[@]}]}"
      case $t in ours|legacy) a=$WORK/$t;; oag) a=$WORK/oag;; fern) a=$WORK/fern/sdks/php;; *) echo "Unknown tool: $t" >&2; exit 2;; esac
      $PHP -d opcache.enable_cli=0 "$here/bench-api.php" pokeapi "$t" "$sc" "$n" "$a/vendor/autoload.php" "$WORK/answers" >> "$WORK/results-$sc.jsonl"
    done
  done
done
php "$here/summary.php" "$WORK"/results-pokemon.jsonl "$WORK"/results-list.jsonl
