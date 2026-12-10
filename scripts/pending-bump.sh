#!/bin/bash
# Reports whether a Laravel bump is pending since the last release tag.
#
# Exit 0: src/composer.lock pins a different laravel/framework version than the
#         last release tag on origin/main -> a bump is pending, deploys are allowed.
# Exit 1: same version (or no tag found / unverifiable) -> nothing to release.
#
# Usage: bash scripts/pending-bump.sh
set -u

last_tag=$(git describe --tags --abbrev=0 origin/main 2>/dev/null)

if [ -z "$last_tag" ]; then
    echo "No release tag found on origin/main — cannot verify a bump is pending." >&2
    exit 1
fi

current=$(grep -A2 '"name": "laravel/framework"' src/composer.lock | grep '"version"' | head -1 | sed 's/.*"version": "\([^"]*\)".*/\1/')
tagged=$(git show "$last_tag:src/composer.lock" 2>/dev/null | grep -A2 '"name": "laravel/framework"' | grep '"version"' | head -1 | sed 's/.*"version": "\([^"]*\)".*/\1/')

if [ -z "$current" ] || [ -z "$tagged" ]; then
    echo "Could not read laravel/framework version (current='$current', tagged='$tagged')." >&2
    exit 1
fi

if [ "$current" = "$tagged" ]; then
    echo "laravel/framework is unchanged since $last_tag ($current) — nothing to release." >&2
    exit 1
fi

echo "Pending bump: $tagged -> $current (vs $last_tag)"
exit 0
