#!/usr/bin/env python3
"""Summarize non-overlapping phases of the separately instrumented first call."""
import argparse
import json
from pathlib import Path
from statistics import median


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("raw", type=Path)
    args = parser.parse_args()
    rows = [json.loads(line) for line in args.raw.read_text(encoding="utf-8").splitlines()]
    for mode in ("plain", "file-cache"):
        groups = [[row for row in rows if row["mode"] == mode and row["variant"] == v] for v in "ABC"]
        phases = list(groups[0][0]["first_profile"]["phases"])
        records = [
            ("Instrumented first call", lambda row: row["first_ns"]),
            ("All autoload", lambda row: row["first_profile"]["autoload_ns"]),
            ("Outside autoload", lambda row: row["first_ns"] - row["first_profile"]["autoload_ns"]),
        ]
        for phase in phases:
            def inclusive(row, phase=phase):
                return row["first_profile"]["phases"][phase]["inclusive_ns"]

            def exclusive(row, phase=phase):
                times = row["first_profile"]["phases"][phase]
                return times["inclusive_ns"] - times["autoload_ns"]

            records.extend(((phase + " (inclusive)", inclusive), (phase + " (excluding autoload)", exclusive)))
        print(f"## {mode}\n")
        print("| Median (µs) | A | B | C |")
        print("| --- | ---: | ---: | ---: |")
        for label, value in records:
            values = [f"{median(map(value, group)) / 1000:.1f}" for group in groups]
            print(f"| {label} | {' | '.join(values)} |")
        if mode == "plain":
            print()


if __name__ == "__main__":
    main()
