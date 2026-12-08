# NusaPark Notification Routing & Preferences Rules (Phase 10)

## Categories (`App\Enums\NotificationCategory`)
- `parking`: Entry, exit authorization, and exit completions
- `reservation`: Booking creation, confirmation, expiration, cancellation
- `payment`: Settlement confirmations and webhook failure notices
- `gate`: Manual overrides and hardware gate faults
- `anpr`: Plate recognition failures or low-confidence manual review prompts
- `iot`: Device offline / recovery alerts
- `security`: Mandatory security & integrity alerts (cannot be opted out)
- `system`: Operational maintenance and platform alerts

## Priority Levels (`App\Enums\NotificationPriority`)
- `critical`: Hardware faults (`GATE_ERROR`), critical offline loops, security alerts
- `warning`: `PAYMENT_FAILED`, `DEVICE_OFFLINE`, `ANPR_FAILED`, expired reservations
- `info`: Routine session transitions (`VEHICLE_ENTERED`, `EXIT_AUTHORIZED`, `VEHICLE_EXITED`), payments, confirmations

## Deduplication & Anti-Spam
Before inserting a notification, `NotificationEngineService` computes a `(user_id, dedupe_key)` signature and checks if an identical record already exists within `config('notifications.dedupe_cooldown_seconds')` (default: `300` seconds). Duplicate emissions inside the cooldown window are suppressed without raising errors.

## User Preferences
Managed via `NotificationPreferenceService` and `PUT /api/v1/notifications/preferences`. Non-security categories support disabling `in_app_enabled`, `email_enabled`, `push_enabled`, `webhook_enabled`, or setting `muted_until`. Attempting to mute or disable `security` throws a validation error / preserves `in_app_enabled = true`.
