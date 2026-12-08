# Performance & Concurrency Observations (Phase 13)

## Observed Test Execution Profile (SQLite In-Memory / Local PHP 8.4)
- Automated feature test suites (Phases 1–13) run cleanly in-memory with indexed relational lookups across `vendors`, `locations`, `parking_slots`, `parking_sessions`, `reservations`, `payments`, `iot_devices`, `system_events`, and `notifications`.
- Indexes added in Phase 9 & Phase 10 migrations cover hot query paths:
  - `(vendor_id, status, scheduled_start_at)` and `(parking_slot_id, status)` on `reservations`
  - `(vendor_id, occurred_at)` and `(event_type, processing_status)` on `system_events`
  - `(user_id, is_read, created_at)`, `(vendor_id, portal_scope, is_read)`, and `(user_id, dedupe_key, created_at)` on `notifications`
- Queue offloading: Heavy notification fan-out is wrapped in `ProcessSystemEventJob` (`ShouldQueue`, `$tries = 3`) so HTTP responses stay fast once production workers run `QUEUE_CONNECTION=database` or `redis`.

## Items Not Benchmarked in Local Sandbox
- Sustained high-QPS load testing against live MySQL 8.0 / MariaDB under TLS + multi-worker Supervisor queue saturation has **NOT TESTED** in this local Windows SQLite environment and should be executed on staging before public launch.
