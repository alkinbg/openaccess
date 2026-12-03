# Architecture — proposal

## Stack

Symfony 8, PHP 8.4+, PostgreSQL/PostGIS, Doctrine ORM and DBAL, Twig, locally built Leaflet SVG for the bounded pilot (ADR 0004), OpenStreetMap data. Symfony UX/Stimulus and MapLibre remain candidates for future justified requirements. Evaluate a compatible routing engine against a local test graph before adopting it. Docker Compose for reproducible local development; Redis and Messenger only when justified by workloads. Pin dependencies through lock files after verifying supported versions.

A [geospatial technology desk study](research/geospatial-technology-evaluation.md) records the current OpenSidewalks, MapLibre and Martin candidates and future comparison gates. It does not change the stack or pilot boundaries.

## Boundaries

Start with a modular monolith, not microservices. Use Symfony conventions, feature-grouped services and DTOs. Keep integration-specific formats outside domain rules.

| Feature | Responsibility |
| --- | --- |
| Mapping | Geographic import, topology, map queries and attribution |
| Accessibility | Observations, barrier types, measurement units, evidence resolution |
| Community | Submissions, review, moderation and corrections |
| Routing | Profile constraints, graph adapter, uncertainty reporting |
| Analytics | Aggregate coverage and outcomes without exposing personal journeys |

## Data model (conceptual, not a migration)

- `PedestrianNode`: internal ID, geographic point, source identifiers and import revision.
- `PedestrianSegment`: endpoints, line geometry, directional connectivity and source revision. Do not infer intersections from geometry alone.
- `AccessibilityObservation`: target node or segment, attribute, typed value/unit, observation time, source, verification state and optional expiry. Immutable evidence; corrections supersede earlier observations.
- `BarrierReport`: location, category, linked target if confirmed, status, timestamps and public description. Separate submitter identity from public payloads.
- `EvidenceMedia`: quarantined asset, public redacted derivative, review state and permissions.
- `MobilityProfile`: maximum kerb height, minimum width, maximum directional slope, allowed surfaces, step policy and unknown-data preference. Store locally by default.

Store WGS84 geometry (SRID 4326) and use geography or an appropriate projected CRS for metre-based operations. Spatial indexes on geometry; indexes on source identifiers and active observations. Evaluate OpenSidewalks compatibility through explicit import/export mappings.

## Data flow

OSM extract -> staged import -> topology validation -> versioned graph -> map API. Citizen submission -> validation -> moderation -> evidence resolution -> effective attributes -> routing snapshot. Import updates must not silently erase independent observations; keep provenance and rebuild derived attributes reproducibly.

## Proposed API

- `GET /api/v1/map/features?bbox=...`: bounded GeoJSON with attribution and coverage metadata; the text view is paginated. The fixed pilot API rejects a response exceeding its explicit feature cap.
- `POST /api/v1/reports`: rate limited, validated and authenticated for MVP; idempotency strategy to be specified.
- `GET /api/v1/reports/{id}`: public redacted representation of approved reports.
- `POST /api/v1/routes`: endpoints and profile constraints; returns alternatives, per-segment evidence coverage, limitations and graph revision. No persistence of precise journey history by default.

## Routing policy

Exclude known hard violations. Strict mode excludes unknown values for required constraints. Exploratory mode may show unknown segments explicitly, but never label them accessible. A failed search is a valid result. Distinguish no route in available data from a claim that no route exists in reality. Do not snap endpoints across barriers or to disconnected edges. External providers must prove they honor required constraints and current closures; otherwise limit routing to a verified pilot graph.

## Security and operations

CSRF for browser mutations, authorization for moderation, server-side validation, upload limits and content checks, rate limits, secure sessions and dependency scanning. Strip image EXIF; review faces, plates and private property details. Apply data retention rules before public beta. No paid infrastructure or deployment until approved.

## Phase 5 implementation

See [ADR 0005](adr/0005-independent-community-evidence.md). CommunityAccount, Observation, review and image tables are independent from source OSM data. Native form login, CSRF, voters, account-scoped rate limits and local-only mode. Structured forms submit observations; the public read-only report API and map detail list expose approved allowlisted evidence. No JSON mutation API, live routing, signup or public deployment. Real data collection remains gated.

## Phase 6 routing research

See [ADR 0006](adr/0006-constrained-routing-laboratory.md). The directed policy-aware search uses a bounded in-memory graph and built-in PHP SPL, with independent Bellman–Ford test comparison. The only interactive route experiment is fictional and dev/test-only. Real archived data is evaluated separately in aggregate CLI diagnostics; no live route API, geographic snapping, real directions, production or personal-data processing. The proposed public routing API remains deferred.

## Phase 7 preparation boundary

The dev/test-only inspection planning command reuses the bounded archived segment query with community evidence explicitly excluded. It selects a deterministic tag-stratified inventory and derives blank segment/endpoint checks from the routing constraint list, exposing gaps in the current synthetic form. No new storage, participant tracking, field observation ingestion or route API. See [pilot protocol](pilot/README.md).
