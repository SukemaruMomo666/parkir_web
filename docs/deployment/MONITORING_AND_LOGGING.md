# Monitoring, Logging & Incident Response (Phase 14)

## Health Check & Telemetry Surfaces
- **Liveness Endpoint**: `GET /up` (configured in `bootstrap/app.php` returning `200 OK` when PHP + Laravel boot cleanly).
- **Application Event Center**: `system_events` table + `GET /api/v1/events` + `/admin/alerts` UI tracking `GATE_ERROR`, `DEVICE_OFFLINE`, `DEVICE_ONLINE`, `PAYMENT_FAILED`, `ANPR_FAILED`, `SECURITY_ALERT`, `AUTH_FAILURE_SPIKE`, and `INTEGRATION_FAILED`.
- **Notification Delivery Polling**: `15s` polling on `/notifications`, `/vendor/notifications`, and `/api/v1/notifications/unread-count` (`refresh_mode: 'polling'`).
- **Audit Trail**: Immutable `audit_logs` + `device_logs` recording manual overrides, plate corrections, device lifecycle mutations, and reservation changes.

## Production Log Configuration & Hygiene
- Set `LOG_CHANNEL=daily`, `LOG_LEVEL=warning`, `LOG_DAILY_DAYS=30` in production `.env`.
- `NotificationEngineService::sanitizeMetadata()` redacts `token`, `secret`, `password`, `signature`, `api_key`, `credential`, `plaintext`, and `qr_token` keys as `[REDACTED]` before persisting events or notifications.

## Scheduled Background Maintenance (`routes/console.php`)
- `reservations:process-lifecycle`: every minute (expires unpaid bookings & marks no-shows)
- `iot:check-offline`: every minute (detects silent ESP32 devices & emits `DEVICE_OFFLINE`)
- `anpr:prune-captures`: daily at `02:30` (cleans old image captures per `ANPR_CAPTURE_RETENTION_DAYS`)
