#!/usr/bin/env bash

set -Eeuo pipefail

PKG="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
FSPBX_DIR="${FSPBX_DIR:-/var/www/fspbx}"

export FSPBX_DIR
bash "$PKG/scripts/check-paths.sh" >&2


export FSPBX_DIR

REQUESTED_CODE=""
APPLY=false

while [[ $# -gt 0 ]]; do
    case "$1" in
        --feature-code)
            REQUESTED_CODE="${2:?Feature code required}"
            shift 2
            ;;
        --apply)
            APPLY=true
            shift
            ;;
        --dry-run)
            APPLY=false
            shift
            ;;
        *)
            echo "Unknown argument: $1"
            exit 1
            ;;
    esac
done

echo "=============================================="
echo "FSPBX Mobile App Self-Service"
echo "Pamlico Tech Solutions"
echo "=============================================="

if [[ "$EUID" -ne 0 ]]; then
    echo "Run this installer as root."
    exit 1
fi

if [[ ! "$FSPBX_DIR" =~ ^/[a-zA-Z0-9_./-]+$ ]]; then
    echo "Unsupported FSPBX directory path."
    exit 1
fi

if [[ ! -f "$FSPBX_DIR/artisan" ]] ||
   [[ ! -f "$FSPBX_DIR/vendor/autoload.php" ]]; then
    echo "FSPBX installation not found."
    exit 1
fi

EXPECTED="$(cat "$PKG/manifest/fspbx-base-commit.txt")"
CURRENT="$(git -C "$FSPBX_DIR" rev-parse HEAD)"

if [[ "$EXPECTED" != "$CURRENT" ]] &&
    ! grep -Fxq "$CURRENT" "$PKG/manifest/additional-base-commits.txt"; then
    echo "Unverified FSPBX version."
    echo "Expected: $EXPECTED"
    echo "Current:  $CURRENT"
    echo "Installation aborted."
    exit 1
fi

echo "FSPBX compatibility: PASSED"

if [[ -n "$REQUESTED_CODE" ]]; then
    CODE="$(
        bash "$PKG/scripts/select-feature-code.sh" \
            "$REQUESTED_CODE"
    )"
else
    CODE="$(
        bash "$PKG/scripts/select-feature-code.sh"
    )"
fi

echo "Selected feature code: $CODE"

php "$PKG/database/install.php" \
    "$FSPBX_DIR" "$CODE"

echo "Database preflight: PASSED"

while IFS= read -r -d '' FILE; do
    php -l "$FILE"
done < <(
    find "$PKG/laravel" -name '*.php' -print0
)

python3 - "$PKG/backend/server.py" <<'PY'
import sys
from pathlib import Path

p = Path(sys.argv[1])
compile(p.read_text(), str(p), "exec")
print("Python syntax: PASSED")
PY

if command -v luac5.2 >/dev/null 2>&1; then
    luac5.2 -p \
        "$PKG/freeswitch/scripts/mobile_app_menu.lua"
fi

echo
echo "Installation directory: $FSPBX_DIR"
echo "Feature code: $CODE"
echo "Existing database settings will be preserved."
echo "No FreeSWITCH restart will be performed."

if [[ "$APPLY" != true ]]; then
    echo
    echo "DRY RUN COMPLETE"
    echo "No installation changes were made."
    echo "Use --apply to perform installation."
    exit 0
fi


# Prevent simultaneous module installations.
exec 9>/run/lock/fspbx-mobile-app-install.lock

if ! flock -n 9; then
    echo "Another installation is already running."
    exit 1
fi

if [[ -t 0 ]]; then
    read -rp "Proceed with installation? [y/N]: " CONFIRM

    if [[ "${CONFIRM,,}" != "y" ]]; then
        echo "Installation cancelled."
        exit 0
    fi
fi

# Recheck the selected feature code before deployment.
php "$PKG/scripts/check-feature-code.php" \
    "$FSPBX_DIR" "$CODE"

echo "Creating installation backup..."

BACKUP="$(bash "$PKG/scripts/backup-files.sh")"

(
    umask 077

    php "$PKG/database/backup.php" \
        "$FSPBX_DIR" > "$BACKUP/database.json"

    python3 -m json.tool \
        "$BACKUP/database.json" > /dev/null
)

export FSPBX_INSTALL_JOURNAL="$BACKUP/install-journal.json"

echo "Installation backup: $BACKUP"

FILES_CHANGED=false

rollback_installation() {

    local RESULT="$1"
    local FAILED=false

    trap - ERR INT TERM

    set +e

    echo
    echo "Installation failed. Attempting rollback."

    if [[ -f "$FSPBX_INSTALL_JOURNAL" ]]; then

        php "$PKG/database/rollback.php" \
            "$FSPBX_DIR" \
            "$FSPBX_INSTALL_JOURNAL" \
            --apply || FAILED=true

    fi

    if [[ "$FILES_CHANGED" == true ]]; then

        bash "$PKG/scripts/restore-files.sh" \
            "$BACKUP" --apply || FAILED=true

    fi

    if [[ "$FAILED" == true ]]; then
        echo "WARNING: Rollback requires manual attention."
    else
        echo "Module rollback completed."
    fi

    echo "Backup retained at: $BACKUP"

    exit "$RESULT"
}

trap 'rollback_installation $?' ERR
trap 'rollback_installation 130' INT
trap 'rollback_installation 143' TERM

echo "Installing required dependencies..."

bash "$PKG/scripts/install-dependencies.sh" --apply

FILES_CHANGED=true

echo "Deploying application files..."

bash "$PKG/scripts/deploy-files.sh" --apply

echo "Configuring backend service..."

systemd-tmpfiles --create \
    /etc/tmpfiles.d/fspbx-mobile-app.conf

systemctl daemon-reload

systemctl enable fspbx-mobile-app

systemctl restart fspbx-mobile-app

echo "Verifying application installation..."

bash "$PKG/scripts/verify-installation.sh"

echo "Installing database configuration..."

php "$PKG/database/install.php" \
    "$FSPBX_DIR" "$CODE" --apply

trap - ERR INT TERM

echo
echo "=============================================="
echo "INSTALLATION COMPLETE"
echo "=============================================="
echo "Feature code: $CODE"
echo "Manage another extension: ${CODE}<extension>"
echo "Backup location: $BACKUP"
echo
echo "Existing configuration has been preserved."
echo "New installations remain disabled by default."
echo "FreeSWITCH was not restarted."
echo
echo "Configure credentials and pricing in:"
echo "Advanced > Default Settings > mobile_apps"
