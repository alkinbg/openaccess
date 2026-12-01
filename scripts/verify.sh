#!/bin/sh
set -eu

composer validate --strict
composer audit --no-interaction
find src tests public config -type f -name '*.php' -exec php -l {} \;
php -l bin/console
php bin/console lint:yaml config --env=test
php bin/console lint:twig templates --env=test
php bin/console lint:container --env=test
vendor/bin/phpunit
