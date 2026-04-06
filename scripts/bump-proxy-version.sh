#!/usr/bin/env bash
# Usage: bump-proxy-version.sh [major|minor|patch]
# Reads PROXY_VERSION from versions.env, bumps it, writes it back, echoes new version.

set -euo pipefail

COMPONENT="${1:-patch}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
VERSIONS_FILE="$SCRIPT_DIR/../versions.env"

CURRENT=$(grep '^PROXY_VERSION=' "$VERSIONS_FILE" | cut -d= -f2)
if [ -z "$CURRENT" ]; then
    echo "Error: PROXY_VERSION not found in $VERSIONS_FILE" >&2
    exit 1
fi

IFS='.' read -r MAJOR MINOR PATCH <<< "$CURRENT"

case "$COMPONENT" in
    major) MAJOR=$((MAJOR + 1)); MINOR=0; PATCH=0 ;;
    minor) MINOR=$((MINOR + 1)); PATCH=0 ;;
    patch) PATCH=$((PATCH + 1)) ;;
    *) echo "Usage: $0 [major|minor|patch]" >&2; exit 1 ;;
esac

NEW_VERSION="${MAJOR}.${MINOR}.${PATCH}"

# macOS + Linux compatible sed -i
sed -i.bak "s/^PROXY_VERSION=.*/PROXY_VERSION=${NEW_VERSION}/" "$VERSIONS_FILE"
rm -f "${VERSIONS_FILE}.bak"

echo "$NEW_VERSION"
