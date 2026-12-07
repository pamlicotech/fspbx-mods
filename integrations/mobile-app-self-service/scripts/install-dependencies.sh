#!/usr/bin/env bash

set -Eeuo pipefail

if [[ "$EUID" -ne 0 ]]; then
    echo "Run as root."
    exit 1
fi

PACKAGES=(
    python3
    lua5.2
    lua-socket
    ffmpeg
    sox
)

MISSING=()

for PACKAGE in "${PACKAGES[@]}"; do

    if dpkg-query -W \
        -f='${Status}' "$PACKAGE" 2>/dev/null \
        | grep -q '^install ok installed$'; then

        echo "INSTALLED: $PACKAGE"

    else

        echo "MISSING: $PACKAGE"
        MISSING+=("$PACKAGE")

    fi
done

if [[ ${#MISSING[@]} -eq 0 ]]; then
    echo "All required dependencies are installed."
    exit 0
fi

if [[ "${1:-}" != "--apply" ]]; then
    echo "Dependency check complete. No packages installed."
    exit 0
fi

apt-get update

DEBIAN_FRONTEND=noninteractive \
    apt-get install -y --no-install-recommends \
    "${MISSING[@]}"

echo "Dependency installation complete."
