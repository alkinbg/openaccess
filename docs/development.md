# Local development

Phase 1 uses Symfony 8.2, PHP 8.4 and PostgreSQL 18/PostGIS 3.7. Docker Compose v2 provides an isolated local environment on amd64 (the upstream PostGIS image currently targets amd64). No public map, API keys, Redis or external routing services are required.

## Start

```sh
git clone https://github.com/alkinbg/openaccess.git
cd openaccess
export OPENACCESS_UID=$(id -u) OPENACCESS_GID=$(id -g)
docker compose build app
docker compose run --rm --no-deps app composer install --no-interaction
docker compose up -d --wait db
docker compose up -d app
```

Open http://127.0.0.1:8090. The optional OPENACCESS_PORT environment variable changes the host port. The database is not published to the host. The PHP built-in web server and example credentials are for development only.

On Windows, run the commands in WSL. The UID/GID variables prevent root-owned vendor and cache files. On other Docker hosts adjust the UID/GID if necessary.

## Verify

```sh
docker compose run --rm app sh scripts/verify.sh
```

The test suite checks the home page, liveness response and a real PostGIS query. Tests use the disposable local database and must never be pointed at production.

Stop with `docker compose down`. Database volumes are retained; do not use `down -v` unless you intend to delete local data.

## Dependency lock

The initial dependency lock must be resolved using Composer, reviewed, and committed before Phase 1 is complete. Until then the first install resolves package versions and produces composer.lock; it is not a reproducible installation yet. CI retains the resolved lock as an artifact during bootstrap. Subsequent installs must use the committed lock; dependency updates belong in separate PRs.

## Native setup

With PHP 8.4+, Composer 2 and a PostgreSQL database with PostGIS installed, copy development configuration into .env.local as needed (never commit it), run composer install, and use the local Symfony CLI or PHP development server. Override DATABASE_URL. Production deployment is deliberately out of scope.
