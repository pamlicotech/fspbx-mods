#!/usr/bin/env bash

set -Eeuo pipefail
umask 077

PKG="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FSPBX_DIR="${FSPBX_DIR:-/var/www/fspbx}"

BUILD="${1:?Staged build directory required}"
MODULE="${2:-wallpaper}"

case "$MODULE" in
    wallpaper|firmware|both) ;;
    *) echo "Unknown module: $MODULE"; exit 1 ;;
esac

LIVE="$(readlink -f "$FSPBX_DIR/public/storage/vite")"

CONTROLLER="app/Http/Controllers/WallpaperManagerController.php"

if [[ "$EUID" -ne 0 ]]; then
    echo "Run as root."
    exit 1
fi

EXPECTED="$(cat "$PKG/manifest/fspbx-base-commit.txt")"
CURRENT="$(git -C "$FSPBX_DIR" rev-parse HEAD)"

if [[ "$EXPECTED" != "$CURRENT" ]]; then
    echo "Unsupported FSPBX version."
    exit 1
fi

if [[ "${WALLPAPER_INSTALL_LOCK_HELD:-0}" == "1" ]]; then
    flock -n 9 || {
        echo "Inherited installer lock unavailable."
        exit 1
    }
else
    exec 9>/run/lock/fspbx-wallpaper-install.lock

    flock -n 9 || {
        echo "Another installation is running."
        exit 1
    }
fi

test -f "$BUILD/manifest.json"
test -f "$LIVE/manifest.json"
if [[ "$MODULE" != firmware ]]; then
    test -f "$FSPBX_DIR/$CONTROLLER"
    php -l "$PKG/$CONTROLLER"
fi

echo "===== VALIDATING MANIFEST ====="

python3 - "$LIVE" "$BUILD" "$MODULE" <<'PY'
import json
import sys
from pathlib import Path

live = Path(sys.argv[1])
build = Path(sys.argv[2])

old = json.loads(
    (live / "manifest.json").read_text()
)

new = json.loads(
    (build / "manifest.json").read_text()
)

required = {
    key for key, value in old.items()
    if value.get("isEntry") or
       value.get("isDynamicEntry") or
       key.startswith("resources/")
}

missing = required - set(new)

if missing:
    raise SystemExit(
        "Missing existing entries: " +
        ", ".join(sorted(missing))
    )

module = sys.argv[3]
pages = {
    "wallpaper": ["WallpaperManager.vue"],
    "firmware": ["FirmwareManager.vue"],
    "both": ["WallpaperManager.vue", "FirmwareManager.vue"],
}

for page in pages[module]:
    if not any(key.endswith("/" + page) for key in new):
        raise SystemExit(f"Missing frontend entry: {page}")

for entry in new.values():
    for name in (
        [entry.get("file")] +
        entry.get("css", []) +
        entry.get("assets", [])
    ):
        if name and not (build / name).is_file():
            raise SystemExit(
                f"Missing staged asset: {name}"
            )

print("MANIFEST VALIDATION: PASSED")
PY

BACKUP="/var/backups/fspbx-wallpaper/native-ui-$(date +%Y%m%d-%H%M%S)-$$"

mkdir -p "$BACKUP"

cp -a "$LIVE/manifest.json" \
    "$BACKUP/manifest.json"

if [[ "$MODULE" != firmware ]]; then
    cp -a "$FSPBX_DIR/$CONTROLLER" \
        "$BACKUP/WallpaperManagerController.php"
fi

echo "Backup: $BACKUP"

rollback() {
    RESULT="$1"

    trap - ERR INT TERM
    set +e

    echo "Deployment failed. Restoring previous version."

    cp -a "$BACKUP/manifest.json" \
        "$LIVE/.manifest-rollback.json"

    mv -f "$LIVE/.manifest-rollback.json" \
        "$LIVE/manifest.json"

    if [[ "$MODULE" != firmware ]]; then
        cp -a "$BACKUP/WallpaperManagerController.php" \
            "$FSPBX_DIR/$CONTROLLER.rollback"

        mv -f "$FSPBX_DIR/$CONTROLLER.rollback" \
            "$FSPBX_DIR/$CONTROLLER"
    fi

    cd "$FSPBX_DIR"

    php artisan view:clear

    echo "Previous controller and manifest restored."
    echo "Backup retained: $BACKUP"

    exit "$RESULT"
}

trap 'rollback $?' ERR
trap 'rollback 130' INT
trap 'rollback 143' TERM

echo "===== DEPLOYING FRONTEND ASSETS ====="

python3 - "$BUILD" "$LIVE" <<'PY'
import sys
import shutil
import os
import filecmp
from pathlib import Path

build = Path(sys.argv[1])
live = Path(sys.argv[2])

owner = live.stat()

for source in (build / "assets").rglob("*"):

    if not source.is_file():
        continue

    target = live / source.relative_to(build)

    if target.exists():
        if not filecmp.cmp(
            source, target, shallow=False
        ):
            raise SystemExit(
                f"Asset collision: {target}"
            )

        continue

    target.parent.mkdir(
        parents=True, exist_ok=True
    )

    temporary = target.with_name(
        target.name + ".new"
    )

    shutil.copyfile(source, temporary)

    os.chown(
        temporary,
        owner.st_uid,
        owner.st_gid
    )

    os.chmod(temporary, 0o644)

    os.replace(temporary, target)

print("FRONTEND ASSETS: DEPLOYED")
print("Existing assets preserved.")
PY

echo "===== ACTIVATING MANIFEST ====="

install \
    -o www-data \
    -g www-data \
    -m 0644 \
    "$BUILD/manifest.json" \
    "$LIVE/.manifest-new.json"

mv -f "$LIVE/.manifest-new.json" \
    "$LIVE/manifest.json"

if [[ "$MODULE" != firmware ]]; then
    echo "===== DEPLOYING CONTROLLER ====="

    install -m 0644 \
        "$PKG/$CONTROLLER" \
        "$FSPBX_DIR/$CONTROLLER.new"

    php -l "$FSPBX_DIR/$CONTROLLER.new"

    mv -f "$FSPBX_DIR/$CONTROLLER.new" \
        "$FSPBX_DIR/$CONTROLLER"
fi

cd "$FSPBX_DIR"

php artisan view:clear

if [[ "$MODULE" != firmware ]]; then
    php artisan route:list --path=wallpaper-manager
fi

sudo -u www-data test -r "$LIVE/manifest.json"

trap - ERR INT TERM

echo
echo "=========================================="
echo "NATIVE UI DEPLOYED"
echo "=========================================="
echo "Backup: $BACKUP"
if [[ "$MODULE" != firmware ]]; then
    echo "Native interface: /wallpaper-manager?native=1"
    echo "Legacy interface: /wallpaper-manager"
fi
echo "Database unchanged."
echo "Telephone provisioning unchanged."
echo "FreeSWITCH was not restarted."
