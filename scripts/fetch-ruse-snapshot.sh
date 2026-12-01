#!/bin/sh
set -eu

if [ "$#" -lt 1 ] || [ "$#" -gt 2 ]; then
    echo "Usage: $0 destination.json [main|private-coffee]" >&2
    exit 2
fi
root=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
target=$1
case "${2:-main}" in
    main) endpoint='https://overpass-api.de/api/interpreter' ;;
    private-coffee) endpoint='https://overpass.private.coffee/api/interpreter' ;;
    *) echo "Unsupported Overpass provider." >&2; exit 2 ;;
esac
printf '%s\n' "Fetching one bounded research snapshot from $endpoint" >&2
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
    "$endpoint" -o "$tmp"
# Publish only a complete file. The importer validates format and content.
ln "$tmp" "$target"
