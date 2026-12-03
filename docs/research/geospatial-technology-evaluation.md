# Geospatial technology evaluation — 2026-12-03

Status: desk research only, not a dependency decision or implementation. Reviewed
OpenAccess main at `f6c5b4561ca463d871b9faf883aa09bd8e1c7152`. This note records candidate options at the
maintainer's request during Phase 7; it does not start Phase 8 or Phase 9 or
supersede ADR 0004/0006/0007. The local participant, field, privacy and refresh
gates (#8, #13, #16, #19, #22) remain open. No benchmark or installation has
been performed.

## Recommendation

Keep the Symfony modular monolith, PostgreSQL/PostGIS, Twig and the existing
Leaflet 1.9.4 SVG renderer for the pilot. The next meaningful technical
evaluation is explicit OpenSidewalks interoperability, followed by a
controlled comparison of map rendering options after the pilot priorities
and device requirements are agreed. Keep a server-rendered, non-map view
independent of any renderer. Do not rewrite application code in Rust or
replace the interface with React without a measured requirement.

The archived inventory contains 2,111 line segments: 1,036 pedestrian
candidate segments and 1,075 road-context segments (ADR 0004 and ADR 0006).
Separately, the pedestrian candidate graph has 975 distinct source endpoint
nodes (ADR 0006); these are not part of the line-segment total and should
not be confused with the map's selected point features. All are mapped
objects, not validated physical coverage. The current bounded API allows
at most 4,000 features. `PilotMapRepository` pins the archived source and
extraction identities. `PilotMapService` classifies raw tags and retains
unknown, reported, review and context states, attribution and revision
metadata; it explicitly does not provide verified routes. Reuse these
semantics rather than recoding accessibility rules in a renderer or SQL
tile function. The merged PR #23 provides test-only evidence and movement
experiments, not a production field policy.

## Upstream candidates inspected

Release metadata was retrieved from the upstream GitHub release API on
2026-12-03. The releases below are research reference points, not chosen
dependency pins. Moving documentation and search caches may describe other
versions, so inspect the selected tag and actual package when evaluating.

| Candidate | Observed release | License evidence | Scope |
| --- | --- | --- | --- |
| MapLibre GL JS | [6.20.0](https://github.com/maplibre/maplibre-gl-js/releases/tag/v6.20.0), 2026-11-27 | [BSD-3-Clause in package metadata](https://github.com/maplibre/maplibre-gl-js/blob/v6.20.0/package.json) | GPU-accelerated browser rendering; GeoJSON or vector tiles |
| Martin | [2.0.0](https://github.com/maplibre/martin/releases/tag/martin-v2.0.0), 2026-12-02 | [MIT OR Apache-2.0](https://github.com/maplibre/martin/blob/martin-v2.0.0/Cargo.toml) | Rust tile server; a newly released major version |
| OpenSidewalks Schema | [0.3](https://github.com/OpenSidewalks/OpenSidewalks-Schema/releases/tag/0.3), 2026-01-27 | [CC BY-ND 4.0](https://github.com/OpenSidewalks/OpenSidewalks-Schema/blob/0.3/LICENSE) | Pedestrian network data exchange, not routing engine |
| PostGIS | Existing local Compose image declares 18-3.7 | Already part of the stack | Native MVT SQL functions |

MapLibre and Martin security policy files at the inspected tags refer to the
[shared MapLibre policy](https://github.com/maplibre/maplibre/blob/main/SECURITY.md).
The public advisory pages could not be retrieved in this research pass.
Release notes mention attribution/TileJSON sanitization in MapLibre 6.20.0;
do not infer the absence of vulnerabilities. Before any adoption, verify
current advisories and supported versions, lock exact npm dependencies or
container digests, audit transitive components, test installation and record
the chosen artifact hashes. No package or image has been downloaded or
audited here. Hosting cost is unknown; open-source software licenses do
not remove compute, storage, bandwidth or maintenance costs. No paid
provider or hosted API is needed for the proposed local experiments.

## OpenSidewalks: use an adapter, not a replacement model

The [0.3 schema JSON](https://github.com/OpenSidewalks/OpenSidewalks-Schema/blob/0.3/opensidewalks.schema.json)
was inspected at blob `8109310900abbb058dd62f7052c019efb99b659d`.
Its schema URI is
`https://sidewalks.washington.edu/opensidewalks/0.3/schema.json`.
It uses JSON Schema draft-07, GeoJSON features and dataset metadata.
The [tagged README](https://github.com/OpenSidewalks/OpenSidewalks-Schema/blob/0.3/README.md)
describes explicit endpoint topology and curb/crossing conventions.
This is an open pedestrian network schema, not a claim of conformance to
a legal accessibility standard.

Initial mapping assessment (no adapter implemented):

| OpenAccess concept | Candidate 0.3 mapping | Limitation / decision |
| --- | --- | --- |
| Versioned endpoint identity | Node properties `_id` | Stable exported IDs must include the bound dataset identity or documented mapping; no coordinate-based joins |
| Source segment and ordered endpoints | Edge `_id`, `_u_id`, `_v_id`, oriented LineString | Map only known edge types; a road-context line is not a sidewalk |
| Explicit sidewalk/crossing/steps | Corresponding typed feature | Do not infer curb interfaces, crossings or pedestrian links from proximity or missing tags |
| Clear width (mm) | Optional `width` in metres | Divide by 1000 only if the intended field semantics and provenance match; unknown omitted; no fabricated width |
| Longitudinal grade (signed tenths of percent) | Optional `incline` as rise/run ratio, valid -1 to 1 | Divide by 1000 for one known compatible scalar; do not reduce independently measured extrema to a misleading scalar |
| Raw surface and pedestrian access | Optional `surface`, `foot` enumerations | Map only recognized equivalent values; retain unsupported/conditional facts and restrictions in the source |
| Steps | Optional `step_count` in StepsFields | Check supported range and actual segment extent; omit unresolved values |
| Curb at exact approach | Generic/raised/flush/lowered curb or curb ramp node when topology matches | The inspected curb types lack a numeric kerb-height field. Do not infer a 0 mm height from a curb category |
| Cross grade, uncertainty interval, review and expiry history, ordered movement | No verified lossless mapping in inspected core fields | Preserve in OpenAccess; maintain a separate versioned provenance/loss report. Do not represent an omitted restriction as compatible |

The schema's typed feature properties reject unrecognized fields; do not
assume an arbitrary extension is schema-valid. Explicit custom entity
types exist, but are not a substitute for interoperable evidence semantics.
A candidate export must retain the graph and mandatory endpoint references,
reject unsupported connectivity rather than repair it silently, and report
omitted or unrepresentable facts by reason. A schema-valid export alone
does not ensure graph validity or preserve routing restrictions. An import
is untrusted data and cannot become field-verified or overwrite existing
evidence. The standard's dataset metadata is not a replacement for the
source SHA-256, observation provenance or exact approach binding.

License boundary: the tagged schema itself is CC BY-ND 4.0, unlike the
OpenAccess AGPL software and archived ODbL data. Do not distribute a
modified copy of the schema or relicense upstream materials. Refer to an
unmodified pinned upstream schema; clarify rights/attribution for any
bundled copy or extensions and separately review the actual exchanged data
and derived-database obligations (#19). This is a technical observation,
not a legal determination or an approved license policy.

When authorized, use tiny hand-written synthetic examples and an unmodified
pinned schema to test the adapter. Test required fields, unique IDs, endpoint
references, exact direction/coordinate consistency, missing and out-of-range
values, unsupported topology/fields, deterministic export, attribution,
and preservation of unknowns and restrictions. Report a loss matrix; never
claim a lossless round trip unless verified. No actual interoperability
implementation or export under this proposal. Phase 9 remains gated.

## Map rendering: compare progressively, not a rewrite

The MapLibre [v5-to-v6 migration guide](https://maplibre.org/maplibre-gl-js/docs/guides/v5-to-v6-migration-guide/)
states that v6 requires WebGL2; GPU initialization can fail. The renderer
must be optional, not an accessibility prerequisite. Keep all essential
navigation and details available as semantic HTML without JavaScript,
WebGL or map interaction.

Evaluate in this order, only after the pilot's needs are understood:

1. **Baseline**: existing Leaflet SVG and bounded GeoJSON on the same
   pinned archive. Measure before optimizing.
2. **Renderer-only comparison**: optional MapLibre with the same GeoJSON
   and allowlisted local style, font and sprite assets. Same features,
   feature identity, filters, state labels and text alternative. No React
   requirement. This isolates rendering performance from tile generation.
3. **Vector-tile comparison**: PostGIS can generate Mapbox Vector Tiles
   using [ST_AsMVT](https://postgis.net/docs/ST_AsMVT.html) and
   [ST_AsMVTGeom](https://postgis.net/docs/ST_AsMVTGeom.html). A bounded,
   versioned, read-only SQL projection and same-origin application endpoint
   can be the simpler initial tile-serving reference. Use the same reviewed
   evidence projection for both tile implementations; never make clipped
   or simplified tile geometry a routing graph.
4. **Martin comparison**: if dynamic tile traffic or tile generation
   demonstrably benefits from a separate service, evaluate a pinned
   supported version against the PostGIS reference. The [Martin 2.0 migration guide](https://github.com/maplibre/martin/blob/martin-v2.0.0/docs/content/migration-guide.md)
   requires PostgreSQL 15+ and PostGIS 3.5+ for PostgreSQL sources; Martin
   2.0 refuses to start against older versions. The current Compose image
   declares PostgreSQL 18/PostGIS 3.7, meeting those version floors on paper.
   Verify the chosen image, binary, CPU requirements and actual operation
   before adoption. Martin 2.0.0 was released yesterday relative
   to this note; do not assume immediate production readiness.

A possible future architecture is browser (optional MapLibre) -> same-origin
reverse proxy -> Symfony API and, only if justified, private tile server ->
PostGIS. Symfony continues to own authorization, evidence resolution,
moderation and any later routing policy. The map uses only a reviewed
read projection; it never queries the community database directly.

### Security and failure boundaries

Martin's [configuration](https://maplibre.org/martin/config-file/) and
[PostgreSQL table source docs](https://maplibre.org/martin/sources-pg-tables/)
describe automatic discovery and property publishing. Disable auto-publish
explicitly and allowlist exact sources. Give the service a separate least-
privilege read-only database role with grants solely on approved views or
functions, not the current development application's database credentials.
No contributor identifiers, raw community records, photos, reports in
moderation, secrets or unrestricted geometry tables in tile payloads.
Limit tile coordinates, bounds and zoom; parameterize SQL; restrict source
configuration and remote URLs, same-origin proxy, resource/time limits,
rate limits and safe logs. Audit all returned fields and catalog endpoints;
verify no network requests to third parties, unsupported GPU/worker
failure, unavailable tile service, empty/outside bounds, and stale caches.

Cache keys must include the approved source and data revision, style/policy
revision and any public filter/profile that changes output. Never cache
private or user-specific evidence in a shared public cache. Show unknown,
conflicting and expired states explicitly; a missing tile or clipped
feature is not an assertion of accessibility. Text/detail lookups resolve
against canonical feature IDs, not inferred tile fragments. Preserve OSM
attribution and access/privacy boundaries. Offline navigation/PWA and
automatic data updates remain separate, not enabled by this proposal.

## Measurement protocol (proposed, not executed)

On the same documented machine and pinned dependency versions, compare the
same visible extent and filters. Use the actual pinned bounded archive plus
deterministic synthetic datasets with 10k and 100k features, labelled as
synthetic. Never represent multiplied source geometry as real coverage.
Record feature counts, input hashes, build time/bytes, time to usable
map and usable text alternative, frame-time distribution during pan/zoom,
network bytes/requests, CPU, peak memory, server tile latency p50/p95/p99,
database query time and cache behavior. Separate cold and warm cache runs;
use repeat measurements and report failures, hardware/browser/version and
limitations, not a single unrepeatable average.

Check feature and state parity, tile-boundary identity, unknowns, no
unapproved fields, fallback behavior and existing functional/browser tests.
Test keyboard, zoom, touch, reduced motion, high contrast, and actual
assistive technology on representative devices; automated checks are
not a substitute for lived-experience review. Establish performance
targets with the pilot lead before the comparison. Adopt a new renderer
or server only if it yields a reproducible material benefit without
sacrificing essential accessibility, evidence semantics or maintainability.
If both fail or benefits are negligible, retain the current Leaflet path.
No new services required for this desk study.

## Routing, frontend and offline decisions

- Keep the PHP research implementation. Profile complete graph loading,
  evidence evaluation and search separately when a verified workload
  exists. A Rust or pgRouting comparison must use identical movement-state
  eligibility, explicit transitions and nonnegative cost semantics; test
  equivalence against the existing reference and adverse fixtures before
  evaluating performance. Never benchmark by dropping evidence checks.
- No React migration. A focused typed map component can be evaluated
  independently later, with server-rendered details as the baseline.
- PWA/static tile archives are later candidates for offline map reading.
  An offline cache does not establish current obstacle clearance. Require
  explicit version/expiry semantics, storage boundaries and accessible
  fallback before use. No offline route promise.

## Sources and next decision

Official docs consulted 2026-12-03, plus the exact release-tag files above:
- https://maplibre.org/maplibre-gl-js/docs/
- https://maplibre.org/maplibre-gl-js/docs/guides/v5-to-v6-migration-guide/
- https://maplibre.org/martin/installation/
- https://maplibre.org/martin/config-file/
- https://maplibre.org/martin/sources-pg-tables/
- https://maplibre.org/martin/architecture/
- https://postgis.net/docs/ST_AsMVT.html
- https://postgis.net/docs/ST_AsMVTGeom.html
- https://taskarcenteratuw.github.io/tcat-wiki/opensidewalks/schema/
- https://github.com/OpenSidewalks/OpenSidewalks-Schema/tree/0.3
- https://github.com/maplibre/maplibre-gl-js/releases/tag/v6.20.0
- https://github.com/maplibre/martin/releases/tag/martin-v2.0.0

Release API results were fresher than some web-cached release pages; verify
again before pinning. Advisory endpoints were inaccessible. No install,
compatibility test, benchmark, formal license review or field result is
claimed. The immediate project blocker remains Phase 7 human validation.
Keep this note as future evaluation criteria and do not commence runtime
adoption or Phase 9 interoperability without the applicable phase and
governance approval.
