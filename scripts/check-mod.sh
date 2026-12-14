#!/usr/bin/env bash

set -Eeuo pipefail

MOD_DIR="${1:?Modification directory required}"
FSPBX_DIR="${2:?FSPBX directory required}"

BASE_FILE="$MOD_DIR/manifest/fspbx-base-commit.txt"
VERSION_FILE="$MOD_DIR/manifest/version.txt"
PATCH_FILE="$MOD_DIR/patches/fspbx-core.patch"

if [[ ! -f "$BASE_FILE" ]]; then
    echo "ERROR: Invalid modification package: $MOD_DIR"
    exit 1
fi

EXPECTED_COMMIT="$(cat "$BASE_FILE")"
CURRENT_COMMIT="$(git -C "$FSPBX_DIR" rev-parse HEAD)"
BASELINE_MATCH=false
if [[ "$EXPECTED_COMMIT" == "$CURRENT_COMMIT" ]] ||
    { [[ -f "$MOD_DIR/manifest/additional-base-commits.txt" ]] &&
      grep -Fxq "$CURRENT_COMMIT" "$MOD_DIR/manifest/additional-base-commits.txt"; }; then
    BASELINE_MATCH=true
fi

MOD_VERSION="unknown"

if [[ -f "$VERSION_FILE" ]]; then
    MOD_VERSION="$(cat "$VERSION_FILE")"
fi

echo
echo "================================================"
echo "Package: $(basename "$MOD_DIR")"
echo "Version: $MOD_VERSION"
echo "================================================"

if $BASELINE_MATCH; then
    echo "Compatibility: Exact FSPBX baseline match"
else
    echo "Compatibility: UNVERIFIED FSPBX version"
    echo "Expected: $EXPECTED_COMMIT"
    echo "Current:  $CURRENT_COMMIT"
fi

if [[ -f "$MOD_DIR/manifest/package-type.txt" ]] \
    && [[ "$(cat "$MOD_DIR/manifest/package-type.txt")" == "standalone" ]]; then

    echo "Package type: Standalone integration"
    echo "Core application patch: Not required"

    if $BASELINE_MATCH; then
        echo "STATUS: COMPATIBLE BASELINE"
    else
        echo "STATUS: MANUAL REVIEW REQUIRED"
    fi

    echo "Standalone installation state is verified separately."
    exit 0
fi

if [[ ! -f "$PATCH_FILE" ]]; then
    echo "ERROR: Required application patch missing."
    exit 1
fi

PATCH_STATE="conflict"

if git -C "$FSPBX_DIR" apply --reverse --check \
    "$PATCH_FILE" >/dev/null 2>&1; then

    PATCH_STATE="installed"

elif git -C "$FSPBX_DIR" apply --check \
    "$PATCH_FILE" >/dev/null 2>&1; then

    PATCH_STATE="available"

fi

TOTAL=0
MATCHED=0
MISSING=0
DIFFERENT=0

if [[ -d "$MOD_DIR/source" ]]; then
    while IFS= read -r -d '' file; do

        relative="${file#"$MOD_DIR/source/"}"
        destination="$FSPBX_DIR/$relative"

        TOTAL=$((TOTAL + 1))

        if [[ ! -f "$destination" ]]; then
            MISSING=$((MISSING + 1))
            echo "Missing: $relative"

        elif cmp -s "$file" "$destination"; then
            MATCHED=$((MATCHED + 1))

        else
            DIFFERENT=$((DIFFERENT + 1))
            echo "Different: $relative"
        fi

    done < <(find "$MOD_DIR/source" -type f -print0)
fi

echo
echo "Patch state:        $PATCH_STATE"
echo "Source files:       $TOTAL"
echo "Matching files:     $MATCHED"
echo "Missing files:      $MISSING"
echo "Modified files:     $DIFFERENT"
echo

if [[ "$PATCH_STATE" == "installed" ]] \
    && [[ "$MATCHED" -eq "$TOTAL" ]]; then

    echo "STATUS: APPLICATION SOURCE INSTALLED"

elif [[ "$PATCH_STATE" == "available" ]] \
    && [[ "$MISSING" -eq "$TOTAL" ]] \
    && $BASELINE_MATCH; then

    echo "STATUS: READY FOR INSTALLATION"

else

    echo "STATUS: MANUAL REVIEW REQUIRED"

fi

echo "Note: Database, frontend and service state"
echo "are not verified by this source-code check."
