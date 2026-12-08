# NusaPark Database Production Deployment Guide

## 1. Arsitektur & Isolasi Jaringan Database
- Gunakan **MySQL 8.0+** atau **MariaDB 10.6+** dengan storage engine **InnoDB**.
- **Jangan pernah membuka port `3306` ke internet publik**. Bind ke `127.0.0.1` atau IP privat VPC yang hanya mengizinkan node aplikasi NusaPark.
- Gunakan user database terpisah dengan prinsip **least privilege**:
  - `nusapark_app`: hanya `SELECT, INSERT, UPDATE, DELETE` saat operasional normal (atau `ALTER, CREATE, INDEX` terbatas pada window deploy).
  - `nusapark_backup`: hanya `SELECT, LOCK TABLES, SHOW VIEW, TRIGGER` untuk `mysqldump`.

## 2. Validasi Skema & Query
- Seluruh migrasi di `database/migrations/` telah diuji rollback dan remigrate secara bersih pada `DatabaseSchemaAndRelationsTest` (`PHPUnit`).
- Seluruh tabel multi-tenant memiliki `vendor_id` foreign key dan index pencarian utama (`session_code`, `plate_number`, `payment_reference`, `idempotency_key`, `command_uuid`).
- Paging endpoint memakai `paginate($perPage)` yang dibatasi (max 50–100 baris) agar tidak terjadi query unbounded scan di tabel transaksi/log besar.

## 3. Prosedur Wajib Sebelum Migrasi Production
1. **Backup terenkripsi terlebih dahulu** via [`scripts/backup-mysql.sh`](file:///c:/laragon/www/parkir_web/scripts/backup-mysql.sh).
2. **Uji migrasi dan uji restore** pada database **Staging** menggunakan [`scripts/restore-mysql.sh`](file:///c:/laragon/www/parkir_web/scripts/restore-mysql.sh).
3. Tinjau perubahan DDL dengan `php artisan migrate --pretend` sebelum eksekusi.
4. Pastikan persetujuan deploy terpenuhi, lalu jalankan deploy dengan `BACKUP_CONFIRMED=true RUN_MIGRATIONS=true`.
5. Jangan pernah menjalankan `migrate:fresh` atau `db:wipe` pada environment staging berdata atau production.
