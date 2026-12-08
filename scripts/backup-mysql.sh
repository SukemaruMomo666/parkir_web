#!/usr/bin/env bash
# ==============================================================================
# NusaPark Automated Daily MySQL Backup Template (with AES-256 Encryption & SHA-256)
# Export BACKUP_ENCRYPTION_PASSPHRASE and configure .my.cnf before adding to cron.
# ==============================================================================
set -euo pipefail

BACKUP_DIR="${BACKUP_DIR:-/var/backups/nusapark/mysql}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:-nusapark_prod}"
DB_USERNAME="${DB_USERNAME:-nusapark_backup}"
BACKUP_ENCRYPTION_PASSPHRASE="${BACKUP_ENCRYPTION_PASSPHRASE:-}"
OFFSITE_SYNC_CMD="${OFFSITE_SYNC_CMD:-}"

TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
RAW_GZ="${BACKUP_DIR}/${DB_DATABASE}_${TIMESTAMP}.sql.gz"
FINAL_FILE="${RAW_GZ}"

mkdir -p "${BACKUP_DIR}"
chmod 700 "${BACKUP_DIR}"

echo "[NusaPark Backup] Dumping database '${DB_DATABASE}' to ${RAW_GZ}..."
mysqldump \
  --host="${DB_HOST}" \
  --port="${DB_PORT}" \
  --user="${DB_USERNAME}" \
  --single-transaction \
  --quick \
  --routines \
  --triggers \
  "${DB_DATABASE}" | gzip -9 > "${RAW_GZ}"

if [ -n "${BACKUP_ENCRYPTION_PASSPHRASE}" ]; then
  ENC_FILE="${RAW_GZ}.enc"
  echo "[NusaPark Backup] Encrypting archive with AES-256-CBC PBKDF2..."
  openssl enc -aes-256-cbc -salt -pbkdf2 \
    -in "${RAW_GZ}" \
    -out "${ENC_FILE}" \
    -pass env:BACKUP_ENCRYPTION_PASSPHRASE
  rm -f "${RAW_GZ}"
  FINAL_FILE="${ENC_FILE}"
else
  echo "[NusaPark Backup] WARNING: BACKUP_ENCRYPTION_PASSPHRASE is empty; leaving compressed backup unencrypted." >&2
fi

chmod 600 "${FINAL_FILE}"
sha256sum "${FINAL_FILE}" > "${FINAL_FILE}.sha256"
chmod 600 "${FINAL_FILE}.sha256"

if [ -n "${OFFSITE_SYNC_CMD}" ]; then
  echo "[NusaPark Backup] Syncing backup offsite..."
  eval "${OFFSITE_SYNC_CMD}"
fi

echo "[NusaPark Backup] Pruning local backups older than ${RETENTION_DAYS} days..."
find "${BACKUP_DIR}" -type f \( -name "*.sql.gz" -o -name "*.sql.gz.enc" -o -name "*.sha256" \) -mtime +"${RETENTION_DAYS}" -delete

echo "[NusaPark Backup] Done: ${FINAL_FILE}"
