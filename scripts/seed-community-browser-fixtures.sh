#!/bin/sh
set -eu

if [ "${OPENACCESS_COMMUNITY_ENABLED:-0}" != 1 ]; then
    echo 'Explicitly enable local synthetic community mode first.' >&2
    exit 1
fi

# These credentials and pixels are public, synthetic test fixtures. Never use
# them on a public server or against a database containing real submissions.
printf '%s\n' 'synthetic-only-password' | docker compose run --rm -T app php bin/console app:community:account:create e2e-contributor --password-stdin --no-interaction
printf '%s\n' 'synthetic-only-password' | docker compose run --rm -T app php bin/console app:community:account:create e2e-moderator --moderator --password-stdin --no-interaction
mkdir -p var
docker compose run --rm -T app php -r '$im = imagecreatetruecolor(200, 120); imagefill($im, 0, 0, imagecolorallocate($im, 230, 240, 230)); imagefilledrectangle($im, 60, 30, 139, 89, imagecolorallocate($im, 255, 0, 0)); imagepng($im, "var/community-browser-photo.png");'
