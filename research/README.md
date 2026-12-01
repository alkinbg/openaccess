# Ruse pilot data

Phase 3 defines **ruse-centre-v1**, a fixed, approximately 1 km by 1 km research rectangle around central Ruse:
south 43.844, west 25.948, north 43.853, east 25.961 (WGS84). It is not a municipal boundary or proof of coverage. Field visits may refine future pilot boundaries.

The query in ruse-coverage.overpassql requests highway ways, their ordered node references and relevant crossing/kerb/barrier nodes. It uses no Overpass Turbo macros and no editor metadata. It is intentionally bounded; do not make a public Overpass query per end-user request, run it on a timer, or use it for bulk country imports.

## Capture and audit

From the project directory after local setup and migrations:

```sh
sh scripts/fetch-ruse-snapshot.sh var/geography/ruse-centre-v1.json
sha256sum research/ruse-coverage.overpassql var/geography/ruse-centre-v1.json
docker compose run --rm app php bin/console app:geo:import var/geography/ruse-centre-v1.json --env=prod --no-debug > var/geography/audit.json
```

The example uses a local development database and prod-mode console only to reduce debug output; it is not a production deployment. The Overpass import CLI expects the exact checked-in query; archive the original query, response, capture timestamp and SHA-256 together. PBF imports require a source manifest binding the actual snapshot hash and source timestamp to the original extraction specification; the importer requires the matching archived specification, not the current capture configuration. A later capture revision must not invalidate historical snapshots. Different pilot boundaries require an explicit new area model. The reader rejects partial/error replies, missing node references, duplicate IDs and invalid coordinates. Import accepts local files only, not URLs. Explicitly identify synthetic fixtures with --fixture; they are rejected as real OSM data.

The audit is generated from stored geometry and attributes. A snapshot timestamp describes the source database, not the age of an individual observation. Footway, pedestrian, path and steps are **candidate** linear ways, not a promise of passability. Other highway ways are context. No sidewalk geometry is invented from road tags. Area=yes ways are retained as source records, not converted to edges. Full selected way records may extend outside the rectangle; only segments whose endpoints are inside are counted. There is no crossing inference, grade separation inference or snapping of different node IDs.

## Data license

OSM data and any derived geographic database are ODbL-1.0: © OpenStreetMap contributors, https://www.openstreetmap.org/copyright. The application code is AGPL-3.0. Keep data exports and notices separate from code. The source query and parser are code; the synthetic test fixture is generated test data and is not OSM data. No external map tiles are fetched. Do not mix independent citizen observations into the OSM database without a reviewed licensing policy.

## Audit limitations

Exact equal/reversed two-point candidate geometries are grouped only for length reporting; overlapping partial edges and different levels may still affect totals. Connectivity is undirected by shared source node ID and includes restricted ways; it is a topology diagnostic, not a route. Tag presence (excluding blank/unknown/unspecified) is not measured completeness. Width/incline/kerb strings remain raw; later phases will normalize units with explicit provenance and test invalid values. Counts cannot measure all real infrastructure; manually inspect a representative sample before pilot release.

## Research capture workflow

The first public Overpass request returned HTTP 502 (https://github.com/alkinbg/openaccess/actions/runs/46646126758). For an explicit alternative one-off request, use `sh scripts/fetch-ruse-snapshot.sh var/geography/raw.json private-coffee`. Its official usage policy is https://overpass.private.coffee/. Do not use any public endpoint for live navigation or critical operations. Standard CI uses fixtures and the archived bounded pilot snapshot only. The separate `Pilot research (one bounded OSM capture)` workflow is manual-only (`workflow_dispatch`), not triggered by pushes or pull requests. The alternative one-off request timed out after 100 seconds with zero bytes (https://github.com/alkinbg/openaccess/actions/runs/46646900453). Keep this failed capture as evidence; do not retry automatically. GitHub requires a manually dispatched workflow to exist on the default branch (https://docs.github.com/en/actions/how-tos/manage-workflow-runs/manually-run-a-workflow). Before that workflow is merged, use the documented local capture/import commands. A green PR CI is evidence for the importer and fixtures, not a successful live capture. The actual pilot extract and coverage audit remain required in #4 before Phase 4.

For reproducible sharing, `php scripts/prepare-pilot-snapshot.php raw.json new-filtered.json > source-manifest.json` creates an allowlisted derived snapshot containing source IDs, coordinates, ordered way references and relevant raw tags, with ODbL attribution. It records both raw and filtered SHA-256 digests and the source database timestamp. Import and audit the filtered file; retain the exact query, selected provider, capture time, manifest and filtered data together. The original source response is not redistributed by this workflow. The filtered snapshot is ODbL, separate from software licensing.

Historical mapped coverage is recorded below. The preferred offline extraction workflow still requires end-to-end testing with a regional PBF (#16); it does not establish current conditions.

## Offline regional PBF preparation

Use a publicly distributed Geofabrik Bulgaria extract (https://download.geofabrik.de/europe/bulgaria.html), not an internal full-metadata download. Prefer a retained dated extract and keep the exact provider URL, provider checksum when available, download time and local SHA-256. Install osmium-tool and Python 3.11+ on the research machine, not in the application image. Official Ubuntu 24.04 osmium-tool 1.16.0 and complete_ways, tags-filter, fileinfo and check-refs options were checked. Python uses only its standard library.

With the downloaded file at var/geography/bulgaria.osm.pbf and the development database migrated:

```sh
python3 scripts/extract-ruse-pbf.py var/geography/bulgaria.osm.pbf var/geography/pbf-capture
mkdir -p var/geography/evidence
cp var/geography/pbf-capture/pbf-manifest.json var/geography/pbf-capture/extraction-spec.json var/geography/evidence/
docker compose run --rm --no-deps app php scripts/prepare-pilot-snapshot.php var/geography/pbf-capture/raw.json var/geography/evidence/ruse-centre-v1.json var/geography/pbf-capture/pbf-manifest.json var/geography/pbf-capture/extraction-spec.json > var/geography/evidence/source-manifest.json
docker compose run --rm app php bin/console app:geo:import var/geography/evidence/ruse-centre-v1.json --source-manifest=var/geography/evidence/source-manifest.json --extraction-spec=var/geography/evidence/extraction-spec.json --env=prod --no-debug > var/geography/evidence/audit.json
```

Record provider URL, capture time and ODbL notice alongside these files. Publish only the allowlisted derived snapshot and provenance/audit files; do not redistribute the regional PBF or raw intermediate JSON through CI. The raw PBF manifest binds the intermediate snapshot to the extraction specification. The PHP allowlist validates and carries that provenance into the final source manifest. Always pass the final manifest and the exact archived extraction specification to the PBF import command. The extraction specification is fixed and its verified original digest is stored in the existing query_sha256 column (the name now denotes a source-specification hash, not necessarily an Overpass query). The original PBF replication timestamp is required; download time is not a substitute. Raw source node IDs and ordered references are preserved by complete_ways; no snapping, invented geometry or accessibility inference. All normal CI checks remain offline with respect to map providers. Do not retry external downloads automatically.

## Actual pilot evidence (2026-11-30)

The maintainer supplied the regional PBF. Independent local extraction and WGS84 audit succeeded; see [data/README.md](data/README.md), source manifest and independent audit. This is separate from the failed online capture and does not establish an executed Osmium workflow. The archived snapshot is committed with its original bytes, verified by Git blob ID and SHA-256. CI must pass actual repeat PostGIS import and the independent audit comparison before accepting Phase 3.
