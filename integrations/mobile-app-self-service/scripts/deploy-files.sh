#!/usr/bin/env bash

set -Eeuo pipefail

PKG="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FSPBX_DIR="${FSPBX_DIR:-/var/www/fspbx}"

export FSPBX_DIR
bash "$PKG/scripts/check-paths.sh" >&2


if [[ "${1:-}" != "--apply" ]]; then
    echo "File deployment requires --apply."
    exit 1
fi

if [[ "$EUID" -ne 0 ]]; then
    echo "Run as root."
    exit 1
fi

if [[ ! "$FSPBX_DIR" =~ ^/[a-zA-Z0-9_./-]+$ ]]; then
    echo "Unsupported FSPBX path."
    exit 1
fi

while IFS= read -r -d '' FILE; do

    RELATIVE="${FILE#"$PKG/laravel/"}"

    install -D -o root -g www-data -m 640 \
        "$FILE" "$FSPBX_DIR/$RELATIVE"

done < <(
    find "$PKG/laravel" -type f -print0
)

install -D -o root -g www-data -m 640 \
    "$PKG/freeswitch/scripts/mobile_app_menu.lua" \
    "$FSPBX_DIR/resources/freeswitch_scripts/mobile_app_menu.lua"

install -d -o root -g www-data -m 750 \
    /usr/local/lib/fspbx-mobile-app

install -o root -g www-data -m 750 \
    "$PKG/backend/server.py" \
    /usr/local/lib/fspbx-mobile-app/server.py

SOUND_DIR="/usr/share/freeswitch/sounds/en/us/pamlicotech/mobile-app"

mkdir -p "$SOUND_DIR"

for FILE in "$PKG"/freeswitch/sounds/*.wav; do

    install -o www-data -g www-data -m 644 \
        "$FILE" "$SOUND_DIR/$(basename "$FILE")"

done

TMP_SERVICE="$(mktemp)"

trap 'rm -f "$TMP_SERVICE"' EXIT

python3 - \
    "$PKG/systemd/fspbx-mobile-app.service" \
    "$TMP_SERVICE" "$FSPBX_DIR" <<'PY'
import sys
from pathlib import Path

source, destination, root = sys.argv[1:]

template = Path(source).read_text()

Path(destination).write_text(
    template.replace("@FSPBX_DIR@", root)
)
PY

install -o root -g root -m 644 \
    "$TMP_SERVICE" \
    /etc/systemd/system/fspbx-mobile-app.service

install -o root -g root -m 644 \
    "$PKG/systemd/fspbx-mobile-app.conf" \
    /etc/tmpfiles.d/fspbx-mobile-app.conf

echo "Application files deployed."
