#!/usr/bin/env bash

set -Eeuo pipefail

PKG="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FSPBX_DIR="${FSPBX_DIR:-/var/www/fspbx}"

export FSPBX_DIR
bash "$PKG/scripts/check-paths.sh" >&2


umask 077

BACKUP_ROOT="/var/backups/fspbx-mods/mobile-app-self-service"

mkdir -p "$BACKUP_ROOT"
chmod 700 "$BACKUP_ROOT"

BACKUP="$(mktemp -d "$BACKUP_ROOT/install-XXXXXXXX")"

mkdir -p "$BACKUP/files"

backup_file() {
    local FILE="$1"

    if [[ -f "$FILE" ]]; then

        mkdir -p "$BACKUP/files$(dirname "$FILE")"

        cp -a "$FILE" "$BACKUP/files$FILE"

        printf '%s\n' "$FILE" \
            >> "$BACKUP/existing-files.txt"

    elif [[ -e "$FILE" || -L "$FILE" ]]; then

        echo "Unexpected destination: $FILE" >&2
        exit 1

    else

        printf '%s\n' "$FILE" \
            >> "$BACKUP/new-files.txt"

    fi
}

touch "$BACKUP/existing-files.txt"
touch "$BACKUP/new-files.txt"

while IFS= read -r -d '' FILE; do

    RELATIVE="${FILE#"$PKG/laravel/"}"

    backup_file "$FSPBX_DIR/$RELATIVE"

done < <(
    find "$PKG/laravel" -type f -print0
)

backup_file \
    "$FSPBX_DIR/resources/freeswitch_scripts/mobile_app_menu.lua"

backup_file \
    "/usr/local/lib/fspbx-mobile-app/server.py"

backup_file \
    "/etc/systemd/system/fspbx-mobile-app.service"

backup_file \
    "/etc/tmpfiles.d/fspbx-mobile-app.conf"

SOUND_DIR="/usr/share/freeswitch/sounds/en/us/pamlicotech/mobile-app"

for FILE in "$PKG"/freeswitch/sounds/*.wav; do
    backup_file "$SOUND_DIR/$(basename "$FILE")"
done

systemctl is-active fspbx-mobile-app \
    > "$BACKUP/service-active.txt" 2>/dev/null || true

systemctl is-enabled fspbx-mobile-app \
    > "$BACKUP/service-enabled.txt" 2>/dev/null || true

printf '%s\n' "$FSPBX_DIR" \
    > "$BACKUP/fspbx-directory.txt"

echo "Backup created: $BACKUP" >&2

printf '%s\n' "$BACKUP"
