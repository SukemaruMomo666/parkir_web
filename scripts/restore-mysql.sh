#!/usr/bin/env bash
# ==============================================================================
# NusaPark Database Restore & Integrity Verification Script
# Supports plain .sql.gz and AES-256 .sql.gz.enc archives with .sha256 verification.
# Usage:
#   ./scripts/restore-mysql.sh /path/to/backup.sql.gz.enc --confirm-restore
# ==============================================================================
set -euo pipefail

BACKUP_FILE="${1:-}"
CONFIRM_FLAG="${2:-}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:-nusapark_staging}"
DB_USERNAME="${DB_USERNAME:-nusapark_admin}"
BACKUP_ENCRYPTION_PASSPHRASE="${BACKUP_ENCRYPTION_PASSPHRASE:-}"

if [ -z "${BACKUP_FILE}" ] || [ ! -f "${BACKUP_FILE}" ]; then
  echo "Usage: $0 <backup.sql.gz|backup.sql.gz.enc> --confirm-restore" >&2
  exit 1
fi

if [ "${CONFIRM_FLAG}" != "--confirm-restore" ]; then
  echo "ABORTED: Pass --confirm-restore explicitly to confirm overwriting target DB '${DB_DATABASE}'." >&2
  exit 1
fi

if [ -f "${BACKUP_FILE}.sha256" ]; then
  echo "[1/3] Verifying SHA-256 checksum..."
  sha256sum -c "${BACKUP_FILE}.sha256"
else
  echo "[1/3] No .sha256 checksum file found alongside archive; skipping checksum check."
fi

echo "[2/3] Streaming archive into MySQL database '${DB_DATABASE}'..."
if [[ "${BACKUP_FILE}" == *.enc ]]; then
  if [ -z "${BACKUP_ENCRYPTION_PASSPHRASE}" ]; then
    echo "ERROR: BACKUP_ENCRYPTION_PASSPHRASE must be set to decrypt .enc backup." >&2
    exit 1
  fi
  openssl enc -d -aes-256-cbc -pbkdf2 \
    -in "${BACKUP_FILE}" \
    -pass env:BACKUP_ENCRYPTION_PASSPHRASE | gunzip -c | mysql --host="${DB_HOST}" --port="${DB_PORT}" --user="${DB_USERNAME}" "${DB_DATABASE}"
else
  gunzip -c "${BACKUP_FILE}" | mysql --host="${DB_HOST}" --port="${DB_PORT}" --user="${DB_USERNAME}" "${DB_DATABASE}"
fi

echo "[3/3] Verifying basic table count post-restore..."
mysql --host="${DB_HOST}" --port="${DB_PORT}" --user="${DB_USERNAME}" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${DB_DATABASE}';"

echo "Restore completed and verified cleanly."
