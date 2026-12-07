#!/usr/bin/env bash

set -Eeuo pipefail

BACKUP="${1:?Backup directory required}"
MODE="${2:---dry-run}"

if [[ "$EUID" -ne 0 ]]; then
    echo "Run as root."
    exit 1
fi

BACKUP="$(realpath "$BACKUP")"

case "$BACKUP" in
    /var/backups/fspbx-mods/mobile-app-self-service/install-*)
        ;;
    *)
        echo "Invalid backup directory."
        exit 1
        ;;
esac

for FILE in existing-files.txt new-files.txt \
    service-active.txt service-enabled.txt \
    fspbx-directory.txt; do

    if [[ ! -f "$BACKUP/$FILE" ]]; then
        echo "Incomplete backup: $FILE missing."
        exit 1
    fi

done

if [[ "$MODE" != "--apply" &&
      "$MODE" != "--dry-run" ]]; then
    echo "Invalid rollback mode."
    exit 1
fi

while IFS= read -r FILE; do
    [[ -z "$FILE" ]] && continue

    if [[ ! -f "$BACKUP/files$FILE" ]]; then
        echo "Missing backup file: $FILE"
        exit 1
    fi

    echo "RESTORE: $FILE"

done < "$BACKUP/existing-files.txt"

while IFS= read -r FILE; do
    [[ -z "$FILE" ]] && continue

    echo "REMOVE NEW FILE: $FILE"

done < "$BACKUP/new-files.txt"

if [[ "$MODE" == "--dry-run" ]]; then
    echo "ROLLBACK DRY RUN COMPLETE"
    echo "No files or services changed."
    exit 0
fi


FSPBX_DIR="$(cat "$BACKUP/fspbx-directory.txt")"

export FSPBX_DIR

PKG="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

bash "$PKG/scripts/check-paths.sh" >&2


if [[ ! "$FSPBX_DIR" =~ ^/[a-zA-Z0-9_./-]+$ ]]; then
    echo "Invalid FSPBX directory."
    exit 1
fi

validate_path() {
    local FILE="$1"

    case "$FILE" in
        "$FSPBX_DIR/app/Console/Commands/MobileAppMenu.php"|\
        "$FSPBX_DIR/app/Console/Commands/GenerateMobileAppPrompts.php"|\
        "$FSPBX_DIR/app/Services/MobileApp/SubscriptionRequestService.php"|\
        "$FSPBX_DIR/resources/freeswitch_scripts/mobile_app_menu.lua"|\
        /usr/local/lib/fspbx-mobile-app/server.py|\
        /etc/systemd/system/fspbx-mobile-app.service|\
        /etc/tmpfiles.d/fspbx-mobile-app.conf)
            return 0
            ;;
        /usr/share/freeswitch/sounds/en/us/pamlicotech/mobile-app/*.wav)
            [[ "$(dirname "$FILE")" == \
                "/usr/share/freeswitch/sounds/en/us/pamlicotech/mobile-app" ]]
            return
            ;;
        *)
            echo "Unexpected rollback destination: $FILE" >&2
            return 1
            ;;
    esac
}

# Validate every destination before making any changes.
while IFS= read -r FILE; do
    [[ -z "$FILE" ]] && continue
    validate_path "$FILE"

    if [[ -L "$FILE" ]]; then
        echo "Unexpected symbolic link: $FILE"
        exit 1
    fi

done < <(
    cat "$BACKUP/existing-files.txt" \
        "$BACKUP/new-files.txt"
)

systemctl stop fspbx-mobile-app 2>/dev/null || true

while IFS= read -r FILE; do
    [[ -z "$FILE" ]] && continue

    cp -a --remove-destination \
        "$BACKUP/files$FILE" "$FILE"

    echo "RESTORED: $FILE"

done < "$BACKUP/existing-files.txt"

while IFS= read -r FILE; do
    [[ -z "$FILE" ]] && continue

    rm -f -- "$FILE"

    echo "REMOVED: $FILE"

done < "$BACKUP/new-files.txt"

systemctl daemon-reload

if [[ "$(cat "$BACKUP/service-enabled.txt")" == "enabled" ]]; then
    systemctl enable fspbx-mobile-app
else
    systemctl disable fspbx-mobile-app 2>/dev/null || true
fi

if [[ "$(cat "$BACKUP/service-active.txt")" == "active" ]]; then
    systemctl start fspbx-mobile-app
fi

echo "FILESYSTEM ROLLBACK COMPLETE"

