# NusaPark Production Rollback Procedure

## 1. Kriteria Aktivasi Rollback
Aktifkan rollback apabila setelah deploy ditemukan salah satu kondisi berikut pada smoke test atau monitoring pasca-rilis:
- Health check `/up` atau endpoint login `/api/v1/auth/login` mengembalikan HTTP `500`.
- Regresi pada alur krusial (ANPR entry, gate command, pembayaran webhook, atau isolasi tenant).
- Kegagalan migrasi atau performa database menurun drastis.

## 2. Langkah Rollback Aplikasi (Cepat)
Gunakan [`scripts/rollback-production.sh`](file:///c:/laragon/www/parkir_web/scripts/rollback-production.sh) menuju tag/commit rilis stabil sebelumnya:
```bash
./scripts/rollback-production.sh <tag_atau_commit_sebelumnya>
```
Script melakukan:
1. `php artisan down --retry=60`
2. `git checkout <target_ref>`
3. `composer install --no-dev --optimize-autoloader` & `npm ci && npm run build`
4. `php artisan optimize:clear` → rebuild `config:cache`, `route:cache`, `view:cache`, `event:cache`, `queue:restart`
5. `php artisan up`

## 3. Langkah Rollback Database (Bila Deploy Menyertakan Migrasi Destruktif/Skema Berubah)
1. **Pastikan aplikasi dalam mode maintenance (`php artisan down`)** dan hentikan worker Supervisor sementara (`supervisorctl stop nusapark-worker:*`).
2. Jika migrasi baru bersifat additive dan kompatibel ke belakang, rollback kode saja umumnya cukup; **jangan** langsung menjalankan `migrate:rollback` jika ada kolom berdata baru tanpa verifikasi.
3. Jika struktur tabel berubah signifikan atau terjadi kerusakan data saat migrasi, pulihkan backup terenkripsi pra-deploy via [`scripts/restore-mysql.sh`](file:///c:/laragon/www/parkir_web/scripts/restore-mysql.sh).
4. Jalankan `php artisan nusapark:readiness-check --strict`, nyalakan Supervisor (`supervisorctl start nusapark-worker:*`), jalankan `php artisan up`, dan uji ulang alur login, dashboard, API device heartbeat, serta webhook.
