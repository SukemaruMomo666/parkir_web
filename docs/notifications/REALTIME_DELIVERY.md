# Real-Time Delivery Mechanism (Phase 10)

## Current Active Transport: HTTP Polling
As of Phase 10, real-time notification badge and feed updates across NusaPark web and API clients use **HTTP Polling**:
- **Transport**: REST JSON over HTTPS (`GET /api/notifications/unread-count`, `GET /api/vendor/notifications/unread-count`, `GET /api/v1/notifications/unread-count`, `GET /api/v1/notifications`).
- **Response Metadata**: API responses explicitly advertise `refresh_mode: "polling"` and `polling_interval_seconds: 15` (configurable via `NOTIFICATIONS_POLLING_INTERVAL` in `.env`).
- **Why Polling Currently**: No WebSocket broker (`laravel/reverb`, `pusher/pusher-php-server`, or `laravel-echo`) is installed in `composer.json` or `package.json`, making 15-second HTTP polling reliable on shared hosting, Laragon dev environments, and standard NGINX+PHP-FPM stacks without requiring a dedicated long-lived WebSocket daemon.

## Queue & Asynchronous Processing
- Heavy notification fan-out runs asynchronously on Laravel Queues via `App\Jobs\ProcessSystemEventJob` (`ShouldQueue`, `$tries = 3`).
- In local/test environments `QUEUE_CONNECTION=sync` executes immediately; in production `QUEUE_CONNECTION=database` (or Redis) should run behind Supervisor (`php artisan queue:work`).

## Future Upgrade Blueprint (Optional WebSocket Push)
When low-latency push (<1s) is required for gate control rooms or mobile push gateways:
1. Install `laravel/reverb` and `laravel-echo` and authorize private channels (`private-driver.{userId}`, `private-vendor.{vendorId}`, `private-admin.alerts`) in `routes/channels.php`.
2. Broadcast `NotificationCreated` events from `NotificationEngineService::dispatchForEvent()` while preserving the HTTP polling endpoints as fallback.
3. Add FCM / APNs channel drivers behind `NotificationPreference::push_enabled`.
