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


def compare_audit(expected, actual, manifest, spec_digest):
    # Independent evidence must describe the same archived bytes and source date.
    compare(expected["snapshot_sha256"], manifest["snapshot_sha256"], "evidence.snapshot_sha256")
    compare(expected["source_base_at"], manifest["source_base_at"], "evidence.source_base_at")
    compare(expected["extraction_spec_sha256"], manifest["extraction_spec_sha256"], "evidence.extraction_spec_sha256")
    compare(manifest["extraction_spec_sha256"], spec_digest, "manifest.extraction_spec_sha256")
    snapshot = {
        "area_key": "ruse-centre-v1",
        "source_kind": "osm",
        "source_sha256": manifest["snapshot_sha256"],
        "query_sha256": manifest["extraction_spec_sha256"],
        "source_base_at": manifest["source_base_at"],
        "source_license": "ODbL-1.0",
        "skipped_outside_edges": expected["skipped_outside_edges"],
        "skipped_zero_length_edges": expected["skipped_zero_length_edges"],
        "west": manifest["bbox"][0],
        "south": manifest["bbox"][1],
        "east": manifest["bbox"][2],
        "north": manifest["bbox"][3],
    }
    compare(snapshot, actual["snapshot"], "snapshot")
    compare(manifest["node_count"], actual["all_nodes"], "all_nodes")
    compare(manifest["way_count"], actual["ways"]["all_ways"], "manifest.way_count")
    for section in ("ways", "nodes", "all_linear_edges", "pedestrian_candidates"):
        compare(expected[section], actual[section], section)


def main():
    if len(sys.argv) != 2:
        raise SystemExit("Usage: verify-pilot-audit.py postgis-audit.json")
    manifest = read(DATA / "manifest.json")
    expected = read(DATA / "independent-audit.json")
    actual = read(Path(sys.argv[1]))
    # Verify the archive itself as well as the imported snapshot's reported hash.
    archive_digest = hashlib.sha256((DATA / "ruse-centre-v1.json").read_bytes()).hexdigest()
    compare(manifest["snapshot_sha256"], archive_digest, "archive.snapshot_sha256")
    spec_path = DATA / "extraction-spec.json"
    spec_digest = hashlib.sha256(spec_path.read_bytes()).hexdigest()
    specification = read(spec_path)
    compare(manifest["bbox"], specification["bbox"], "archive.specification.bbox")
    compare(manifest["source_method"], specification["source_method"], "archive.specification.source_method")
    compare("ruse-centre-v1", specification["area_key"], "archive.specification.area_key")
    compare_audit(expected, actual, manifest, spec_digest)
    print("Actual PostGIS audit matches independent WGS84 pilot evidence.")


if __name__ == "__main__":
    main()
