#!/usr/bin/env bash
# Production deployment script.
# Called by `make deploy` or GitHub Actions on tag push.
#
# Required environment variables (set in deploy.env or CI secrets):
#   FTP_HOST        — FTP hostname (e.g. hb9vc.ch)
#   FTP_USER        — FTP username
#   FTP_PASSWORD    — FTP password
#   FTP_REMOTE_DIR  — Remote target directory (e.g. /awards.hb9vc.ch)
#   DEPLOY_TOKEN    — Token for the /run-migrate endpoint
#
# src/.env.production must exist locally (gitignored, never committed).
# It is uploaded to the server as .env during deploy.

set -euo pipefail

# ── Load stack versions ───────────────────────────────────────────────────
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(dirname "$SCRIPT_DIR")"
set -a
# shellcheck source=../versions.env
source "$ROOT_DIR/versions.env"
set +a

# SRC_DIR: override source directory (used by make deploy to pass a writable copy)
SRC_DIR="${SRC_DIR:-$ROOT_DIR/src}"

echo "=== HB9VC Awards — Production Deploy ==="
echo "    PHP:  ${PHP_VERSION}"
echo "    Tag:  ${DEPLOY_TAG:-manual}"
echo "    Host: ${FTP_HOST}"
echo "    Src:  ${SRC_DIR}"
echo ""

# ── Step 1: Build production vendor/ ────────────────────────────────────
# Skipped when SKIP_VENDOR_BUILD=1 (make deploy builds vendor before calling this script)
if [ "${SKIP_VENDOR_BUILD:-0}" = "1" ]; then
  echo "--- [1/4] Vendor build skipped (already done) ---"
else
  echo "--- [1/4] Building production vendor/ (composer install --no-dev) ---"
  docker run --rm \
    -v "$SRC_DIR:/app" \
    -w /app \
    "php:${PHP_VERSION}-cli" \
    sh -c "curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer \
           && composer install --no-dev --optimize-autoloader --no-interaction --no-ansi --ignore-platform-reqs"
fi

# ── Step 2: Upload application files ─────────────────────────────────────
echo ""
echo "--- [2/4] Uploading files to FTP (${FTP_HOST}${FTP_REMOTE_DIR}) ---"
lftp -u "${FTP_USER},${FTP_PASSWORD}" "${FTP_HOST}" << LFTP_SCRIPT
set ftp:ssl-allow no
set ssl:verify-certificate no
set net:timeout 60
set net:max-retries 3
set xfer:timeout 120
set ftp:nop-interval 30
mirror --reverse --delete --verbose \
  --exclude-glob .env \
  --exclude-glob .env.production \
  --exclude-glob .git \
  --exclude-glob .gitignore \
  --exclude-glob phpunit.xml \
  --exclude-glob .phpunit.result.cache \
  --exclude-glob versions.env \
  --exclude-glob scripts/ \
  --exclude-glob docker/ \
  --exclude-glob docker-compose.yml \
  --exclude-glob Makefile \
  --exclude-glob README.md \
  --exclude-glob GEMINI.md \
  --exclude-glob CLAUDE.md \
  --exclude-glob node_modules/ \
  --exclude-glob tests/ \
  --exclude storage/app/uploads/diplomas \
  --exclude storage/app/uploads/templates \
  --exclude storage/app/uploads/fonts \
  --exclude storage/app/backups \
  --exclude-glob storage/app/uploads/lotw_cert_* \
  $SRC_DIR/ \
  ${FTP_REMOTE_DIR}/
bye
LFTP_SCRIPT

# ── Step 3: Upload production .env ────────────────────────────────────────
echo ""
echo "--- [3/4] Uploading production .env (from src/.env.production) ---"

# Inject APP_VERSION and APP_BUILD_DATE into a temp copy of .env.production
DEPLOY_ENV_TMP="$(mktemp)"
cp "$SRC_DIR/.env.production" "$DEPLOY_ENV_TMP"
BUILD_DATE="$(date -u +'%d/%m/%Y %H:%M UTC')"
DEPLOY_VERSION="${DEPLOY_TAG#v}"
if [ -z "$DEPLOY_VERSION" ]; then
  DEPLOY_VERSION="${GIT_BRANCH:-unknown}@${GIT_HASH:-unknown}"
fi
# Update or append APP_VERSION
grep -q '^APP_VERSION=' "$DEPLOY_ENV_TMP" \
  && sed -i "s|^APP_VERSION=.*|APP_VERSION=${DEPLOY_VERSION}|" "$DEPLOY_ENV_TMP" \
  || echo "APP_VERSION=${DEPLOY_VERSION}" >> "$DEPLOY_ENV_TMP"
# Update or append APP_BUILD_DATE
grep -q '^APP_BUILD_DATE=' "$DEPLOY_ENV_TMP" \
  && sed -i "s|^APP_BUILD_DATE=.*|APP_BUILD_DATE=\"${BUILD_DATE}\"|" "$DEPLOY_ENV_TMP" \
  || echo "APP_BUILD_DATE=\"${BUILD_DATE}\"" >> "$DEPLOY_ENV_TMP"
echo "    Version: ${DEPLOY_VERSION}  Build date: ${BUILD_DATE}"

lftp -u "${FTP_USER},${FTP_PASSWORD}" "${FTP_HOST}" << LFTP_SCRIPT
set ftp:ssl-allow no
set ssl:verify-certificate no
cd ${FTP_REMOTE_DIR} && put $DEPLOY_ENV_TMP -o .env
bye
LFTP_SCRIPT
rm -f "$DEPLOY_ENV_TMP"

# ── Step 4: Run post-deploy hooks on server ───────────────────────────────
echo ""
echo "--- [4/4] Running post-deploy hooks (migrate + optimize) ---"
sleep 5  # give server a moment to settle after file sync
HTTP_STATUS=$(curl -o /tmp/deploy-response.txt -w "%{http_code}" -s \
  "https://${APP_HOST:-awards.hb9vc.ch}/run-migrate?token=${DEPLOY_TOKEN}")

if [ "$HTTP_STATUS" = "200" ]; then
  echo "Post-deploy hooks completed:"
  cat /tmp/deploy-response.txt
else
  echo "⚠ Post-deploy hook returned HTTP ${HTTP_STATUS} — check manually:"
  cat /tmp/deploy-response.txt
  exit 1
fi

echo ""
echo "✅ Deployment complete: ${DEPLOY_TAG:-manual}"
