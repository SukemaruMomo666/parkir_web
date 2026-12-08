#!/usr/bin/env bash
# ==============================================================================
# NusaPark Production Application Rollback Script Template
# Usage:
#   ./scripts/rollback-production.sh <target_git_commit_or_tag>
# Note: For destructive database schema rollbacks, restore verified pre-deploy
# backup via scripts/restore-mysql.sh before restarting traffic.
# ==============================================================================
set -euo pipefail

TARGET_REF="${1:-}"
APP_DIR="${APP_DIR:-/var/www/nusapark}"
PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"
NPM_BIN="${NPM_BIN:-npm}"

if [ -z "${TARGET_REF}" ]; then
  echo "Usage: $0 <target_git_commit_or_tag>" >&2
  exit 1
fi

cd "${APP_DIR}"

echo "[1/5] Enabling maintenance mode..."
${PHP_BIN} artisan down --retry=60 || true

echo "[2/5] Checking out target release ${TARGET_REF}..."
git fetch --all --tags
git checkout "${TARGET_REF}"

echo "[3/5] Reinstalling dependencies & rebuilding frontend bundle for ${TARGET_REF}..."
${COMPOSER_BIN} install --no-dev --optimize-autoloader --no-interaction
${NPM_BIN} ci
${NPM_BIN} run build

echo "[4/5] Rebuilding Laravel caches & restarting queue workers..."
${PHP_BIN} artisan optimize:clear
${PHP_BIN} artisan config:cache
${PHP_BIN} artisan route:cache
${PHP_BIN} artisan view:cache
${PHP_BIN} artisan event:cache
${PHP_BIN} artisan queue:restart || true

echo "[5/5] Bringing application back online..."
${PHP_BIN} artisan up

echo "Rollback to ${TARGET_REF} completed. Run 'php artisan nusapark:readiness-check' and smoke tests."
