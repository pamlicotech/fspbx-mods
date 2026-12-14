#!/usr/bin/env bash
set -Eeuo pipefail
umask 022

PACKAGE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
FSPBX_DIR="${FSPBX_DIR:-/var/www/fspbx}"
FACTORY_SOURCE="$PACKAGE/../../integrations/wallpaper-manager/assets/wallpapers/default-master.png"
FACTORY_IMAGE="resources/wallpaper-manager/factory/default-master.png"
ACTION="${1:---dry-run}"
MODULE="${2:-all}"

case "$ACTION" in
    --apply|--dry-run|--status) ;;
    *) echo "Usage: $0 [--dry-run|--apply|--status] [14ip|clearlyip|wallpaper|firmware|both|all]"; exit 1 ;;
esac

case "$MODULE" in
    14ip|clearlyip) MODS=("$MODULE") ;;
    wallpaper|firmware) MODS=(device-actions "$MODULE") ;;
    both) MODS=(device-actions wallpaper firmware) ;;
    all) MODS=(device-actions 14ip clearlyip wallpaper firmware) ;;
    *) echo "Unknown mod: $MODULE"; exit 1 ;;
esac

cd "$FSPBX_DIR"
if [[ "$(git rev-parse HEAD)" != "$(< "$PACKAGE/base-commit")" ]]; then
    echo "These mod packages require the FS PBX v2.3.7 release checkout."
    exit 1
fi

if [[ "$ACTION" == --apply ]]; then
    if (( EUID != 0 )); then
        echo "Run the installer as root."
        exit 1
    fi
    exec 9>/run/lock/fspbx-mods-237.lock
    flock -n 9 || { echo "Another FS PBX mod install is running."; exit 1; }
fi

PATCHES=()
MIGRATIONS=()
for MOD in "${MODS[@]}"; do
    PATCH="$PACKAGE/patches/$MOD.patch"
    if git apply --reverse --check "$PATCH" >/dev/null 2>&1; then
        echo "$MOD: source already installed"
    elif git apply --check "$PATCH"; then
        echo "$MOD: ready"
        PATCHES+=("$PATCH")
    else
        echo "$MOD: source conflicts with the release patch. Resolve these before installing." >&2
        exit 1
    fi
    while IFS=$'\t' read -r _ _ PATHNAME; do
        if [[ "$PATHNAME" == database/migrations/*.php ]]; then
            MIGRATIONS+=("$PATHNAME")
        fi
    done < <(git apply --numstat "$PATCH")
done

if [[ "$ACTION" == --status ]]; then
    exit 0
fi

test -f vendor/autoload.php || { echo "Complete the FS PBX installation first."; exit 1; }
for dependency in php node npm; do
    command -v "$dependency" >/dev/null || { echo "Missing dependency: $dependency"; exit 1; }
done
node -e 'if (Number(process.versions.node.split(".")[0]) < 20) {
    console.error("Node.js 20 or later is required to build the mod frontend.");
    process.exit(1);
}'

WALLPAPER=false
CLEARLYIP=false
for MOD in "${MODS[@]}"; do
    case "$MOD" in
        wallpaper) WALLPAPER=true ;;
        clearlyip) CLEARLYIP=true ;;
    esac
done

if $WALLPAPER; then
    php -r 'if (!extension_loaded("gd")) { fwrite(STDERR, "PHP GD is required for Wallpaper Manager.\n"); exit(1); }'
    if [[ -L "$FACTORY_IMAGE" ]] || { [[ -e "$FACTORY_IMAGE" ]] && ! cmp -s "$FACTORY_SOURCE" "$FACTORY_IMAGE"; }; then
        echo "Factory wallpaper path already contains a different file: $FACTORY_IMAGE" >&2
        exit 1
    fi
fi

if [[ "$ACTION" == --dry-run ]]; then
    echo "Source and dependency preflight passed. No changes made."
    exit 0
fi

if [[ -t 0 ]]; then
    read -rp "Install the selected mods on $FSPBX_DIR? [y/N] " CONFIRM
    [[ "${CONFIRM,,}" == y ]] || { echo "Installation cancelled."; exit 2; }
fi

WORK="$(mktemp -d)"
APPLIED=()
FACTORY_CREATED=false
ROLLBACK=false

finish() {
    local result=$?
    trap - EXIT
    set +e

    if (( result != 0 )) && $ROLLBACK; then
        local index
        for ((index=${#APPLIED[@]}-1; index>=0; index--)); do
            git apply --reverse "${APPLIED[index]}" ||
                echo "Could not roll back ${APPLIED[index]}; review the source checkout." >&2
        done
        if $FACTORY_CREATED; then
            rm -f -- "$FACTORY_IMAGE"
        fi
        php artisan config:clear
        php artisan route:clear
        php artisan view:clear
        echo "Installation failed. Applied database migrations and provisioning records were preserved." >&2
    fi

    if (( result != 0 )); then
        echo "Installation logs: $WORK" >&2
    else
        rm -rf -- "$WORK"
    fi
    exit "$result"
}
trap finish EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

echo "Installing locked frontend dependencies"
nice -n 10 npm ci --no-audit --no-fund > "$WORK/npm-ci.log" 2>&1 ||
    { tail -35 "$WORK/npm-ci.log"; exit 1; }

ROLLBACK=true
for PATCH in "${PATCHES[@]}"; do
    git apply "$PATCH"
    APPLIED+=("$PATCH")
    while IFS=$'\t' read -r _ _ PATHNAME; do
        if [[ "$PATHNAME" == *.php ]]; then
            php -l "$PATHNAME" >/dev/null
        fi
    done < <(git apply --numstat "$PATCH")
done

if $WALLPAPER; then
    install -d -o www-data -g www-data -m 0755 public/wallpapers
    if [[ ! -e "$FACTORY_IMAGE" ]]; then
        FACTORY_CREATED=true
        install -D -m 0644 "$FACTORY_SOURCE" "$FACTORY_IMAGE"
    fi
fi

echo "Building the mod frontend"
nice -n 10 env NODE_OPTIONS="${NODE_OPTIONS:---max-old-space-size=2048}" \
    npm run build -- --outDir "$WORK/frontend" > "$WORK/npm-build.log" 2>&1 ||
    { tail -45 "$WORK/npm-build.log"; exit 1; }

php artisan config:clear
php artisan route:clear
php artisan view:clear
for MIGRATION in "${MIGRATIONS[@]}"; do
    php artisan migrate --path="$MIGRATION" --force
done
if $CLEARLYIP; then
    php artisan prov:templates:seed --vendor=clearlyip --no-interaction
fi
php artisan route:cache
php build/publish-assets.php "$WORK/frontend"

ROLLBACK=false
php artisan queue:restart || echo "Restart the Laravel queue workers before using the messaging integration." >&2
echo "FS PBX v2.3.7 mod installation complete."
