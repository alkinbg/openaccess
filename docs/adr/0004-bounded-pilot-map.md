# ADR 0004 — Read-only pilot map, local assets

Date: 2026-12-01. Status: proposed in Phase 4.

## Decision

For the fixed Ruse pilot (2111 line segments and a small set of mapped points), use stable Leaflet 1.9.4 with its SVG renderer and direct GeoJSON. Compare with MapLibre GL JS: MapLibre's current v6 documentation requires WebGL2 and an ESM/worker integration; useful for larger vector-tile datasets, unnecessary for this bounded inventory. Symfony UX Map currently supports Leaflet and Google renderers; its PHP-to-JS bridge is not needed for a single bounded GeoJSON endpoint and server-rendered list. Re-evaluate the renderer when measured scale or interaction needs change. No external tile provider, API key, runtime CDN, paid service, tracking or geolocation. Road context is from the archived OSM snapshot, not an invented basemap.

Leaflet is BSD-2-Clause and has no runtime npm dependencies. Stable version, package tarball/integrity and published JS/CSS SHA-256 checked. The lock adds only Leaflet; npm ci validates registry integrity, npm audit checks the resolved set, and assets:build verifies the official dist hashes and copies the runtime assets, images and license to public/vendor/leaflet. Build-time Node only, no bundler or Symfony runtime dependency. CI/browser measurements and visual review required before acceptance.

Sources checked:
- https://leafletjs.com/download.html
- https://leafletjs.com/reference-1.9.4.html
- https://registry.npmjs.org/leaflet/1.9.4
- https://github.com/Leaflet/Leaflet/security
- https://maplibre.org/maplibre-gl-js/docs/
- https://maplibre.org/maplibre-gl-js/docs/guides/v5-to-v6-migration-guide/
- https://symfony.com/bundles/ux-map
- https://postgis.net/docs/ST_AsGeoJSON.html
- https://postgis.net/docs/ST_MakeEnvelope.html

## API and evidence

GET /api/v1/map/features?bbox=west,south,east,north&profile=wheelchair. Default bbox is the fixed pilot; requests outside it are rejected. Parameters must be scalar, finite, ordered, and bounded. Return at most 4000 complete intersecting features, no silently truncated response. The repository selects only the exact archived source/specification SHA-256 and importer revision, never the latest unreviewed dataset or synthetic data. Missing snapshot returns 503; no fictional fallback. Longitude/latitude WGS84 GeoJSON; road context separate from pedestrian candidates and mapped points. A server-rendered paginated list provides the same feature IDs, source tags, coordinates, flags, and links to original OSM objects without JS. Map and list use the same read service.

Profiles overview, step-free and wheelchair provide raw-source screening only. Mapped stairs, explicit restrictions and wheelchair=no can flag a reported limitation; mixed or limited wheelchair values require review. No assessed-compatible state without field observations. Unknown stays unknown. Width/slope parsing, directional feasibility, independent observations and route calculations are out of scope. Source timestamp is visible but not an observation date; an age notice at 90 days concerns only the source snapshot. Real stale/conflicting observations remain unavailable until the community evidence model. The map is a development preview, noindex, read-only, with persistent ODbL attribution and no safety promise.

## Verification and gates

Test API, invalid inputs, profile classifications, real counts, keyboard and text fallback, local-only requests, renderer failure and mobile reflow. Screenshot review required. Maintain #13 and #16 before public release; real device/screen-reader and lived-experience tests are not replaced by automated axe checks. Stop before Phase 5.

Use a persistent selected-feature panel below the map rather than transient map popups. Raw tags remain iterable arrays for Twig and JSON objects for API consumers. The map shows a metric scale, north-up orientation and clearly states that street names/building tiles are not included. Selection styling is not an accessibility rating.

## Review corrections (2026-12-01)

OSM purpose- and group-specific access values such as `customers`, `destination`, `delivery`, `agricultural`, `forestry`, `military`, and `permit` are reported limitations, not a categorical claim of inaccessible infrastructure. Explicit `foot` overrides general `access`; a positive wheelchair tag does not override access restrictions in this screening policy. See https://wiki.openstreetmap.org/wiki/Key:access. Regression tests exercise the actual customer-only point for every profile. Conditional/time-dependent restriction parsing remains out of scope; retain the raw tags and never promote unassessed data into compatibility.

The first desktop screenshot showed unused map space caused by integer zoom snapping. Use Leaflet fractional `zoomSnap: 0.25` to fit the complete pilot more closely (https://leafletjs.com/reference-1.9.4.html). The mobile browser test previously selected a horizontal path whose SVG geometry box had zero height despite its painted stroke. Check the visible map, SVG and at least one visible vector while retaining the actual feature-count check and interaction/accessibility assertions.

GeoJSON coordinate extents follow RFC 7946 section 5 (https://www.rfc-editor.org/rfc/rfc7946.html#section-5). The bounded request envelope is `metadata.query_bbox`; the optional collection `bbox` contains the actual returned coordinates, including complete segments crossing a query boundary, and is omitted for empty results. The map fits the requested pilot bounds. Full and subset API regressions verify the actual extent.

Explicit foot/general access restrictions take precedence over the road-context state for all profiles. Retain the road-context category and source geometry; highlighting a restriction does not establish a sidewalk or verified route. Explicit access restrictions also take precedence over mixed wheelchair values (all raw values remain in details). The actual archived customer-only service way and foot-prohibited road-context segments are covered by API regressions across every profile.

Locale switches preserve the validated profile, category filter, effective list page and selected feature ID. The controller supplies an explicit allowlisted parameter map; arbitrary request parameters are not carried into the locale links. Functional and browser regressions check both directions, the same source object and unchanged list items. No routing or geographic-data changes.
