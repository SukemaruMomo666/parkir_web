# NusaPark Backup & Disaster Recovery Procedure

## 1. Cakupan Backup
1. **Database Utama (MySQL/MariaDB)**: Snapshot konsisten (`--single-transaction --quick --routines --triggers`) via [`scripts/backup-mysql.sh`](file:///c:/laragon/www/parkir_web/scripts/backup-mysql.sh).
2. **File & Gambar**: Folder `storage/app/` (gambar ANPR aktif sebelum purge, dokumen integrasi) dan `public/storage/` (foto lokasi).
3. **Konfigurasi Aman (Disimpan di Vault/Password Manager, BUKAN Git)**: `.env` server, sertifikat TLS kustom (bila ada), Android `nusapark-release.jks` + `key.properties`, serta daftar GPIO/secret konfigurasi IoT `device_config.h`.

## 2. Enkripsi, Checksum & Penyimpanan Terpisah (Offsite)
- Export `BACKUP_ENCRYPTION_PASSPHRASE` pada shell/environment root cron agar `backup-mysql.sh` otomatis mengenkripsi arsip menggunakan **AES-256-CBC PBKDF2** (`*.sql.gz.enc`) dengan hak akses `chmod 600` dan checksum `*.sha256`.
- Konfigurasikan `OFFSITE_SYNC_CMD` (mis. `aws s3 cp` / `rclone copy` ke bucket terpisah di region/provider berbeda) agar salinan selalu tersedia bila disk server utama rusak.
- **Retensi**: Default arsip lokal disimpan `14` hari (`RETENTION_DAYS=14`), arsip mingguan/bulanan mengikuti kebijakan bucket offsite.

## 3. Pengujian Restore Terjadwal (`restore-mysql.sh`)
Backup dianggap valid **hanya setelah diuji restore** di database staging menggunakan [`scripts/restore-mysql.sh`](file:///c:/laragon/www/parkir_web/scripts/restore-mysql.sh):
```bash
export BACKUP_ENCRYPTION_PASSPHRASE="<passphrase-backup>"
DB_DATABASE=nusapark_staging ./scripts/restore-mysql.sh \
  /var/backups/nusapark/mysql/nusapark_prod_YYYYMMDD_HHMMSS.sql.gz.enc \
  --confirm-restore
```
Script akan memverifikasi `.sha256`, mendekripsi stream secara on-the-fly, mengimpor ke database target, lalu memverifikasi jumlah tabel di `information_schema`.
