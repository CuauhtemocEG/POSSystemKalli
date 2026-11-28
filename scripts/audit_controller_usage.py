#!/usr/bin/env python3

import argparse
import re
from datetime import datetime
from pathlib import Path


PROJECT_ROOT = Path(__file__).resolve().parents[1]
CONTROLLERS_DIR = PROJECT_ROOT / "controllers"
DEFAULT_ACCESS_LOG = Path("/Applications/MAMP/logs/apache_access.log")

REQUEST_RE = re.compile(r'"\s*[A-Z]+\s+([^ ]+)')


def load_static_references() -> dict[str, list[str]]:
    extensions = {".php", ".js", ".html"}
    texts = []

    for path in PROJECT_ROOT.rglob("*"):
        if not path.is_file() or path.suffix.lower() not in extensions:
            continue
        if "controllers" in path.parts or ".git" in path.parts:
            continue
        try:
            texts.append((path, path.read_text(errors="ignore")))
        except OSError:
            continue

    references = {}
    for controller in sorted(CONTROLLERS_DIR.rglob("*.php")):
        relative = controller.relative_to(PROJECT_ROOT).as_posix()
        matches = [
            path.relative_to(PROJECT_ROOT).as_posix()
            for path, text in texts
            if controller.name in text or relative in text
        ]
        references[relative] = matches

    return references


def load_runtime_usage(access_log: Path) -> dict[str, dict[str, object]]:
    usage: dict[str, dict[str, object]] = {}
    if not access_log.exists():
        return usage

    with access_log.open(errors="ignore") as log:
        for line in log:
            match = REQUEST_RE.search(line)
            if not match:
                continue

            uri = match.group(1).split("?", 1)[0]
            marker = "/controllers/"
            if marker not in uri:
                continue

            relative = uri.split(marker, 1)[1]
            relative = relative.lstrip("/")
            if not relative.endswith(".php"):
                continue

            key = f"controllers/{relative}"
            record = usage.setdefault(key, {"count": 0, "first": None, "last": None, "ips": set()})
            record["count"] += 1

            ip_match = re.match(r"\S+", line)
            if ip_match:
                record["ips"].add(ip_match.group(0))

            timestamp_match = re.search(r"\[(.*?)\]", line)
            if timestamp_match:
                timestamp = timestamp_match.group(1)
                record["first"] = record["first"] or timestamp
                record["last"] = timestamp

    return usage


def main() -> None:
    parser = argparse.ArgumentParser(
        description="Audit runtime usage of files under controllers/"
    )
    parser.add_argument(
        "--access-log",
        type=Path,
        default=DEFAULT_ACCESS_LOG,
        help="Apache access log to analyze",
    )
    parser.add_argument(
        "--json",
        action="store_true",
        help="Print machine-readable JSON",
    )
    args = parser.parse_args()

    static_references = load_static_references()
    runtime_usage = load_runtime_usage(args.access_log)

    import json

    report = []
    for relative, refs in static_references.items():
        runtime = runtime_usage.get(relative)
        if runtime:
            status = "runtime-confirmed"
        elif refs:
            status = "static-reference"
        else:
            status = "no-static-no-runtime"

        report.append({
            "file": relative,
            "status": status,
            "runtime_hits": runtime["count"] if runtime else 0,
            "runtime_ips": sorted(runtime["ips"]) if runtime else [],
            "first_seen": runtime["first"] if runtime else None,
            "last_seen": runtime["last"] if runtime else None,
            "static_references": refs,
        })

    if args.json:
        print(json.dumps({
            "generated_at": datetime.now().isoformat(),
            "access_log": str(args.access_log),
            "controllers": report,
        }, indent=2, ensure_ascii=False))
        return

    print(f"Controller usage audit - {datetime.now().isoformat(timespec='seconds')}")
    print(f"Access log: {args.access_log}")
    print()

    counts = {status: 0 for status in (
        "runtime-confirmed",
        "static-reference",
        "no-static-no-runtime",
    )}
    for item in report:
        counts[item["status"]] += 1

    print("Summary")
    print(f"  Runtime-confirmed:     {counts['runtime-confirmed']}")
    print(f"  Static references:     {counts['static-reference']}")
    print(f"  No static/no runtime:  {counts['no-static-no-runtime']}")
    print()

    for item in report:
        marker = {
            "runtime-confirmed": "[RUNTIME]",
            "static-reference": "[STATIC]",
            "no-static-no-runtime": "[UNREFERENCED]",
        }[item["status"]]
        print(f"{marker} {item['file']} ({item['runtime_hits']} hits)")


if __name__ == "__main__":
    main()
