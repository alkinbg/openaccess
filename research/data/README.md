# Ruse pilot dataset — 2026-11-30

Geographic data © OpenStreetMap contributors. The derived geographic database is licensed under [ODbL 1.0](https://opendatacommons.org/licenses/odbl/1-0/); see [OSM attribution](https://www.openstreetmap.org/copyright). Software remains AGPL-3.0. No regional PBF, contributor metadata, names, arbitrary contact tags or unfiltered response is published.

This directory records the independently extracted pilot evidence from the maintainer-supplied public Geofabrik file. The source PBF header reports 2026-11-30 21:26:17 UTC. The source SHA-256 and exact filtered snapshot SHA-256 are in manifest.json. The provider MD5 was not supplied. Both the manifest and independent audit record the original selection specification SHA-256 (d52d7fd739259b815f2fdb2df2e0df7fcd49e396891f22ebed6e95bfed65d8d1), verified against the original Git blob `e0d2a602c4b35a8e0d6c57acd832a9fb772160e2` in commit `08dc57af`. The independent extraction followed this fixed rectangle, complete-way selection and node filters, not an Osmium invocation. The exact original bytes are retained as `extraction-spec.json`. This archive stays immutable when the configuration for later captures changes. A different specification must not relabel the archived data. The independent extractor used a local read-only protobuf parser and retained full node reference lists; it is not evidence that the preferred Osmium binary workflow ran.

Expected snapshot: `ruse-centre-v1.json` (291610 bytes). The full local snapshot was verified for unique IDs, all references, allowlisted tags and SHA-256. The snapshot has been transferred byte-for-byte; the Git blob ID was compared with the original local file (3a13f8869a1498b5827aacbc2ca051b20ed69a28). The checked-in SHA256SUMS verifies the bytes before import. Do not edit or reformat the JSON.

CI requires the archived JSON and its source manifest, verifies the original specification digest against both evidence files and the archived `extraction-spec.json`, and imports the snapshot twice into a disposable PostGIS database, compares the outputs and checks the audit against independent-audit.json (metres tolerance 0.05 m). Phase 3 remains open until the mandatory real-data check passes. Missing data is not a successful import. No real navigation, accessibility certification or production deployment is implied.

## Independent coverage results

607 selected highway ways (322 pedestrian candidates, 270 road-context ways, 15 areas), 2498 source nodes (2093 within bounds; 405 referenced outside), 1036 candidate edges, 12.268531 km mapped candidate length, 55 crossing nodes, 4 nodes with kerb tags. Only 2 edges carry width tags; 16 carry incline tags. These are source edge counts, not a census of all real sidewalks. Unknown attributes stay unknown.

## Reproduction

Use the original PBF (verify its SHA-256 against manifest.json), archived extraction spec and preferred Osmium workflow in ../README.md. Exact serialized output may differ between independent extraction and Osmium; compare source IDs, ordered references and attribute/topology metrics. Do not substitute invented data.
