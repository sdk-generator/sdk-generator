#!/usr/bin/env python3
"""Summarize one complete Stripe timing series and retain paired-block uncertainty."""
import argparse
import itertools
import json
from pathlib import Path
import random
from statistics import median, quantiles

VARIANTS = "ABC"
MODES = ("plain", "file-cache")
METRICS = (
    ("process entry", ("process_entry_ns",), 1e6, "ms"),
    ("Composer", ("composer_ns",), 1e6, "ms"),
    ("mock setup", ("mock_ns",), 1e6, "ms"),
    ("client", ("client_ns",), 1e6, "ms"),
    ("first call", ("first_ns",), 1e6, "ms"),
    ("client + first", ("client_ns", "first_ns"), 1e6, "ms"),
    ("process to first result", ("process_to_first_ns",), 1e6, "ms"),
    ("second call", ("second_ns",), 1e3, "µs"),
    ("later calls", ("warm_ns",), 1e3, "µs/call"),
    ("client retained PHP", ("client_retained_bytes",), 1024, "KiB"),
    ("first call retained PHP", ("first_retained_bytes",), 1024, "KiB"),
    ("peak used PHP", ("peak_php_bytes",), 1024, "KiB"),
    ("peak allocated PHP", ("peak_php_allocated_bytes",), 1024, "KiB"),
    ("max RSS", ("max_rss_kib",), 1024, "MiB"),
)


def series(path):
    blocks = {}
    content = (path / "raw.jsonl").read_text(encoding="utf-8").splitlines()
    for line in content:
        row = json.loads(line)
        block = blocks.setdefault(row["block"], {})
        key = (row["mode"], row["variant"])
        if key in block:
            raise ValueError(f"duplicate sample {key} in block {row['block']}")
        block[key] = row
    if len(blocks) < 31 or sorted(blocks) != list(range(1, len(blocks) + 1)):
        raise ValueError("expected at least 31 consecutive blocks")
    expected = set(itertools.product(MODES, VARIANTS))
    for block in blocks.values():
        if block.keys() != expected or sorted(row["position"] for row in block.values()) != list(range(1, 7)):
            raise ValueError("incomplete block")
    return [blocks[index] for index in sorted(blocks)]


def values(blocks, mode, variant, fields, scale):
    def value(row):
        denominator = row["warm_calls"] if fields == ("warm_ns",) else 1
        return sum(row[field] for field in fields) / scale / denominator

    return [value(block[(mode, variant)]) for block in blocks]


def lexical_stats(samples):
    low, _, high = quantiles(samples, n=4, method="inclusive")
    return f"{median(samples):.3f} [{low:.3f}, {high:.3f}]"


def print_intervals(blocks, mode, draws):
    times = (record for record in METRICS if record[3].startswith(("ms", "µs")))
    print("| Metric | B vs A | C vs A | C vs B |")
    print("| --- | ---: | ---: | ---: |")
    for label, fields, scale, unit in times:
        groups = [values(blocks, mode, variant, fields, scale) for variant in VARIANTS]
        sampled_medians = [
            [median(samples[index] for index in draw) for draw in draws] for samples in groups
        ]
        estimates = []
        for before, after in ((0, 1), (0, 2), (1, 2)):
            ratio = (median(groups[after]) / median(groups[before]) - 1) * 100
            ratios = [(b / a - 1) * 100 for a, b in zip(sampled_medians[before], sampled_medians[after])]
            percentiles = quantiles(ratios, n=1000, method="inclusive")
            estimates.append(f"{ratio:+.1f}% [{percentiles[24]:+.1f}%, {percentiles[974]:+.1f}%]")
        print(f"| {label} | {' | '.join(estimates)} |")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("series", type=Path)
    parser.add_argument("--resamples", type=int, default=20_000)
    parser.add_argument("--seed", type=int, default=20261208)
    args = parser.parse_args()
    blocks = series(args.series)
    rng = random.Random(args.seed)
    draws = [rng.choices(range(len(blocks)), k=len(blocks)) for _ in range(args.resamples)]
    print(f"# {args.series.name}\n")
    print(f"{len(blocks)} paired blocks, {6 * len(blocks)} fresh processes. Medians [Q1, Q3]. "
          f"Relative changes use ratios of medians and 95% percentile bootstrap intervals "
          f"from {args.resamples:,} resamples of entire blocks (seed {args.seed}).\n")
    for mode in MODES:
        print(f"## {mode}\n")
        print("| Metric | Unit | A | B | C |")
        print("| --- | --- | ---: | ---: | ---: |")
        for label, fields, scale, unit in METRICS:
            cells = [lexical_stats(values(blocks, mode, variant, fields, scale)) for variant in VARIANTS]
            print(f"| {label} | {unit} | {' | '.join(cells)} |")
        print()
        print_intervals(blocks, mode, draws)
        print()
        print("| Files through | A | B | C |")
        print("| --- | ---: | ---: | ---: |")
        for phase in ("composer", "mock", "client", "first", "second", "warm"):
            counts = []
            for variant in VARIANTS:
                unique = sorted({block[(mode, variant)]["included_files"][phase] for block in blocks})
                counts.append(", ".join(map(str, unique)))
            print(f"| {phase} | {' | '.join(counts)} |")
        if mode == "plain":
            print()


if __name__ == "__main__":
    main()
