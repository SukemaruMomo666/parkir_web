# NusaPark Security Hardening Checklist (Phase 14)

## Kontrol Teknis yang Diterapkan & Diverifikasi
| Area | Implementasi Aktual | File / Lokasi |
|---|---|---|
| **HTTP Security Headers** | `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, serta `HSTS` saat `APP_ENV=production` & HTTPS | [SecurityHeaders.php](file:///c:/laragon/www/parkir_web/app/Http/Middleware/SecurityHeaders.php), [deploy/nginx/nusapark.conf](file:///c:/laragon/www/parkir_web/deploy/nginx/nusapark.conf) |
| **HTTPS & Document Root** | Nginx memaksa HTTP `301` → HTTPS (`TLSv1.2`/`TLSv1.3`), root ke `/public`, dotfiles & folder internal diblokir `404` | [deploy/nginx/nusapark.conf](file:///c:/laragon/www/parkir_web/deploy/nginx/nusapark.conf) |
| **CORS & Trusted Proxies** | Daftar origin eksplisit (`CORS_ALLOWED_ORIGINS`), proxy terpercaya via `TRUSTED_PROXIES` | [config/cors.php](file:///c:/laragon/www/parkir_web/config/cors.php), [bootstrap/app.php](file:///c:/laragon/www/parkir_web/bootstrap/app.php) |
| **Secret & Key Protection** | `.env`, `.env.production`, `*.jks`, `*.keystore`, `key.properties`, `google-services.json`, `*.sql.gz*` di-ignore Git; `nusapark:readiness-check` menyembunyikan nilai secret | [.gitignore](file:///c:/laragon/www/parkir_web/.gitignore), [ProductionReadinessCheckCommand.php](file:///c:/laragon/www/parkir_web/app/Console/Commands/ProductionReadinessCheckCommand.php) |
| **Auth, RBAC, Tenancy** | Bearer token di DB ter-hash, `RoleMiddleware`, `RequirePermission`, `ResolveTenantContext`, `VendorScope`, akun `Inactive` ditolak seketika | [AuthenticateApiToken.php](file:///c:/laragon/www/parkir_web/app/Http/Middleware/AuthenticateApiToken.php), [ResolveTenantContext.php](file:///c:/laragon/www/parkir_web/app/Http/Middleware/ResolveTenantContext.php) |
| **Webhook & Device Auth** | Signature HMAC wajib di `PaymentWebhookApiController`; credential IoT di-hash dengan opsi rotate/revoke & larangan kirim di query URL | [PaymentWebhookApiController.php](file:///c:/laragon/www/parkir_web/app/Http/Controllers/Api/V1/PaymentWebhookApiController.php) |
| **Upload, Storage & Retention** | Validasi tipe & batas ukuran file (`photo_upload`, ANPR captures), gambar ANPR dilayani via endpoint API terotorisasi, retensi via `anpr:prune-captures` | [config/parking.php](file:///c:/laragon/www/parkir_web/config/parking.php), [AnprRecognitionApiController.php](file:///c:/laragon/www/parkir_web/app/Http/Controllers/Api/V1/AnprRecognitionApiController.php) |
| **Desktop & Mobile Release** | Desktop prod CSP melarang `localhost`/`http://*`; token di secure store Desktop/Android; Mobile prod mewajibkan HTTPS & release keystore eksternal | [tauri.prod.conf.json](file:///c:/laragon/www/parkir_web/desktop/src-tauri/tauri.prod.conf.json), [build.gradle.kts](file:///c:/laragon/www/parkir_web/mobile/android/app/build.gradle.kts) |

## Checklist Sebelum Go-Live
1. Ganti seluruh password/secret contoh dan isi `APP_KEY` unik per server.
2. Pastikan `APP_DEBUG=false` di environment staging & production.
3. Aktifkan *rate limiting* di Nginx + Laravel dan uji dengan `php artisan nusapark:readiness-check --strict`.
4. Pastikan port `3306` MySQL & port `6379` Redis tidak terbuka di firewall publik (`ufw status`).
