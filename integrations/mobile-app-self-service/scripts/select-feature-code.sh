#!/usr/bin/env bash

set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
FSPBX_DIR="${FSPBX_DIR:-/var/www/fspbx}"

if [[ $# -gt 0 ]]; then
    CODE="$1"
else
    CODE="$(php "$SCRIPT_DIR/get-feature-code.php" "$FSPBX_DIR")"
fi

while true; do

    echo "Checking feature code: $CODE" >&2

    RESULT=0

    php "$SCRIPT_DIR/check-feature-code.php" \
        "$FSPBX_DIR" "$CODE" >&2 || RESULT=$?

    case "$RESULT" in
        0)
            echo "Feature code accepted: $CODE" >&2
            printf '%s\n' "$CODE"
            exit 0
            ;;
        10)
            echo "Feature code is already in use." >&2
            ;;
        11)
            echo "Dialplan requires administrator review." >&2
            ;;
        *)
            echo "Feature code validation failed." >&2
            exit 1
            ;;
    esac

    if [[ ! -t 0 ]]; then
        echo "Non-interactive installation aborted." >&2
        exit 1
    fi

    echo >&2

    read -rp \
        "Enter another feature code or Q to cancel: " \
        CODE

    if [[ "${CODE,,}" == "q" ]]; then
        echo "Installation cancelled." >&2
        exit 1
    fi

    while [[ ! "$CODE" =~ ^\*[0-9]{2,4}$ ]]; do

        echo "Use a star followed by 2 to 4 digits." >&2

        read -rp "Enter another feature code: " CODE

        if [[ "${CODE,,}" == "q" ]]; then
            exit 1
        fi
    done

done
