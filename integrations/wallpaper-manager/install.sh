#!/usr/bin/env bash

set -Eeuo pipefail

PKG="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
FSPBX_DIR="${FSPBX_DIR:-/var/www/fspbx}"
APPLY=false

case "${1:---dry-run}" in
    --apply) APPLY=true ;;
    --dry-run) APPLY=false ;;
    *) echo "Usage: $0 [--dry-run|--apply]"; exit 1 ;;
esac

echo "=========================================="
echo "FSPBX Wallpaper Manager"
echo "Pamlico Tech Solutions"
echo "Version: $(cat "$PKG/VERSION")"
echo "=========================================="

if [[ "$EUID" -ne 0 ]]; then
    echo "Run as root."
    exit 1
fi

cd "$FSPBX_DIR"

EXPECTED="$(cat "$PKG/manifest/fspbx-base-commit.txt")"
CURRENT="$(git rev-parse HEAD)"

if [[ "$EXPECTED" != "$CURRENT" ]]; then
    echo "Unsupported FSPBX version."
    echo "Expected: $EXPECTED"
    echo "Current:  $CURRENT"
    exit 1
fi

echo "FSPBX VERSION: PASSED"

php -r '
if (!extension_loaded("gd")) {
    fwrite(STDERR, "PHP GD missing.\n");
    exit(1);
}
echo "PHP GD: PASSED\n";
'

mapfile -t FILES < <(
    cd "$PKG"
    find app config database/migrations resources/views routes \
        -type f | sort
)

echo "===== VALIDATING APPLICATION FILES ====="

for FILE in "${FILES[@]}"; do
    if [[ "$FILE" == *.php ]]; then
        php -l "$PKG/$FILE"
    fi
done

echo "===== CHECKING FILE COLLISIONS ====="

for FILE in "${FILES[@]}"; do
    if [[ -e "$FSPBX_DIR/$FILE" || -L "$FSPBX_DIR/$FILE" ]]; then
        if ! cmp -s "$PKG/$FILE" "$FSPBX_DIR/$FILE"; then
            echo "File collision: $FILE"
            echo "Installation aborted."
            exit 1
        fi
    fi
done

echo "FILE COLLISION CHECK: PASSED"

ROUTE_FILE="$FSPBX_DIR/routes/web.php"

if [[ ! -f "$ROUTE_FILE" ]]; then
    echo "FSPBX web routes not found."
    exit 1
fi

MARKER="FSPBX_WALLPAPER_MANAGER_V1"

if ! grep -q "$MARKER" "$ROUTE_FILE"; then
    if grep -qE '^[[:space:]]*\?>' "$ROUTE_FILE"; then
        echo "Unexpected PHP closing tag in web routes."
        exit 1
    fi
fi

echo "ROUTE CHECK: PASSED"

echo "===== APPLICATION FILES ====="

printf '%s\n' "${FILES[@]}"

echo
echo "Public image directory:"
echo "$FSPBX_DIR/public/wallpapers"

echo
echo "Database tables:"
echo "  wallpaper_libraries"
echo "  wallpaper_variants"
echo "  wallpaper_display_profiles"

echo
echo "Telephone provisioning will not be modified."
echo "FreeSWITCH will not be restarted."

if [[ "$APPLY" != true ]]; then
    echo
    echo "DRY RUN COMPLETE"
    echo "No installation changes were made."
    exit 0
fi

exec 9>/run/lock/fspbx-wallpaper-install.lock
flock -n 9 || {
    echo "Another installation is running."
    exit 1
}

read -rp "Proceed with installation? [y/N]: " CONFIRM

if [[ "${CONFIRM,,}" != "y" ]]; then
    echo "Installation cancelled."
    exit 0
fi

BACKUP="/var/backups/fspbx-wallpaper/$(date +%Y%m%d-%H%M%S)-$$"

mkdir -p "$BACKUP"
chmod 0700 "$BACKUP"

cp -a "$ROUTE_FILE" "$BACKUP/web.php"

touch "$BACKUP/created-files.txt"

rollback() {
    local RESULT="$1"

    trap - ERR INT TERM
    set +e

    echo "Installation failed. Restoring application files."

    cp -a "$BACKUP/web.php" "$ROUTE_FILE"

    while IFS= read -r FILE; do
        [[ -n "$FILE" ]] && rm -f -- "$FSPBX_DIR/$FILE"
    done < "$BACKUP/created-files.txt"

    cd "$FSPBX_DIR"

    php artisan route:clear
    php artisan view:clear

    echo "Backup: $BACKUP"
    echo "Database tables and uploaded images are preserved."

    exit "$RESULT"
}

trap 'rollback $?' ERR
trap 'rollback 130' INT
trap 'rollback 143' TERM

echo "===== DEPLOYING APPLICATION ====="

for FILE in "${FILES[@]}"; do
    if [[ ! -e "$FSPBX_DIR/$FILE" ]]; then
        echo "$FILE" >> "$BACKUP/created-files.txt"

        install -D \
            -o root -g root -m 0644 \
            "$PKG/$FILE" "$FSPBX_DIR/$FILE"
    fi
done

install -d \
    -o www-data -g www-data -m 0755 \
    "$FSPBX_DIR/public/wallpapers"

if ! grep -q "$MARKER" "$ROUTE_FILE"; then

    cat >> "$ROUTE_FILE" <<'PHP'

// FSPBX_WALLPAPER_MANAGER_V1
require __DIR__ . '/wallpaper-manager.php';
// FSPBX_WALLPAPER_MANAGER_V1_END
PHP

fi

php -l "$ROUTE_FILE"

echo "===== CLEARING APPLICATION CACHES ====="

php artisan config:clear
php artisan route:clear
php artisan view:clear

echo "===== VERIFYING ROUTES ====="

php artisan route:list --path=wallpaper-manager

echo "===== INSTALLING DATABASE TABLES ====="

for MIGRATION in "$PKG"/database/migrations/*.php; do
    php artisan migrate \
        --path="database/migrations/$(basename "$MIGRATION")" \
        --force
done

echo "===== INSTALLING FACTORY WALLPAPER ====="

FACTORY="$FSPBX_DIR/resources/wallpaper-manager/factory"

install -d -o root -g root -m 0755 "$FACTORY"

install -o root -g root -m 0644 \
    "$PKG/assets/wallpapers/default-master.png" \
    "$FACTORY/default-master.png"

install -o root -g root -m 0644 \
    "$PKG/assets/wallpapers/default.json" \
    "$FACTORY/default.json"

sudo -u www-data test -r "$FACTORY/default-master.png"

echo "FACTORY WALLPAPER: INSTALLED"

trap - ERR INT TERM

echo
echo "=========================================="
echo "WALLPAPER MANAGER INSTALLATION COMPLETE"
echo "=========================================="
echo "Backup: $BACKUP"
echo "Application path: /wallpaper-manager"
echo "Automatic telephone provisioning: Not enabled"
echo "FreeSWITCH was not restarted."
