#!/usr/bin/env bash

set -Eeuo pipefail

FSPBX_DIR="${FSPBX_DIR:-/var/www/fspbx}"

if [[ "$EUID" -ne 0 ]]; then
    echo "Run as root."
    exit 1
fi

check_path() {
    local TARGET="$1"
    local RESOLVED

    RESOLVED="$(realpath -m -- "$TARGET")"

    if [[ "$TARGET" != "$RESOLVED" ]]; then
        echo "Unexpected path resolution:"
        echo "Requested: $TARGET"
        echo "Resolved:  $RESOLVED"
        exit 1
    fi

    echo "SAFE PATH: $TARGET"
}

check_path "$FSPBX_DIR"
check_path "$FSPBX_DIR/app/Console/Commands"
check_path "$FSPBX_DIR/app/Services/MobileApp"
check_path "$FSPBX_DIR/resources/freeswitch_scripts"
check_path "/usr/local/lib/fspbx-mobile-app"
check_path "/etc/systemd/system/fspbx-mobile-app.service"
check_path "/etc/tmpfiles.d/fspbx-mobile-app.conf"
check_path "/usr/share/freeswitch/sounds/en/us/pamlicotech/mobile-app"


PKG="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

check_path "$FSPBX_DIR/app/Console/Commands/MobileAppMenu.php"
check_path "$FSPBX_DIR/app/Console/Commands/GenerateMobileAppPrompts.php"
check_path "$FSPBX_DIR/app/Services/MobileApp/SubscriptionRequestService.php"
check_path "$FSPBX_DIR/resources/freeswitch_scripts/mobile_app_menu.lua"
check_path "/usr/local/lib/fspbx-mobile-app/server.py"

for FILE in "$PKG"/freeswitch/sounds/*.wav; do
    check_path "/usr/share/freeswitch/sounds/en/us/pamlicotech/mobile-app/$(basename "$FILE")"
done

EXPECTED="$FSPBX_DIR/resources/freeswitch_scripts"
ACTUAL="$(realpath -m /usr/share/freeswitch/scripts)"

if [[ "$ACTUAL" != "$EXPECTED" ]]; then
    echo "Unexpected FreeSWITCH script directory."
    echo "Expected: $EXPECTED"
    echo "Actual:   $ACTUAL"
    exit 1
fi

echo "FreeSWITCH script directory verified."
echo "FILESYSTEM PATH VALIDATION PASSED"
