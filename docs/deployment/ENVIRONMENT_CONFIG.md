# Production Environment Configuration (Phase 14)

Use [`.env.production.example`](file:///c:/laragon/www/parkir_web/.env.production.example) as the canonical starting template when provisioning staging or production hosts.

## Critical Security Flags
- `APP_ENV=production`
- `APP_DEBUG=false` (never `true` in production)
- `APP_KEY` generated uniquely per environment (`php artisan key:generate`)
- `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`
- `TRUSTED_PROXIES`: Set to exact load balancer / reverse proxy IP (e.g. `127.0.0.1` or subnet), parsed inside `bootstrap/app.php`.
- `CORS_ALLOWED_ORIGINS`: Explicit origin allowlist consumed by `config/cors.php` (never `*` with credentials enabled).

## Domain Signing Keys & Secret Hygiene
- Generate unique 64-char hex keys for `PARKING_QR_SIGNING_KEY`, `RESERVATION_QR_SIGNING_KEY`, and `PAYMENT_WEBHOOK_SECRET`.
- Never commit real `.env` or `.env.production` files (both are gitignored in `.gitignore`).
- Device credentials (`iot_device_credentials`) are stored salted-hashed in DB and displayed plaintext only at registration/rotation time.
