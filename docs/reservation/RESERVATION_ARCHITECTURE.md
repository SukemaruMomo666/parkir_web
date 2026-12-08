# NusaPark Reservation System Architecture (Phase 9)

## Overview
Phase 9 builds real database-backed parking reservation management on top of the Phase 2–8 multi-tenant NusaPark architecture (`vendors` -> `locations` -> `parking_areas` -> `parking_slots` -> `parking_sessions` + `transactions` + `payments` + `gate_commands` + `anpr_recognitions`).

## Booking Modes
1. **Specific Slot Reservation (`specific_slot`)**:
   - Locks a specific `parking_slots` row inside `DB::transaction()` via `lockForUpdate()`.
   - Verifies location operational status, area active status, `is_active = true`, `is_reservable = true`, vehicle category compatibility, absence of `maintenance`/`disabled`/`occupied` state, and zero overlapping active-hold reservations in `[scheduled_start_at, scheduled_end_at)`.
2. **Area Capacity Reservation (`area_capacity`)**:
   - Locks the target `parking_areas` row (`lockForUpdate()`) without assigning a fixed bay.
   - Computes usable slots (excluding inactive, non-reservable, maintenance, disabled, and immediate occupied slots) minus overlapping active-hold reservations across that area.

## Lifecycle & States (`App\Enums\ReservationStatus`)
- `pending`, `awaiting_payment`, `pending_payment`: unpaid temporary hold until `payment_expires_at` (`config('reservation.payment_timeout_minutes', 15)`).
- `confirmed`: settled via verified HMAC webhook (`payment_status = paid`) or zero-fee (`waived`). QR check-in token is active.
- `checked_in`: redeemed once on arrival via QR scan, ANPR match, or operator check-in, linked 1-to-1 to a `ParkingSession`.
- `completed`: transitioned automatically when the linked `ParkingSession` exits cleanly (`ParkingSessionService::processExit` or `completeAuthorizedExitBySensor`).
- `expired`: unpaid reservation whose `payment_expires_at` elapsed; unused reserved slot reverts to `available`.
- `cancelled`: cancelled by driver (before `cancellation_cutoff_minutes`) or authorized vendor operator; records actor, timestamp, reason, and `refund_status`/`refund_amount` while keeping full history.
- `no_show`: confirmed reservation past `scheduled_start_at + late_checkin_grace_minutes` without arrival; unused reserved slot reverts to `available`.

## Audit & Concurrency Safety
- Double booking on the same slot or overlapping vehicle booking at the same location is prevented using `DB::transaction()` and pessimistic row locks (`lockForUpdate()`).
- Every creation, expiry, cancellation, check-in, and no-show transition appends to immutable `audit_logs`.
