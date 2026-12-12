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
echo "FSPBX Wallpaper & Firmware Managers"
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
        -type f \
        ! -path 'app/Http/Controllers/ProvisioningController.php' \
        | sort
)

echo "===== VALIDATING APPLICATION FILES ====="

for FILE in "${FILES[@]}"; do
    if [[ "$FILE" == *.php ]]; then
        php -l "$PKG/$FILE"
    fi
done

is_wallpaper_owned() {
    case "$1" in
        app/Http/Controllers/WallpaperManagerController.php|\
        app/Http/Controllers/DeviceWallpaperController.php|\
        app/Http/Controllers/FirmwareManagerController.php|\
        app/Services/Firmware/*|\
        app/Models/Wallpaper/*|\
        app/Services/Wallpaper/*|\
        config/phone-display-profiles.php|\
        config/phone-firmware-sources.php|\
        resources/views/wallpaper-manager/*|\
        routes/firmware-manager.php|\
        routes/wallpaper-manager.php)
            return 0
            ;;
        *)
            return 1
            ;;
    esac
}

echo "===== CHECKING FILE COLLISIONS ====="

for FILE in "${FILES[@]}"; do
    if [[ -e "$FSPBX_DIR/$FILE" || -L "$FSPBX_DIR/$FILE" ]]; then
        if ! cmp -s "$PKG/$FILE" "$FSPBX_DIR/$FILE"; then
            if is_wallpaper_owned "$FILE" &&
                [[ ! -L "$FSPBX_DIR/$FILE" ]] &&
                grep -q "FSPBX_WALLPAPER_MANAGER_V1"                     "$FSPBX_DIR/routes/web.php"
            then
                echo "Wallpaper upgrade: $FILE"
            else
                echo "File collision: $FILE"
                echo "Installation aborted."
                exit 1
            fi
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

echo "===== SOURCE INTEGRATION PREFLIGHT ====="

export FSPBX_DIR

python3 "$PKG/scripts/integrate-wallpaper.py"

echo "===== MENU PREFLIGHT ====="

python3 "$PKG/scripts/install-menu.py"

echo "===== FRONTEND REQUIREMENTS ====="

command -v node
command -v npm

node --version
npm --version

test -d "$FSPBX_DIR/node_modules"
test -s "$FSPBX_DIR/public/storage/vite/manifest.json"

echo "FRONTEND REQUIREMENTS: PASSED"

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
echo "  phone_firmware_releases"
echo "  phone_firmware_defaults"
echo "  phone_firmware_overrides"

echo
echo "Wallpaper and firmware provisioning will be integrated."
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

export WALLPAPER_BACKUP="$BACKUP"

mkdir -p "$BACKUP/frontend"

cp -a "$FSPBX_DIR/public/storage/vite/manifest.json" \
    "$BACKUP/frontend/manifest.json"

for FILE in \
    app/Providers/AppServiceProvider.php \
    app/Http/Controllers/ProvisioningController.php \
    resources/js/Pages/components/forms/UpdateDeviceForm.vue
do
    cp --parents -a "$FILE" "$BACKUP/"
done

cp -a "$ROUTE_FILE" "$BACKUP/web.php"

touch "$BACKUP/created-files.txt"

backup_file() {
    local FILE="$1"

    if [[ -e "$FSPBX_DIR/$FILE" ]]; then
        mkdir -p "$BACKUP/$(dirname "$FILE")"
        cp -a "$FSPBX_DIR/$FILE" "$BACKUP/$FILE"
    else
        echo "$FILE" >> "$BACKUP/created-files.txt"
    fi
}

while IFS= read -r FILE; do
    backup_file "$FILE"
done < <(
    cd "$PKG"
    find resources/js -type f \
        ! -path '*/forms/UpdateDeviceForm.vue'
)

backup_file "resources/wallpaper-manager/factory/default-master.png"
backup_file "resources/wallpaper-manager/factory/default.json"

rollback() {
    local RESULT="$1"

    trap - ERR INT TERM
    set +e

    echo "Installation failed. Restoring application files."

    cp -a "$BACKUP/web.php" "$ROUTE_FILE"

    for DIRECTORY in app resources config database routes; do
        if [[ -d "$BACKUP/$DIRECTORY" ]]; then
            cp -a "$BACKUP/$DIRECTORY/." "$FSPBX_DIR/$DIRECTORY/"
        fi
    done

    if [[ -f "$BACKUP/frontend/manifest.json" ]]; then
        cp -a "$BACKUP/frontend/manifest.json" \
            "$FSPBX_DIR/public/storage/vite/manifest.json"
    fi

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

    elif ! cmp -s "$PKG/$FILE" "$FSPBX_DIR/$FILE"; then

        if ! is_wallpaper_owned "$FILE"; then
            echo "Unsafe upgrade rejected: $FILE"
            false
        fi

        backup_file "$FILE"

        install -o root -g root -m 0644 \
            "$PKG/$FILE" "$FSPBX_DIR/$FILE.wallpaper-new"

        mv -f "$FSPBX_DIR/$FILE.wallpaper-new" \
            "$FSPBX_DIR/$FILE"

        echo "Upgraded: $FILE"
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

echo "===== INTEGRATING WALLPAPER SOURCE ====="

python3 "$PKG/scripts/integrate-wallpaper.py" --apply

echo "===== INSTALLING MENU ====="

python3 "$PKG/scripts/install-menu.py" --apply

echo "===== CLEARING APPLICATION CACHES ====="

php artisan config:clear
php artisan route:clear
php artisan view:clear

echo "===== VERIFYING ROUTES ====="

php artisan route:list --path=wallpaper-manager
php artisan route:list --name=firmware-manager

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

echo "===== INSTALLING FRONTEND SOURCE ====="

while IFS= read -r FILE; do
    install -D -o root -g root -m 0644 \
        "$PKG/$FILE" "$FSPBX_DIR/$FILE"
done < <(
    cd "$PKG"
    find resources/js -type f \
        ! -path '*/forms/UpdateDeviceForm.vue'
)

echo "===== COMPILING FRONTEND ====="

BUILD_DIR=$(mktemp -d /tmp/fspbx-wallpaper-build-XXXXXX)

echo "Build directory: $BUILD_DIR"

cd "$FSPBX_DIR"

nice -n 10 env \
    NODE_OPTIONS="--max-old-space-size=2048" \
    npm run build -- --outDir "$BUILD_DIR" \
    > "$BACKUP/frontend-build.log" 2>&1

test -s "$BUILD_DIR/manifest.json"

echo "FRONTEND BUILD: PASSED"

echo "===== DEPLOYING FRONTEND ====="

WALLPAPER_INSTALL_LOCK_HELD=1 \
    bash "$PKG/scripts/deploy-native-ui.sh" "$BUILD_DIR"

echo "FRONTEND DEPLOYMENT: PASSED"

rm -rf -- "$BUILD_DIR"

trap - ERR INT TERM

echo
echo "=========================================="
echo "WALLPAPER & FIRMWARE MANAGERS INSTALLATION COMPLETE"
echo "=========================================="
echo "Backup: $BACKUP"
echo "Application path: /wallpaper-manager"
echo "Firmware Manager: /firmware-manager"
echo "Automatic wallpaper provisioning: Integrated"
echo "FreeSWITCH was not restarted."
