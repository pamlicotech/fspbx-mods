#!/usr/bin/env bash

set -Eeuo pipefail

VERSION="0.2.3"
REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
FSPBX_DIR="${FSPBX_DIR:-/var/www/fspbx}"

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
CYAN='\033[0;36m'
RESET='\033[0m'

header() {
    printf '\n%b\n' "${CYAN}"
    echo "================================================"
    echo "                 FSPBX MODS"
    echo "          Pamlico Tech Solutions"
    echo "================================================"
    printf '%b' "${RESET}"
    echo "Installer version: $VERSION"
    echo "FSPBX directory:   $FSPBX_DIR"
    echo "Website:           https://pamlicotech.com"
    echo
}

check_environment() {
    if [[ ! -d "$FSPBX_DIR" ]]; then
        echo "ERROR: FSPBX directory not found."
        exit 1
    fi

    if [[ ! -f "$FSPBX_DIR/artisan" ]]; then
        echo "ERROR: Laravel artisan file not found."
        exit 1
    fi

    if ! git -C "$FSPBX_DIR" rev-parse \
        --is-inside-work-tree >/dev/null 2>&1; then
        echo "ERROR: FSPBX Git repository not found."
        exit 1
    fi
}

check_mod() {
    bash "$REPO_DIR/scripts/check-mod.sh" \
        "$REPO_DIR/$1" "$FSPBX_DIR"
}

check_all() {
    while IFS= read -r -d '' manifest; do
        package="$(dirname "$(dirname "$manifest")")"

        bash "$REPO_DIR/scripts/check-mod.sh" \
            "$package" "$FSPBX_DIR"
    done < <(
        find "$REPO_DIR" \
            -name fspbx-base-commit.txt \
            -not -path '*/.git/*' \
            -print0 | sort -z
    )
}

check_compatibility() {
    echo
    echo "FSPBX branch:"
    git -C "$FSPBX_DIR" branch --show-current

    echo
    echo "FSPBX commit:"
    git -C "$FSPBX_DIR" rev-parse HEAD

    echo
    php -v | head -1

    if command -v node >/dev/null 2>&1; then
        echo "Node.js: $(node --version)"
    fi

    if command -v npm >/dev/null 2>&1; then
        echo "NPM: $(npm --version)"
    fi

    echo
    check_all
}

manager_menu() {
    local title="$1" module="$2"
    while true; do
        header

        echo "$title"
        echo "------------------------------------------------"
        echo "1) Install / Upgrade $title"
        echo "2) Dry Run / Validate Installation"
        echo "3) Check Compatibility"
        echo "0) Return to Main Menu"
        echo

        read -rp "Select an option: " choice || return 0

        case "$choice" in
            1)
                FSPBX_DIR="$FSPBX_DIR" bash "$REPO_DIR/integrations/wallpaper-manager/install.sh" --apply "$module" || echo "Installation failed."
                ;;
            2)
                FSPBX_DIR="$FSPBX_DIR" bash "$REPO_DIR/integrations/wallpaper-manager/install.sh" --dry-run "$module" || echo "Validation failed."
                ;;
            3)
                check_mod "integrations/wallpaper-manager" || echo "Compatibility check failed."
                ;;
            0)
                return 0
                ;;
            *)
                echo "Invalid selection."
                ;;
        esac

        echo
        read -rp "Press Enter to continue..." || return 0
    done
}

menu() {
    while true; do
        header

        echo "1) 14IP SMS & MMS Integration"
        echo "2) ClearlyIP Phone Provisioning"
        echo "3) Install All Available Mods"
        echo "4) Check Installed Modifications"
        echo "5) Check FSPBX Compatibility"
        echo "6) Uninstall / Rollback"
        echo "7) Mobile App Self-Service"
        echo "8) Wallpaper Manager"
        echo "9) Firmware Manager"
        echo "0) Exit"
        echo

        read -rp "Select an option: " choice || exit 0

        case "$choice" in
            1)
                check_mod "messaging/14ip"
                echo
                echo "Installation not yet enabled."
                ;;
            2)
                check_mod "provisioning/clearlyip"
                echo
                echo "Installation not yet enabled."
                ;;
            3)
                echo "Automatic installation not yet enabled."
                ;;
            4)
                check_all
                ;;
            5)
                check_compatibility
                ;;
            6)
                echo "Automatic rollback not yet enabled."
                ;;
            7)
                bash "$REPO_DIR/integrations/mobile-app-self-service/menu.sh"
                ;;
            8)
                manager_menu "Wallpaper Manager" wallpaper
                ;;
            9)
                manager_menu "Firmware Manager" firmware
                ;;
            0)
                exit 0
                ;;
            *)
                echo "Invalid selection."
                ;;
        esac

        echo
        read -rp "Press Enter to continue..." || exit 0
    done
}

check_environment

case "${1:-}" in
    --check)
        header
        check_all
        ;;
    --compatibility)
        header
        check_compatibility
        ;;
    "")
        menu
        ;;
    *)
        echo "Usage: $0 [--check|--compatibility]"
        exit 1
        ;;
esac
