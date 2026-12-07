#!/usr/bin/env bash

set -uo pipefail

PKG="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

while true; do

    echo
    echo "========================================"
    echo "Mobile App Self-Service"
    echo "Pamlico Tech Solutions"
    echo "========================================"
    echo "1) Installation preflight"
    echo "2) Install / Upgrade (pending testing)"
    echo "3) Configuration status"
    echo "4) Installation health check"
    echo "5) Enable integration (preview)"
    echo "6) Disable integration (preview)"
    echo "0) Return to main menu"
    echo

    read -rp "Select an option: " OPTION || exit 0

    case "$OPTION" in
        1)
            bash "$PKG/install.sh" --dry-run
            ;;
        2)
            echo "Deployment requires fresh-server validation."
            ;;
        3)
            bash "$PKG/manage.sh" status
            ;;
        4)
            bash "$PKG/manage.sh" health
            ;;
        5)
            bash "$PKG/manage.sh" enable
            ;;
        6)
            bash "$PKG/manage.sh" disable
            ;;
        0)
            exit 0
            ;;
        *)
            echo "Invalid selection."
            ;;
    esac

done
