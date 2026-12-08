# NusaPark Real-Time Parking Availability Engine

## Authoritative Slot States
`ParkingAvailabilityService` aggregates real DB rows from `parking_slots`, `parking_areas`, `locations`, `parking_sessions`, and `reservations`:
- `available`: `is_active = 1`, `occupancy_status = 'available'`, area `active`, location `operational`, and zero open `parking_sessions` pointing to the slot.
- `occupied`: vehicle currently occupying slot (or open `parking_sessions`). Cannot be booked.
- `reserved`: locked by an active reservation. Cannot be booked by another user during overlapping windows.
- `maintenance`: temporarily closed for upkeep (`occupancy_status = 'maintenance'`). Excluded from available capacity.
- `disabled`: administratively disabled (`occupancy_status = 'disabled'` or `is_active = 0`). Cannot be booked or entered.

## Expired Hold Recovery
Before computing detailed availability (`ParkingAvailabilityService::getDetailedLocationAvailability`) and via `php artisan reservations:process-lifecycle`:
1. Unpaid holds past `payment_expires_at` transition to `expired`.
2. Confirmed overdue bookings past grace transition to `no_show`.
3. `releaseSlotIfUnused()` reverts `parking_slots.occupancy_status` from `reserved` to `available` **only** if no active `ParkingSession` and no other active-hold `Reservation` still holds that slot.

## Refresh Transport (Honesty & Current Stage)
WebSocket broadcasting infrastructure is not enabled in the current repository. Therefore, NusaPark uses **HTTP Polling API** every `config('reservation.polling_interval_seconds', 15)` seconds (`GET /api/public/parking/locations`, `GET /api/public/parking/locations/{id}/availability`, `GET /api/v1/parking/locations/{id}/availability`, `GET /api/vendor/reservations/poll`), returning `refresh_mode: "polling"` and an explicit `updated_at` timestamp rendered in the UI.
