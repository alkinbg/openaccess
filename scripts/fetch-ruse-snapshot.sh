#!/bin/sh
set -eu

if [ "$#" -ne 1 ]; then
    echo "Usage: $0 destination.json" >&2
    exit 2
fi
root=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
target=$1
if [ -e "$target" ]; then
    echo "Refusing to overwrite an existing snapshot." >&2
    exit 1
fi
mkdir -p "$(dirname -- "$target")"
tmp=$(mktemp "$(dirname -- "$target")/.osm-snapshot.XXXXXX")
trap 'rm -f "$tmp"' EXIT HUP INT TERM
curl --fail --silent --show-error --connect-timeout 15 --max-time 100 --max-filesize 8388608 \
    --user-agent 'OpenAccess bounded pilot research (https://github.com/alkinbg/openaccess)' \
    --data-urlencode "data@$root/research/ruse-coverage.overpassql" \
    'https://overpass-api.de/api/interpreter' -o "$tmp"
# Publish only a complete file. The importer validates format and content.
ln "$tmp" "$target"
