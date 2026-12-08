# NusaPark Notification Architecture (Phase 10)

## Overview
NusaPark uses an event-driven, database-backed notification pipeline centered around `system_events`, `notifications`, and `notification_preferences`. All domain modules emit canonical `SystemEvent` records through `App\Services\Notification\EventCenterService`, which dispatches queueable `App\Jobs\ProcessSystemEventJob` jobs processed by `App\Services\Notification\NotificationEngineService`.

## Core Tables
- `system_events`: Immutable domain event journal (`event_uuid`, `event_type`, `source`, `category`, `priority`, `vendor_id`, `location_id`, `iot_device_id`, `related_type`, `related_id`, `dedupe_key`, `payload_json`, `processing_status`, `attempts`, `last_error`, `occurred_at`, `processed_at`).
- `notifications`: User- and portal-scoped inbox (`user_id`, `vendor_id`, `location_id`, `system_event_id`, `portal_scope`, `category`, `priority`, `title`, `message`, `reference_type`, `reference_id`, `dedupe_key`, `action_url`, `is_read`, `delivery_channel`, `delivery_status`, `read_at`, `archived_at`, `metadata_json`).
- `notification_preferences`: Per-user, per-category channel opt-in settings (`in_app_enabled`, `email_enabled`, `push_enabled`, `webhook_enabled`, `muted_until`). Security alerts (`security`) cannot be disabled.

## Multi-Portal & Multi-Tenant Separation
1. **Driver Portal (`/notifications`, API `/api/v1/notifications`)**: Only sees `portal_scope = 'driver'` notifications owned strictly by `user_id = Auth::id()`.
2. **Vendor Portal (`/vendor/notifications`, API `/api/v1/notifications`)**: Only sees `portal_scope = 'vendor'` notifications scoped to `vendor_id = Auth::user()->resolvedVendorId()`.
3. **Super Admin Portal (`/admin/alerts`, API `/api/v1/events`)**: Sees `portal_scope = 'admin'` notifications and national `warning`/`critical` `system_events` with lifecycle triage state persisted in DB metadata.

## Security & Redaction
- `NotificationEngineService::sanitizeMetadata()` recursively replaces keys matching `secret`, `token`, `password`, `signature`, `api_key`, `credential`, `plaintext`, and `qr_token` with `[REDACTED]` before storing in `system_events.payload_json` or `notifications.metadata_json`.
- `NotificationPolicy` and `SystemEventPolicy` enforce strict IDOR & tenant isolation (`403 Forbidden` on unauthorized cross-user or cross-vendor access).
