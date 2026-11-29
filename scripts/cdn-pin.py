#!/usr/bin/env python3
"""Pin CDN assets to exact versions with Subresource Integrity (SRI) hashes.

Reads and rewrites src/config/cdn.json. For each asset it:
  1. resolves the newest version matching the asset's "range" (npm semver
     range, e.g. "3" = newest 3.x.x, "latest") via the jsDelivr API,
  2. downloads the exact file and computes its sha384 SRI hash,
  3. writes version, url and integrity back to cdn.json.

If an asset's version is unchanged but the CDN now serves different bytes for
it, the script refuses to update (that file should never change) and exits 1.

Network failures keep the existing pins and print a warning (exit 0), so
`make up` still works offline. Set CDN_PIN_STRICT=1 to fail instead.

Usage: python3 -I scripts/cdn-pin.py [--check]
  --check  only report what would change, do not write
"""
import base64
import hashlib
import json
import os
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
PINS = ROOT / "src" / "config" / "cdn.json"
API = "https://data.jsdelivr.com/v1/packages/npm/{pkg}/resolved?specifier={range}"
CDN = "https://cdn.jsdelivr.net/npm/{pkg}@{version}/{file}"
STRICT = os.environ.get("CDN_PIN_STRICT") == "1"


def fetch(url):
    # curl instead of urllib: uses the system CA store (pyenv Pythons often have none)
    r = subprocess.run(["curl", "-fsSL", "--max-time", "20", "-A", "cdn-pin", url],
                       capture_output=True)
    if r.returncode != 0:
        raise RuntimeError(f"curl exit {r.returncode} for {url}: {r.stderr.decode().strip()}")
    return r.stdout


def sri(data):
    return "sha384-" + base64.b64encode(hashlib.sha384(data).digest()).decode()


def main():
    check_only = "--check" in sys.argv[1:]
    doc = json.loads(PINS.read_text())
    assets = doc["assets"]
    resolved = {}
    changes, errors = [], []

    for name, a in assets.items():
        key = (a["package"], a["range"])
        try:
            if key not in resolved:
                info = json.loads(fetch(API.format(pkg=a["package"], range=a["range"])))
                if not info.get("version"):
                    raise RuntimeError(f"no version matches range {a['range']!r}")
                resolved[key] = info["version"]
            version = resolved[key]
            url = CDN.format(pkg=a["package"], version=version, file=a["file"])
            integrity = sri(fetch(url))
        except Exception as e:  # network / API errors
            errors.append(f"{name}: {e}")
            continue

        old_v, old_i = a.get("version"), a.get("integrity")
        if version == old_v and old_i and integrity != old_i:
            print(f"ERROR {name}: {a['package']}@{version} hash changed on the CDN "
                  f"({old_i} -> {integrity}). Not updating; investigate before trusting it.",
                  file=sys.stderr)
            sys.exit(1)
        if version != old_v or integrity != old_i:
            changes.append(f"{name}: {a['package']} {old_v or '-'} -> {version}")
            a.update(version=version, url=url, integrity=integrity)

    if errors:
        print("WARNING: could not refresh CDN pins (keeping current ones):", file=sys.stderr)
        for e in errors:
            print(f"  {e}", file=sys.stderr)
        if STRICT:
            sys.exit(1)
    unpinned = [n for n, a in assets.items() if not a.get("integrity")]
    if unpinned:
        print(f"ERROR: never pinned (pages would load without these): {', '.join(unpinned)}",
              file=sys.stderr)
        sys.exit(1)

    if not changes:
        print(("CDN pins kept" if errors else "CDN pins up to date") + ": " + ", ".join(
            f"{a['package']}@{a.get('version')}" for a in assets.values()))
        return
    print("CDN pins " + ("would change" if check_only else "updated") + ":")
    for c in changes:
        print(f"  {c}")
    if not check_only:
        PINS.write_text(json.dumps(doc, indent=4) + "\n")
        print("Test the app, then commit src/config/cdn.json.")


if __name__ == "__main__":
    main()
