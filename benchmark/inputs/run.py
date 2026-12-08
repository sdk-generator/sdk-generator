#!/usr/bin/env python3
"""Repeat public-API and cold-call audits for default, legacy and OpenAPI SDKs.

First run competitors/setup.sh (SKIP_FERN=1 is supported), then:
WORK=/tmp/bench SDK_RUNTIME_CHECKOUT=/path/sdk-runtime python3 benchmark/inputs/run.py prepare
WORK=/tmp/bench SDK_RUNTIME_CHECKOUT=/path/sdk-runtime python3 benchmark/inputs/run.py measure
Runtime selection for generated packages uses ci/use-runtime.sh's environment.
"""
import hashlib
import json
import os
from pathlib import Path
import platform
import re
import shutil
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[2]
WORK = Path(os.environ["WORK"]).resolve()
RUNTIME = Path(os.environ["SDK_RUNTIME_CHECKOUT"]).resolve()
OUT = WORK / "input-audit"
PHP = os.environ.get("PHP", "php")
MODES = ("ours", "legacy", "oag")
UA = "sdk-generator-benchmark/1.0 (https://github.com/sdk-generator/sdk-generator)"


def command(args, **kwargs):
    return subprocess.check_output([str(a) for a in args], text=True, **kwargs)


def download(url, target):
    target.parent.mkdir(parents=True, exist_ok=True)
    if not target.is_file():
        subprocess.run(["curl", "-fLsS", "--retry", "2", "--max-time", "90", "-A", UA, "-o", str(target), url], check=True)


def build(spec, dest, mode, namespace, options=()):
    if dest.exists():
        shutil.rmtree(dest)
    dest.parent.mkdir(parents=True, exist_ok=True)
    with dest.with_suffix(".log").open("w") as log:
        if mode == "oag":
            subprocess.run(["java", "-Xmx3g", "-jar", str(WORK / "openapi-generator-cli-7.26.0.jar"), "generate", "--skip-validate-spec", "-g", "php", "-i", str(spec), "-o", str(dest),
                            "--additional-properties=invokerPackage=" + namespace + ",composerPackageName=bench/audit,library=guzzle,modern=true",
                            "--global-property=modelDocs=false,apiDocs=false,modelTests=false,apiTests=false"], stdout=log, stderr=log, check=True)
        else:
            flags = ["--legacy-inputs"] if mode == "legacy" else []
            subprocess.run([PHP, str(ROOT / "bin/generate-sdk.php"), *flags, *options, str(spec), str(dest), namespace, "bench/audit"], stdout=log, stderr=log, check=True)
            subprocess.run(["bash", str(ROOT / "ci/use-runtime.sh"), str(dest)], stdout=log, stderr=log, check=True)
        subprocess.run(["composer", "install", "--working-dir=" + str(dest), "--no-dev", "--prefer-dist", "--no-interaction", "--no-progress", "--quiet"], stdout=log, stderr=log, check=True)


def prepare():
    specs = OUT / "specs"
    specs.mkdir(parents=True, exist_ok=True)
    casafari = os.environ.get("CASAFARI_SPEC")
    if casafari:
        shutil.copyfile(casafari, specs / "casafari.json")
    else:
        download("https://raw.githubusercontent.com/sdk-generator/casafari-sdk/master/contract/openapi.json", specs / "casafari.json")
    download("https://api.met.no/weatherapi/locationforecast/2.0/swagger", specs / "metno.json")
    download("https://api.apis.guru/v2/specs/wikimedia.org/1.0.0/swagger.json", specs / "wikimedia.json")
    answers = {
        "metno": {
            "compact": "https://api.met.no/weatherapi/locationforecast/2.0/compact?lat=41.39&lon=2.17",
            "complete": "https://api.met.no/weatherapi/locationforecast/2.0/complete?lat=41.39&lon=2.17",
        },
        "wikimedia": {
            "top": "https://wikimedia.org/api/rest_v1/metrics/pageviews/top/en.wikipedia/all-access/2024/01/all-days",
            "article": "https://wikimedia.org/api/rest_v1/metrics/pageviews/per-article/en.wikipedia/all-access/user/Albert_Einstein/daily/20240101/20240131",
        },
    }
    for api, cases in answers.items():
        for case, url in cases.items():
            download(url, OUT / "answers" / api / (case + ".json"))
            json.loads((OUT / "answers" / api / (case + ".json")).read_text())
    for api, namespace, options in [("casafari", "CasafariSDK", []), ("metno", "MetNoSDK", ["--server=https://api.met.no", "--skip-unsupported"]), ("wikimedia", "WikimediaSDK", ["--skip-unsupported"])]:
        for mode in MODES:
            print("Build", api, mode, flush=True)
            build(specs / (api + ".json"), OUT / api / mode, mode, "OpenAPI\\Client" if mode == "oag" else namespace, options)
    for spec in ("accounts-openapi30", "orders-openapi30"):
        for mode in MODES:
            base = OUT / "cold" / mode
            build(RUNTIME / "audit/specs" / (spec + ".json"), base / (("oag-" if mode == "oag" else "ours-") + spec), mode, "Oag" if mode == "oag" else "Ours")
    prepare_write()


def prepare_write():
    specs = OUT / "specs"
    specs.mkdir(parents=True, exist_ok=True)
    shutil.copyfile(ROOT / 'tests/fixtures/separate-inputs-openapi31.json', specs / 'write.json')
    for mode in ("ours", "legacy"):
        build(specs / "write.json", OUT / "write" / mode, mode, "Inputs")


def measure():
    runs = int(os.environ.get("RUNS", "7"))
    cold_runs = int(os.environ.get("COLD_RUNS", "41"))
    raw = OUT / "raw.jsonl"
    raw.parent.mkdir(parents=True, exist_ok=True)
    shutil.rmtree(OUT / "opcache", ignore_errors=True)
    with raw.open("w") as output:
        def sample(args, env, scenario, mode, trial, calls=None):
            result = command([PHP, "-d", "opcache.enable_cli=0", *args], env=os.environ | env)
            row = json.loads(result)
            row.update(tool=mode, scenario=scenario, trial=trial)
            if calls is not None:
                row["calls"] = calls
            output.write(json.dumps(row) + "\n")
            output.flush()

        for trial in range(runs):
            for case in ("form", "json", "query-header-cookie"):
                for mode in (("ours", "legacy") if trial % 2 else ("legacy", "ours")):
                    sample([str(ROOT / "benchmark/inputs/bench-write.php"), mode, case, str(OUT / "write" / mode), "10000"], {}, "write/" + case, mode, trial + 1, 10000)

        for trial in range(runs):
            modes = MODES[trial % 3:] + MODES[:trial % 3]
            for api, cases in [("casafari", {"types": 2000, "location": 2000}), ("metno", {"compact": 500, "complete": 500}), ("wikimedia", {"article": 2000, "top": 500})]:
                for case, calls in cases.items():
                    for mode in modes:
                        env = {"AUTOLOAD": str(OUT / api / mode / "vendor/autoload.php"), "ANSWERS": str(OUT / "answers" / api)}
                        args = [str(RUNTIME / "audit/bench-casafari.php"), mode, case, str(calls)] if api == "casafari" else [str(RUNTIME / "audit/bench-api.php"), api, mode, case, str(calls)]
                        print("Measure", trial + 1, api, case, mode, flush=True)
                        sample(args, env, api + "/" + case, mode, trial + 1, calls)

        for spec in ("accounts-openapi30", "orders-openapi30"):
            for cache in (False, True):
                scenario = spec + ("/opcache" if cache else "/plain")
                for trial in range(cold_runs + (1 if cache else 0)):
                    modes = MODES[trial % 3:] + MODES[:trial % 3]
                    for mode in modes:
                        base = OUT / "cold" / mode
                        sdk = base / (("oag-" if mode == "oag" else "ours-") + spec)
                        env = os.environ | {"AUDIT_AUTOLOAD": str(sdk / "vendor/autoload.php"), "AUDIT_OUT": str(base), "AUDIT_SPEC": spec}
                        flags = ["-d", "opcache.enable_cli=1", "-d", "opcache.file_cache_only=1", "-d", "opcache.file_cache=" + str(OUT / "opcache" / mode / spec)] if cache else ["-d", "opcache.enable_cli=0"]
                        if cache:
                            (OUT / "opcache" / mode / spec).mkdir(parents=True, exist_ok=True)
                        row = json.loads(command([PHP, *flags, RUNTIME / "audit/bench-cold.php", "oag" if mode == "oag" else "ours"], env=env))
                        if cache and trial == 0:
                            continue  # One unmeasured process fills the OPcache file cache for each SDK.
                        row.update(tool=mode, scenario=scenario, trial=trial if cache else trial + 1)
                        output.write(json.dumps(row) + "\n")
                output.flush()
            for trial in range(runs):
                modes = MODES[trial % 3:] + MODES[:trial % 3]
                for mode in modes:
                    base = OUT / "cold" / mode
                    sdk = base / (("oag-" if mode == "oag" else "ours-") + spec)
                    env = os.environ | {"AUDIT_AUTOLOAD": str(sdk / "vendor/autoload.php"), "AUDIT_OUT": str(base), "AUDIT_SPEC": spec}
                    text = command([PHP, "-d", "opcache.enable_cli=0", RUNTIME / "audit/bench.php", "oag" if mode == "oag" else "ours", "20000"], env=env)
                    match = re.search(r": ([0-9.]+) us/call, init ([0-9.]+) ms, peak ([0-9.]+) MiB", text)
                    if not match:
                        raise RuntimeError(text)
                    output.write(json.dumps(dict(tool=mode, scenario=spec + "/warm", trial=trial + 1, calls=20000, us_per_call=float(match[1]), init_ms=float(match[2]), php_peak_kib=float(match[3]) * 1024)) + "\n")

    sizes = {}
    sdks = {api: {mode: OUT / api / mode for mode in MODES} for api in ("casafari", "metno", "wikimedia")}
    sdks["pokeapi"] = {mode: WORK / mode for mode in MODES}
    sdks["stripe"] = {mode: WORK / "stripe" / mode for mode in MODES}
    for api, modes in sdks.items():
        sizes[api] = {}
        for mode, directory in modes.items():
            sources = list((directory / ("lib" if mode == "oag" else "src")).rglob("*.php"))
            sizes[api][mode] = {"php_files": len(sources), "php_bytes": sum(p.stat().st_size for p in sources), "installed_bytes": sum(p.stat().st_size for p in directory.rglob("*") if p.is_file())}
    files = list((OUT / "specs").glob("*")) + list((OUT / "answers").rglob("*.json")) + [WORK / "openapi.yml", WORK / "answers/pokemon.json", WORK / "answers/list.json", WORK / "stripe-sdk/contract/stripe-spec3.json"]
    manifest = dict(php=command([PHP, "-v"]).splitlines()[0], java=command(["java", "-jar", WORK / "openapi-generator-cli-7.26.0.jar", "version"]).strip(), platform=platform.platform(), cpu_count=os.cpu_count(), generator_head=command(["git", "-C", ROOT, "rev-parse", "HEAD"]).strip(), generator_diff_sha256=hashlib.sha256(command(["git", "-C", ROOT, "diff", "HEAD"]).encode()).hexdigest(), runtime_head=command(["git", "-C", RUNTIME, "rev-parse", "HEAD"]).strip(), runs=runs, cold_runs=cold_runs, inputs={str(p.relative_to(WORK)): hashlib.sha256(p.read_bytes()).hexdigest() for p in files}, sizes=sizes)
    (OUT / "manifest.json").write_text(json.dumps(manifest, indent=2) + "\n")


if __name__ == "__main__":
    {"prepare": prepare, "prepare-write": prepare_write, "measure": measure}[sys.argv[1]]()
