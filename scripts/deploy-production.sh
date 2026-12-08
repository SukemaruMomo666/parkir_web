#!/usr/bin/env bash
# ==============================================================================
# NusaPark Production Deployment Script Template (Linux / VPS / Nginx)
# Guards against accidental unapproved production migrations without backup.
# Usage example:
#   BACKUP_CONFIRMED=true RUN_MIGRATIONS=true ./scripts/deploy-production.sh
# ==============================================================================
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/nusapark}"
PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"
NPM_BIN="${NPM_BIN:-npm}"
BRANCH="${BRANCH:-main}"
RUN_MIGRATIONS="${RUN_MIGRATIONS:-false}"
BACKUP_CONFIRMED="${BACKUP_CONFIRMED:-false}"
HEALTHCHECK_URL="${HEALTHCHECK_URL:-}"

echo "[1/8] Entering application directory: ${APP_DIR}"
cd "${APP_DIR}"

if [ ! -f ".env" ]; then
  echo "ERROR: .env missing in ${APP_DIR}. Aborting deployment." >&2
  exit 1
fi

if [ "${RUN_MIGRATIONS}" = "true" ] && [ "${BACKUP_CONFIRMED}" != "true" ]; then
  echo "ERROR: Refusing to run migrations without BACKUP_CONFIRMED=true." >&2
  exit 1
fi

echo "[2/8] Putting application into maintenance mode..."
${PHP_BIN} artisan down --retry=60 || true

echo "[3/8] Pulling verified release from branch ${BRANCH}..."
git fetch origin "${BRANCH}"
git checkout "${BRANCH}"
git pull origin "${BRANCH}"

echo "[4/8] Installing production Composer & building frontend assets..."
${COMPOSER_BIN} install --no-dev --optimize-autoloader --no-interaction
${NPM_BIN} ci
${NPM_BIN} run build

echo "[5/8] Checking readiness configuration..."
${PHP_BIN} artisan nusapark:readiness-check --strict

if [ "${RUN_MIGRATIONS}" = "true" ]; then
  echo "[6/8] Running approved database migrations (BACKUP_CONFIRMED=true)..."
  ${PHP_BIN} artisan migrate --force
else
  echo "[6/8] Skipping database migrations (set RUN_MIGRATIONS=true BACKUP_CONFIRMED=true when required)."
fi

echo "[7/8] Rebuilding Laravel production caches & storage symlink..."
${PHP_BIN} artisan storage:link || true
${PHP_BIN} artisan config:cache
${PHP_BIN} artisan route:cache
${PHP_BIN} artisan view:cache
${PHP_BIN} artisan event:cache
${PHP_BIN} artisan queue:restart || true

echo "[8/8] Bringing application back online & running smoke check..."
${PHP_BIN} artisan up

if [ -n "${HEALTHCHECK_URL}" ]; then
  curl -fsS --max-time 10 "${HEALTHCHECK_URL}/up" > /dev/null
  echo "Smoke health check passed: ${HEALTHCHECK_URL}/up"
fi

echo "Deployment procedure completed cleanly."
