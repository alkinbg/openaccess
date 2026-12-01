#!/usr/bin/env python3
"""Offline, bounded preparation of a local Geofabrik OSM PBF file.

The intermediate JSON is private working data. Use prepare-pilot-snapshot.php
to apply the application's tag allowlist before archiving or redistributing it.
"""
import argparse
import hashlib
import json
import math
import subprocess
import tempfile
from datetime import datetime
from pathlib import Path
from xml.etree import ElementTree

ROOT = Path(__file__).resolve().parents[1]
SPEC = ROOT / "research/ruse-pbf-extraction.json"
MAX_PBF_BYTES = 512 * 1024 * 1024
MAX_XML_BYTES = 32 * 1024 * 1024
MAX_JSON_BYTES = 8 * 1024 * 1024
MAX_ELEMENTS = 50_000
MAX_REFERENCES = 200_000
COPYRIGHT = "© OpenStreetMap contributors — https://www.openstreetmap.org/copyright — ODbL-1.0"


def file_hash(path):
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def encode(data):
    return (json.dumps(data, ensure_ascii=False, separators=(",", ":"), allow_nan=False) + "\n").encode()


def positive_id(value):
    result = int(value)
    if not 0 < result <= 9223372036854775807:
        raise ValueError("Invalid source identifier")
    return result


def coordinate(value, limit):
    result = float(value)
    if not math.isfinite(result) or abs(result) > limit:
        raise ValueError("Invalid source coordinate")
    return result


def convert_xml(raw, timestamp):
    """Preserve ordered source references; never invent geometry or metadata."""
    parsed = datetime.strptime(timestamp, "%Y-%m-%dT%H:%M:%SZ")
    if parsed.strftime("%Y-%m-%dT%H:%M:%SZ") != timestamp:
        raise ValueError("Source replication timestamp must be exact UTC")
    if len(raw) > MAX_XML_BYTES or b"<!DOCTYPE" in raw.upper() or b"<!ENTITY" in raw.upper():
        raise ValueError("Oversized or unsupported XML")
    root = ElementTree.fromstring(raw)
    if root.tag != "osm" or root.get("version") != "0.6":
        raise ValueError("Expected OSM 0.6 XML")
    elements = []
    node_ids = set()
    way_ids = set()
    refs = []
    for item in root:
        kind = item.tag
        if kind == "bounds":
            continue
        if kind not in ("node", "way") or item.get("visible", "true") != "true":
            raise ValueError("Unexpected object or deleted element")
        identifier = positive_id(item.attrib["id"])
        tags = {}
        for tag in item.findall("tag"):
            key = tag.attrib["k"]
            if key in tags:
                raise ValueError("Duplicate tag key")
            tags[key] = tag.attrib["v"]
        element = {"type": kind, "id": identifier}
        if kind == "node":
            if identifier in node_ids:
                raise ValueError("Duplicate node")
            node_ids.add(identifier)
            element["lat"] = coordinate(item.attrib["lat"], 90)
            element["lon"] = coordinate(item.attrib["lon"], 180)
        else:
            if identifier in way_ids or not tags.get("highway"):
                raise ValueError("Duplicate way or missing highway tag")
            way_ids.add(identifier)
            nodes = [positive_id(nd.attrib["ref"]) for nd in item.findall("nd")]
            if len(nodes) < 2:
                raise ValueError("Way requires at least two nodes")
            refs.extend(nodes)
            if len(refs) > MAX_REFERENCES:
                raise ValueError("Reference limit exceeded")
            element["nodes"] = nodes
        if tags:
            element["tags"] = tags
        elements.append(element)
        if len(elements) > MAX_ELEMENTS:
            raise ValueError("Element limit exceeded")
    if not node_ids or not way_ids or not set(refs).issubset(node_ids):
        raise ValueError("Missing nodes, ways or referenced nodes")
    data = encode({
        "version": 0.6,
        "generator": "OpenAccess regional PBF preparation v1",
        "osm3s": {
            "timestamp_osm_base": timestamp,
            "copyright": COPYRIGHT,
            "source_method": "geofabrik-pbf",
        },
        "elements": elements,
    })
    if len(data) > MAX_JSON_BYTES:
        raise ValueError("Intermediate snapshot exceeds importer size limit")
    return data


def run(*args, capture=False):
    return subprocess.run(
        args, check=True, timeout=180, text=True,
        stdout=subprocess.PIPE if capture else None,
    ).stdout


def extract(source, destination):
    source = source.resolve(strict=True)
    if not source.is_file() or not source.name.endswith(".osm.pbf") or source.stat().st_size > MAX_PBF_BYTES:
        raise ValueError("Expected a bounded local .osm.pbf file (maximum 512 MiB)")
    if destination.exists():
        raise ValueError("Refusing to overwrite an existing capture directory")
    spec_bytes = SPEC.read_bytes()
    spec = json.loads(spec_bytes)
    version = run("osmium", "--version", capture=True).strip()
    timestamp = run("osmium", "fileinfo", "-g", "header.option.osmosis_replication_timestamp", str(source), capture=True).strip()
    if not timestamp:
        raise ValueError("PBF has no replication timestamp; do not substitute download time")
    with tempfile.TemporaryDirectory(prefix="openaccess-pbf-") as work:
        area = Path(work) / "area.osm.pbf"
        filtered = Path(work) / "filtered.osm.pbf"
        xml = Path(work) / "filtered.osm"
        bbox = ",".join(str(value) for value in spec["bbox"])
        run("osmium", "extract", "--bbox", bbox, "--strategy", spec["strategy"], "-S", "relations=false", "-o", str(area), str(source))
        run("osmium", "tags-filter", "-o", str(filtered), str(area), *spec["expressions"])
        run("osmium", "check-refs", str(filtered))
        run("osmium", "cat", "-o", str(xml), str(filtered))
        with xml.open("rb") as stream:
            raw = stream.read(MAX_XML_BYTES + 1)
        result = convert_xml(raw, timestamp)
        manifest = {
            "source_method": "geofabrik-pbf",
            "source_base_at": timestamp,
            "regional_pbf_sha256": file_hash(source),
            "regional_pbf_bytes": source.stat().st_size,
            "bounded_pbf_sha256": file_hash(filtered),
            "extraction_spec_sha256": hashlib.sha256(spec_bytes).hexdigest(),
            "intermediate_sha256": hashlib.sha256(result).hexdigest(),
            "snapshot_sha256": hashlib.sha256(result).hexdigest(),
            "osmium_version": version,
            "source_license": "ODbL-1.0",
            "attribution": COPYRIGHT,
        }
        destination.mkdir(parents=True, exist_ok=False)
        (destination / "raw.json").write_bytes(result)
        (destination / "pbf-manifest.json").write_bytes(encode(manifest))
        (destination / "extraction-spec.json").write_bytes(spec_bytes)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source", type=Path)
    parser.add_argument("destination", type=Path)
    args = parser.parse_args()
    extract(args.source, args.destination)
