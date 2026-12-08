# NusaPark Real-Time Event Center (Phase 10)

## Event Flow
```
Domain Service (Session / Payment / Reservation / Gate / IoT / ANPR)
  └─> EventCenterService::recordAndDispatch(...)
        ├─> Validates & sanitizes payload ([REDACTED] on sensitive keys)
        ├─> Persists SystemEvent (processing_status = pending)
        └─> Dispatches ProcessSystemEventJob (tries = 3, ShouldQueue)
              └─> NotificationEngineService::dispatchForEvent($event)
                    ├─> Resolves driver / vendor staff / super admin recipients
                    ├─> Checks NotificationPreferenceService & cooldown dedupe
                    ├─> Inserts Notification rows (delivery_channel = in_app)
                    └─> Marks SystemEvent = processed (or failed + last_error)
```

## Supported Event Types
- **Parking Sessions**: `VEHICLE_ENTERED`, `TICKET_ISSUED`, `EXIT_AUTHORIZED`, `VEHICLE_EXITED`
- **Payments & Settlement**: `PAYMENT_COMPLETED`, `PAYMENT_FAILED`
- **Reservations**: `RESERVATION_CREATED`, `RESERVATION_CONFIRMED`, `RESERVATION_REMINDER`, `RESERVATION_CANCELLED`, `RESERVATION_EXPIRED`
- **Gates & IoT Hardware**: `GATE_OPENED`, `GATE_ERROR`, `DEVICE_OFFLINE`, `DEVICE_ONLINE`, `ANPR_FAILED`, `DEVICE_MAINTENANCE`
- **Security & Operations**: `VENDOR_CREATED`, `SECURITY_ALERT`, `AUTH_FAILURE_SPIKE`, `INTEGRATION_FAILED`, `SYSTEM_ALERT`

## Offline Hardware Monitor
`php artisan iot:check-offline` inspects active `IoTDevice` heartbeats against `config('iot.heartbeat_timeout_seconds')` (via `EventCenterService::detectOfflineDevicesAndEmit()`), transitions stale online devices to offline, and emits `DEVICE_OFFLINE` events deduplicated per device within cooldown window. When telemetry or heartbeat returns, `IoTCommunicationService` emits `DEVICE_ONLINE`.

## Failed Event Recovery
Failed `SystemEvent` records capture `attempts` and `last_error` and can be re-queued/re-processed deterministically via `EventCenterService::retryFailedEvent(SystemEvent $event)`.
