#!/bin/sh
set -eu

composer validate --strict
composer audit --no-interaction
find src tests public config migrations scripts -type f -name '*.php' -exec sh -c 'for file do php -l "$file" || exit 1; done' sh {} +
php -l bin/console
php bin/console lint:yaml config --env=test
php bin/console lint:twig templates --env=test
php bin/console lint:container --env=test
vendor/bin/phpunit
