# Hosting strategy

Status: provisional. No hosting provider selected or paid resources provisioned.

## Now: local development and CI

Docker Compose runs PHP/Symfony and PostGIS on a developer machine. GitHub hosts source code and runs CI subject to repository settings. No domain, paid account, public service or proprietary map backend is required for Phase 1.

## Pilot and beta

Start with one small Linux host or an approved donated/academic/nonprofit environment, with sufficient disk and memory measured after importing the bounded pilot dataset. Use standard containers or PHP-FPM/Nginx, PostgreSQL/PostGIS, encrypted backups and HTTPS. Keep spatial data exportable via pg_dump and documented open formats. Serve map tiles through an appropriate provider or local extracts; OpenStreetMap's public infrastructure is not an unlimited production tile or geocoding service. Evaluate usage policy, attribution, traffic limits and costs before release.

Do not deploy a full country/planet import or self-host a large routing engine until resource measurements justify it. Prefer bounded pilot data. Defer Redis, object storage, separate routing service and CDN until workloads require them.

## Approval gate

Before spending money or publishing a beta, estimate actual storage, compute, bandwidth, backup and map/routing costs; compare current provider terms and nonprofit options; document recovery objectives, restore test, security ownership and exit plan. The maintainer must approve the provider, budget, domain and production release. The application must remain portable between hosts.
