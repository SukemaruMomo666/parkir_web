# Production Cloud Deployment Architecture (Phase 14)

```
 [Driver Web / Vendor Portal / Admin Portal]      [ESP32-S3 OV5640 / SG90 / ST7789]
                   │                                             │
                   ▼                                             ▼
          HTTPS (TLS 1.2/1.3)                           HTTPS REST API V1
                   │                                  (X-Device-Id / X-Device-Secret)
                   └──────────────────┬──────────────────────────┘
                                      ▼
                     [Nginx Reverse Proxy + Firewall]
                        (Forwards X-Forwarded-For/Proto
                         verified via TRUSTED_PROXIES)
                                      │
                                      ▼
                     [PHP-FPM 8.3/8.4 + Laravel 13]
                     ├── Web Portals & Blade Views
                     ├── REST API V1 + Auth/RBAC/Tenancy
                     └── HTTP Polling Endpoints (15s)
                          │             │
            ┌─────────────┘             └─────────────┐
            ▼                                         ▼
     [MySQL 8.0 / MariaDB]                   [Supervisor + Cron]
     - InnoDB UTF8MB4                        - queue:work (ProcessSystemEventJob)
     - Daily backup-mysql.sh                 - schedule:run (offline & lifecycle)
```

## External Integrations
- **Payment Gateway**: Production adapter behind `PaymentGatewayInterface` with mandatory HMAC-SHA256 webhook verification (`/api/v1/webhooks/payments/{provider}`).
- **OAuth**: Google OAuth via `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET`.
- **Maps**: OpenStreetMap / Leaflet client tiles & geocoding.
