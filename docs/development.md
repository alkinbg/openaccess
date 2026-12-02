# Local development

Phase 1 uses Symfony 8.2, PHP 8.4 and PostgreSQL 18/PostGIS 3.7. Docker Compose v2 provides an isolated local environment on amd64 (the upstream PostGIS image currently targets amd64). No paid map, API keys, Redis or external routing services are required. The read-only pilot map uses locally built Leaflet assets.

## Start

```sh
git clone https://github.com/alkinbg/openaccess.git
cd openaccess
export OPENACCESS_UID=$(id -u) OPENACCESS_GID=$(id -g)
docker compose build app
docker compose run --rm --no-deps app composer install --no-interaction
docker compose up -d --wait db
docker compose run --rm app php bin/console doctrine:migrations:migrate --no-interaction
docker compose run --rm app php bin/console app:geo:import research/data/ruse-centre-v1.json --source-manifest=research/data/manifest.json --extraction-spec=research/data/extraction-spec.json
npm ci --ignore-scripts
npm run assets:build
docker compose up -d --wait app
```

Open http://127.0.0.1:8090. The optional OPENACCESS_PORT environment variable changes the host port. The database is not published to the host. The PHP built-in web server and example credentials are for development only.

On Windows, run the commands in WSL. The UID/GID variables prevent root-owned vendor and cache files. On other Docker hosts adjust the UID/GID if necessary.

## Verify

```sh
docker compose run --rm app sh scripts/verify.sh
```

The test suite checks the localized previews, liveness, real PostGIS queries, versioned geographic import, and the archived pilot map API and text list. Seed the exact archived snapshot using the setup command above before running the suite. Apply the tracked migrations to the disposable local database before running tests. Geographic fixtures are synthetic and their test transactions are rolled back. Tests use the disposable local database and must never be pointed at production.

Stop with `docker compose down`. Database volumes are retained; do not use `down -v` unless you intend to delete local data.

## Dependency lock

The committed composer.lock is the dependency contract. Use `composer install`; do not run `composer update` as part of normal setup or CI. Dependency updates belong in separate PRs with a new lock, audit and tests. The original lock was resolved using the successful [bootstrap CI run](https://github.com/alkinbg/openaccess/actions/runs/46637516373).

## Native setup

With PHP 8.4+, Composer 2 and a PostgreSQL database with PostGIS installed, copy development configuration into .env.local as needed (never commit it), run composer install, and use the local Symfony CLI or PHP development server. Override DATABASE_URL. Apply tracked migrations on the local database before import. See [pilot research](../research/README.md). Production deployment is deliberately out of scope.

## Local community reporting (Phase 5)

Community mode is disabled by default and cannot be enabled in prod. For an isolated **synthetic-data-only** development database, apply the tracked migrations, then:

```sh
export OPENACCESS_COMMUNITY_ENABLED=1
docker compose build app
docker compose run --rm app composer install --no-interaction
docker compose run --rm app php bin/console doctrine:migrations:migrate --no-interaction
docker compose run --rm app php bin/console app:community:account:create test-contributor
docker compose run --rm app php bin/console app:community:account:create test-moderator --moderator
docker compose up -d --wait app
```

Use hidden passwords of 14–72 bytes and synthetic pseudonyms. Open /community or /bg/community, choose an eligible map feature and submit one structured observation. The second account reviews it; no self-approval. Only synthetic photos and measurements may be used. No public release, no actual personal information. See ADR 0005 for provisional expiry, privacy and limitations. Use a fresh disposable database when running the full tests.

For browser CI reproduction in a fresh disposable database: set `OPENACCESS_COMMUNITY_ENABLED=1`, run `sh scripts/seed-community-browser-fixtures.sh`, recreate the development app container, run `npm ci --ignore-scripts && npm run assets:build`, then `npm run test:browser`. The script provisions fixed synthetic-only accounts and one generated geometric image; do not use it in a real environment. The browser suite tests login, report submission, review, private/public media and accessible layouts.

## Routing laboratory (Phase 6)

In dev/test, open `/lab/routing` or `/bg/lab/routing` for fictional test scenarios. No actual endpoint selection or directions are offered. After seeding the exact archived snapshot as above, run an aggregate diagnostic twice at the same instant:

```sh
docker compose run --rm app php bin/console app:routing:audit --as-of=2026-12-02T00:00:00Z --env=test --no-debug
```

The command returns no paths, coordinates or user identities. Source timestamps, graph revision, arc counts and sample-search counts are diagnostic, not accessible route claims. In enabled local community mode the reference instant also selects synthetic approved observation history. See ADR 0006. Production refuses both the lab and the command.

## Pilot inspection planning (Phase 7)

See the [pilot protocol](pilot/README.md). After importing the pinned archived snapshot, generate a blank worklist with `docker compose run --rm app php bin/console app:pilot:plan-inspection --env=dev --no-debug`. Default six items per available tag stratum (at most 30); `--per-stratum` accepts 1–25. The command excludes community records and refuses production. Source hashes, planned segment/endpoint checks and synthetic-form gaps are included. Every value is null and not inspected. This is an unordered infrastructure inventory, not navigation or a collection authorization. No field record ingestion or real participant collection is enabled.
