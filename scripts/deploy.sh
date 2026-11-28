#!/usr/bin/env bash
# Deployment script (production + T1 staging).
# Called by `make deploy` or `make deploy-t1` or GitHub Actions on tag push.
#
# Required environment variables (set in deploy.env / deploy-t1.env or CI secrets):
#   FTP_HOST        — FTP hostname (e.g. hb9vc.ch)
#   FTP_USER        — FTP username
#   FTP_PASSWORD    — FTP password
#   FTP_REMOTE_DIR  — Remote target directory (e.g. /awards.hb9vc.ch)
#   APP_HOST        — Public hostname for post-deploy hooks (e.g. awards.hb9vc.ch)
#   DEPLOY_TOKEN    — Token for the /run-migrate endpoint
#
# The environment-specific .env file is selected via ENV_FILE:
#   ENV_FILE=production  → src/.env.production  (default)
#   ENV_FILE=t1          → src/.env.t1
#
# The selected file is uploaded to the server as .env during deploy.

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

# ENV_FILE: which .env file to deploy (default: production)
ENV_FILE="${ENV_FILE:-production}"
ENV_SOURCE="$SRC_DIR/.env.${ENV_FILE}"

if [ ! -f "$ENV_SOURCE" ]; then
  echo "Error: $ENV_SOURCE not found."
  echo "Copy the example file and fill in the values."
  exit 1
fi

if [ "$ENV_FILE" = "production" ]; then
  ENV_LABEL="Production"
elif [ "$ENV_FILE" = "t1" ]; then
  ENV_LABEL="T1 Staging"
else
  ENV_LABEL="$ENV_FILE"
fi
echo "=== HB9VC Awards — ${ENV_LABEL} Deploy ==="
echo "    PHP:  ${PHP_VERSION}"
echo "    Tag:  ${DEPLOY_TAG:-manual}"
echo "    Host: ${FTP_HOST}"
echo "    Dir:  ${FTP_REMOTE_DIR}"
echo "    App:  ${APP_HOST}"
echo "    Src:  ${SRC_DIR}"
echo "    Env:  .env.${ENV_FILE}"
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

# ── lftp helper ───────────────────────────────────────────────────────────
# `lftp -u user,pass host` misparses passwords containing '?' (the connection
# hangs), so credentials go into a private rc file with the password quoted.
# Usage: lftp_run <<'EOF' ... lftp commands ... EOF
lftp_run() {
  local rc pw
  rc="$(mktemp)"
  chmod 600 "$rc"
  # Escape backslashes and double quotes for lftp's quoted-string syntax
  pw="${FTP_PASSWORD//\\/\\\\}"
  pw="${pw//\"/\\\"}"
  {
    printf 'open -u "%s","%s" %s\n' "$FTP_USER" "$pw" "$FTP_HOST"
    cat
  } > "$rc"
  local status=0
  lftp -f "$rc" || status=$?
  rm -f "$rc"
  return "$status"
}

# ── Step 2: Upload application files ─────────────────────────────────────
echo ""
echo "--- [2/4] Uploading files to FTP (${FTP_HOST}${FTP_REMOTE_DIR}) ---"
lftp_run << LFTP_SCRIPT
set ftp:ssl-allow no
set ssl:verify-certificate no
set net:timeout 60
set net:max-retries 3
set xfer:timeout 120
set ftp:nop-interval 30
mirror --reverse --delete --verbose \
  --exclude-glob .env \
  --exclude-glob .env.production \
  --exclude-glob .env.t1 \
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

# ── Step 3: Upload environment .env ───────────────────────────────────────
echo ""
echo "--- [3/4] Uploading .env.${ENV_FILE} ---"

# Inject APP_VERSION and APP_BUILD_DATE into a temp copy
DEPLOY_ENV_TMP="$(mktemp)"
cp "$ENV_SOURCE" "$DEPLOY_ENV_TMP"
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

lftp_run << LFTP_SCRIPT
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
  "https://${APP_HOST}/run-migrate?token=${DEPLOY_TOKEN}")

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
