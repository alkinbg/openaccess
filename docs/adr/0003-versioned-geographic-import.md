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
