#!/usr/bin/env bash

set -Eeuo pipefail

FSPBX_DIR="${FSPBX_DIR:-/var/www/fspbx}"

FILES=(
    "$FSPBX_DIR/app/Console/Commands/MobileAppMenu.php"
    "$FSPBX_DIR/app/Console/Commands/GenerateMobileAppPrompts.php"
    "$FSPBX_DIR/app/Services/MobileApp/SubscriptionRequestService.php"
    "$FSPBX_DIR/resources/freeswitch_scripts/mobile_app_menu.lua"
    "/usr/local/lib/fspbx-mobile-app/server.py"
)

for FILE in "${FILES[@]}"; do

    sudo -u www-data test -r "$FILE"

    echo "READABLE: $FILE"

done

sudo -u www-data test -x "$FSPBX_DIR"

sudo -u www-data test -r \
    /usr/share/freeswitch/scripts/mobile_app_menu.lua

echo "FreeSWITCH Lua script: PASSED"

luac5.2 -p \
    "$FSPBX_DIR/resources/freeswitch_scripts/mobile_app_menu.lua"

lua5.2 -e 'require("socket.unix")'

echo "LuaSocket dependency: PASSED"

systemctl is-active --quiet fspbx-mobile-app

echo "Backend service: ACTIVE"

SOCKET=/run/fspbx-mobile-app/backend.sock

for ATTEMPT in {1..15}; do

    if [[ -S "$SOCKET" ]]; then
        break
    fi

    sleep 1

done

[[ -S "$SOCKET" ]]

echo "Backend socket: AVAILABLE"

sudo -u www-data python3 - "$SOCKET" <<'PY'
import sys
import socket
import json

with socket.socket(socket.AF_UNIX, socket.SOCK_STREAM) as s:
    s.settimeout(5)
    s.connect(sys.argv[1])
    s.sendall(b'{"action":"healthcheck"}\n')

    response = json.loads(
        s.makefile("rb").readline()
    )

    if response.get("status") != "internal_error":
        raise RuntimeError("Unexpected backend response")

print("Backend socket communication: PASSED")
PY

COMMANDS="$(
    cd "$FSPBX_DIR"
    sudo -u www-data php artisan list --raw
)"

grep -q '^mobile-app:menu ' <<< "$COMMANDS"

echo "Laravel command registration: PASSED"

SOUND_DIR=/usr/share/freeswitch/sounds/en/us/pamlicotech/mobile-app

COUNT=0

for FILE in "$SOUND_DIR"/*.wav; do

    sudo -u www-data test -r "$FILE"

    COUNT=$((COUNT + 1))

done

[[ "$COUNT" -ge 29 ]]

echo "Audio announcements available: $COUNT"

PRICE_AUDIO="$(fs_cli -x 'say_string en en CURRENCY PRONOUNCED 5.00')"
[[ "$PRICE_AUDIO" == file_string://* ]]

echo "Currency announcements: AVAILABLE"

fs_cli -x 'status'

echo
echo "INSTALLATION HEALTH CHECK PASSED"
