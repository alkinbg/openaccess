# ADR 0003 — Bounded, versioned OSM data import

Date: 2026-12-01. Status: proposed in Phase 3.

## Decision and verification

Use the existing PHP 8.4.1+, Symfony 8.2, Doctrine DBAL 4.6.0 and PostgreSQL/PostGIS 18/3.7. Add DoctrineMigrationsBundle ^4.0 for explicit, tracked schema migrations rather than building a custom migration mechanism. Resolved and verified DoctrineMigrationsBundle 4.0.1 and doctrine/migrations 3.10.0, compatible with PHP 8.4.1+, DBAL 4.6.0 and Symfony 8.2.0. The only other added package is symfony/stopwatch 8.2.0; no existing dependency versions changed. Both MIT. Packagist showed zero package advisories when checked; Composer audit and locked CI are still required. Partial dependency resolution, migration and initial test/audit passed in https://github.com/alkinbg/openaccess/actions/runs/46646126758. The exact CI-generated lock was reviewed and committed; its Git blob hash matched the runner.

Use bounded Overpass JSON via a one-off curl request, not a new HTTP library or remote service in application runtime. Public Overpass capacity is shared and subject to availability; the first bounded capture returned HTTP 502. Private.coffee's published terms (https://overpass.private.coffee/) were checked on 2026-12-01: use only for offline research, never as a critical/live routing service; identify the project and limit requests. Pilot capture is isolated from normal CI and uses a single explicitly selected public provider. A temporary branch-push trigger for the initial alternative-provider research attempt made its timeout appear as a failed PR check. Removed that trigger; future remote captures use workflow_dispatch only, retain genuine failure status and archive evidence on success. The research workflow becomes manually dispatchable after it exists on main. Local capture remains available before merge. See https://docs.github.com/en/pull-requests/how-tos/merge-and-close-pull-requests/troubleshooting-required-status-checks and https://docs.github.com/en/actions/how-tos/manage-workflow-runs/manually-run-a-workflow. A successful deterministic CI never substitutes for the live pilot audit. Regional extracts and osmium are candidates for large areas. PostGIS stores WGS84 geometry; ST_Length(geometry::geography) yields metres. DBAL uses parameterized SQL and transactions; schema uses GiST indexes and composite foreign keys.

## Sources checked

- https://packagist.org/packages/doctrine/doctrine-migrations-bundle
- https://packagist.org/packages/doctrine/migrations
- https://symfony.com/bundles/DoctrineMigrationsBundle
- https://www.doctrine-project.org/projects/doctrine-dbal/en/current/reference/transactions.html
- https://www.doctrine-project.org/projects/doctrine-dbal/en/current/reference/data-retrieval-and-manipulation.html
- https://postgis.net/docs/ST_MakeLine.html
- https://postgis.net/docs/ST_Length.html
- https://wiki.openstreetmap.org/wiki/Overpass_API
- https://wiki.openstreetmap.org/wiki/Overpass_API/Overpass_QL
- https://wiki.openstreetmap.org/wiki/Key:sidewalk
- https://wiki.openstreetmap.org/wiki/Key:incline
- https://wiki.openstreetmap.org/wiki/Key:kerb
- https://www.openstreetmap.org/copyright

## Data model and boundaries

geo_snapshot records the exact source SHA-256, query SHA-256, source kind, area key, source database timestamp, import revision, attribution, license and bounds. A single transaction creates the complete snapshot; the unique identity makes reruns of identical bytes idempotent. Imports are append-only by revision; no automatic deletion/activation. geo_node and geo_way preserve source identifiers, ordered references and allowlisted raw attributes (no contributor usernames or arbitrary personal contact tags). geo_segment is a two-node linear geometry in original way order. Different source node IDs at the same coordinate stay distinct. Area ways and edge exclusions are documented.

No routing graph or public API yet. Exact reversed geometry duplicates remain distinct source records but are diagnosed and grouped for geometric length statistics. Road context is kept apart from pedestrian candidates. Unknown tags remain absent or explicitly unknown. Tag presence is not an assessment. Importer is bounded to 8 MiB, 50k elements and 200k node references; large datasets require a streaming import design after measurement. The schema migration cannot be rolled back destructively because it may contain observations; use backups and reviewed corrective migrations.

See research/README.md for the exact pilot definition and workflow. No claim of live data coverage until the audit has been executed.

## Offline PBF alternative (2026-12-01)

Both public Overpass captures failed. Add an offline extraction tool using the public Geofabrik regional PBF, osmium-tool and Python standard library (research tooling only). Checked the [Geofabrik technical description](https://download.geofabrik.de/technical.html), [Bulgaria extracts](https://download.geofabrik.de/europe/bulgaria.html), [Ubuntu 24.04 package](https://packages.ubuntu.com/noble/osmium-tool), [complete_ways](https://manpages.ubuntu.com/manpages/noble/man1/osmium-extract.1.html), [tags-filter](https://docs.osmcode.org/osmium/latest/osmium-tags-filter.html), [fileinfo](https://docs.osmcode.org/osmium/latest/osmium-fileinfo.html) and [check-refs](https://manpages.ubuntu.com/manpages/noble/man1/osmium-check-refs.1.html). Preserve all referenced nodes, require the PBF replication timestamp and retain SHA-256 of source, extraction spec and intermediate/output. Only the PHP-allowlisted snapshot may be shared. No new Composer or npm dependencies. Existing schema query_sha256 identifies the exact extraction specification; source method is retained in the snapshot and manifest. PBF extraction uses a node-in-rectangle selection, not clipping/intersection of arbitrary geometries. Test with synthetic XML first and require a successful real extraction/import before closing #4. No live routing or accessibility assurance.
