#!/usr/bin/env bash

set -Eeuo pipefail

PKG="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
FSPBX_DIR="${FSPBX_DIR:-/var/www/fspbx}"

export FSPBX_DIR

ACTION="${1:-status}"

if [[ "$EUID" -ne 0 ]]; then
    echo "Run as root."
    exit 1
fi

case "$ACTION" in

    status)
        php "$PKG/database/activation.php" \
            "$FSPBX_DIR" status

        echo
        echo "Backend service:"
        systemctl is-active fspbx-mobile-app || true
        ;;

    enable|disable)

        exec 9>/run/lock/fspbx-mobile-app-install.lock

        if ! flock -n 9; then
            echo "Another module operation is running."
            exit 1
        fi

        if [[ "$ACTION" == "enable" ]]; then
            bash "$PKG/scripts/verify-installation.sh"
        fi

        if [[ "${2:-}" != "--apply" ]]; then
            echo "Requested operation: $ACTION"
            echo "No configuration changes made."
            echo "Supply --apply to continue."
            exit 0
        fi

        php "$PKG/database/activation.php" \
            "$FSPBX_DIR" "$ACTION"

        echo "Clearing native dialplan cache..."

        if ! (
            cd "$FSPBX_DIR"

            sudo -u www-data php artisan tinker --execute='
                app(\App\Services\DialplanService::class)
                    ->clearDialplanCache("global");
            '
        ); then
            echo "WARNING: Database updated, but cache clearing failed."
            exit 1
        fi

        echo "Updated configuration:"

        php "$PKG/database/activation.php" \
            "$FSPBX_DIR" status

        echo "No FreeSWITCH restart performed."
        ;;

    health)
        bash "$PKG/scripts/verify-installation.sh"
        ;;

    *)
        echo "Usage: $0 {status|health|enable|disable}"
        echo "Enable and disable require --apply."
        exit 1
        ;;

esac
