#!/usr/bin/env python3
"""Compare the application audit with independent WGS84 pilot evidence."""
import hashlib
import json
import math
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
DATA = ROOT / "research/data"


def read(path):
    return json.loads(path.read_text(encoding="utf-8"))


def compare(expected, actual, path):
    if isinstance(expected, dict):
        for key, value in expected.items():
            compare(value, actual[key], f"{path}.{key}")
    elif path.endswith("_metres"):
        if not isinstance(actual, (float, int)) or not math.isclose(expected, actual, rel_tol=0.0, abs_tol=0.05):
            raise ValueError(f"{path}: expected {expected}, got {actual}")
    elif expected != actual:
        raise ValueError(f"{path}: expected {expected}, got {actual}")


def compare_audit(expected, actual, snapshot):
    compare(snapshot, actual["snapshot"], "snapshot")
    for section in ("ways", "nodes", "all_linear_edges", "pedestrian_candidates"):
        compare(expected[section], actual[section], section)


def main():
    if len(sys.argv) != 2:
        raise SystemExit("Usage: verify-pilot-audit.py postgis-audit.json")
    manifest = read(DATA / "manifest.json")
    expected = read(DATA / "independent-audit.json")
    actual = read(Path(sys.argv[1]))
    spec_digest = hashlib.sha256((ROOT / "research/ruse-pbf-extraction.json").read_bytes()).hexdigest()
    snapshot = {
        "area_key": "ruse-centre-v1",
        "source_kind": "osm",
        "source_sha256": manifest["snapshot_sha256"],
        "query_sha256": spec_digest,
        "source_base_at": manifest["source_base_at"],
        "source_license": "ODbL-1.0",
        "skipped_outside_edges": expected["skipped_outside_edges"],
        "skipped_zero_length_edges": expected["skipped_zero_length_edges"],
        "west": manifest["bbox"][0],
        "south": manifest["bbox"][1],
        "east": manifest["bbox"][2],
        "north": manifest["bbox"][3],
    }
    compare_audit(expected, actual, snapshot)
    print("Actual PostGIS audit matches independent WGS84 pilot evidence.")


if __name__ == "__main__":
    main()
