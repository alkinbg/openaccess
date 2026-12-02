# ADR 0006 — Directed, evidence-aware routing experiment

Date: 2026-12-02. Status: implemented for verification; not live navigation.

## Candidate comparison and decision

For the bounded archived Ruse inventory (1036 pedestrian source segments, 975 source endpoints), use PHP's built-in SPL priority queue and a deterministic Dijkstra search. No new Composer/npm dependencies, paid infrastructure, schema changes or runtime network requests. Separate policy evaluation from graph search: an edge has a positive integer distance in millimetres and a lexicographic nonnegative cost (distance with any required unknown, total distance). Strict excludes every required unknown; exploratory admits unknown only in this research experiment and minimizes unknown distance before total distance, not an arbitrary weighted penalty. Explicit limitations, unresolved restrictions and conflicts are excluded in both. Stable traversal-ID ordering and an insertion sequence break equal-priority ties. Exact graph endpoints only; no coordinate snapping or intersection inference.

The alternative executable algorithm is independent Bellman–Ford relaxation in tests. Compare costs and reachable/unreachable results on all ordered distinct endpoint pairs in the fixed fixture and five deterministic directed fixture graphs with cycles, ties, unknowns and restrictions. Test policy separately (the algorithms share assessed arc eligibility). No claim that external engines were installed, benchmarked or certified.

External candidates reviewed for later scaling:
- pgRouting: directed cost/reverse-cost input and graph algorithms inside PostgreSQL; would require a compatible database extension, plus a translation of the lexicographic cost and evidence policy. Useful future candidate if measured graph size warrants it. Most features GPL-2.0-or-later; exact chosen release/build and compatibility must be verified before adoption.
- Valhalla: runtime pedestrian costing with a wheelchair option and configurable costs/penalties; a separate routing/tile pipeline and validation of hard constraints, evidence and unknown policy would be necessary. No default provider behavior is treated as accessibility proof.
- A* is deferred until a proven admissible heuristic for the lexicographic uncertainty objective is useful. A distance heuristic alone does not estimate unknown evidence.

Sources consulted on 2026-12-02:
- https://www.php.net/manual/en/class.splpriorityqueue.php (max heap, unspecified equal priority order)
- https://www.php.net/manual/en/splpriorityqueue.compare.php
- https://github.com/pgRouting/pgrouting (requirements, licenses, capabilities)
- https://github.com/pgRouting/pgrouting/releases
- https://valhalla.github.io/valhalla/api/route/api-reference/ (pedestrian costing)
- https://wiki.openstreetmap.org/wiki/Key:oneway:foot (pedestrian direction and generic ambiguity)
The latest pgRouting API HTML was not retrievable during evaluation. No external runtime adoption depends on it. Re-evaluate and verify exact releases, licenses, security and measured behavior before adding either engine.

## Graph and evidence

Select the exact pinned archived PostGIS snapshot via the existing map repository. Only the pedestrian category enters the graph, not road context or pedestrian areas. Use source node IDs; coincident coordinates do not create connectivity. Each two-node segment generates forward and reverse candidate arcs; explicit foot direction and access restrictions are checked before admission. Segment length is PostGIS geography length rounded to integer millimetres. Reject empty, invalid or oversized graphs (5000 nodes, 8000 directed arcs). The graph revision hashes the pinned source identity, actual ordered segment data, complete selected observation rows, reference instant and policy revision.

Required checks: access, direction, wheelchair flags for wheelchair profiles, barrier, width, directional incline, surface, step count and obstruction on the segment; also access, wheelchair flags, barrier, kerb height and obstruction on BOTH endpoints. Conservative pilot rules deliberately require evidence rather than treating an absent tag as zero or clear. These are engineering screening criteria, not validated universal mobility requirements. Width/kerb mm; signed grade integer tenths of percent, reversed with travel direction. Test presets are illustrative, not medical or standards advice. A ramp tag/observation never overrides steps or supplies width/slope. A lowered kerb tag supplies no measured height. Unrecognized or conditional access, ambiguous one-way and unresolved physical barriers need review and are excluded. Explicit foot-specific restrictions take precedence over general access. Archive positive values alone do not satisfy a required positive constraint; archive restrictions are retained even against positive reports. Mixed/current disagreement or disagreement with a parsed archival value blocks both modes. Unknown raw values remain unassessed. Invalid out-of-range numeric values require review. The OSM import does not capture every direction/turn/barrier tag, terrain, geometry, crossing detail or level transition; no actual accessibility claim.

In enabled local community mode, select all approved non-superseded observations as of one reference instant (bound 20000, fail on overflow); do not use the UI's 50-row list. Only include reviewed/observed data at or before that instant. Expiry at or before the instant is unknown, never cleared; pending/rejected and superseded observations cannot establish current values. Retain raw archival source and observation references including observation/expiry time; no account or image data. Approval is not field verification. Ramp is retained in source identity but not used to infer accessibility. Required checks without current evidence cannot pass strict. No actual contribution data authorized. No real-world conflict resolution or expiry thresholds newly asserted.

## Output boundary

The only interactive surface is localized /lab/routing and /bg/lab/routing, available exclusively in dev/test. Fixed fictional endpoints, scenario and profile enums; no arbitrary coordinates, location, diagnosis, route history or real endpoint parameters. No JS required. The result shows test path, unassessed/assessed-in-fixture distance, per-link unknown reason and graph revision. No-route means no candidate in this graph under these rules; encountered exclusion counts are not proof of the physical cause. Same-endpoint is a separate non-route result. Responses no-store/noindex. Production guard denies the lab. Existing preview remains fictional.

The actual archived graph is evaluated only in the dev/test CLI app:routing:audit. It emits aggregate directed arc admission, unknown distance and exclusion reason counts plus counts from deterministic internal sample searches, not endpoints, path steps or coordinates. Directed distances are not unique pedestrian length; sample candidates are not accessible routes or a population estimate. All actual routing flags remain field_verified=false and live_navigation_available=false. No /api/v1/routes endpoint. No directions in Phase 6. #8 pilot validation, #13 accessibility/naming, #16 refresh, and #19 real community data/privacy operations remain gates, with explicit release authorization required.

## Verification

Run the locked CI, archived graph and repeat aggregate diagnostics at the fixed reference timestamp, policy and reference-algorithm tests, real PostGIS/evidence integration including older conflicts beyond the UI limit, browser reflow/axe/no-JS checks and visual inspection. No production deployment. Stop at Phase 6 boundary.
