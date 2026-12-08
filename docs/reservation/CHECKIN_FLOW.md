# Reservation QR, ANPR & Gate Control Check-In Flow

## Reservation QR Security (`ReservationQrService`)
- Format: `nusapark://reservation/{nonce}.{hmac_signature}`.
- Contains **zero PII** (no driver name, email, or license plate embedded in QR string).
- Scoped strictly separate from active exit tickets (`nusapark://ticket/...`): scanning a reservation QR on exit ticket validation returns `WRONG_QR_TYPE`, and scanning an exit ticket QR on reservation entry returns `WRONG_QR_TYPE`.
- Single-use (`qr_used_at` set upon check-in) and revocable (`qr_cancelled_at` set upon cancellation, expiry, or no-show).

## Entry Check-In Channels
1. **IoT Gate QR Scanner (`POST /api/v1/iot/gates/scan-reservation`)**:
   - Device authenticates via `auth.device` (`X-Device-Id`, `X-Device-Secret`).
   - Backend validates QR signature, location match, payment confirmation (`status = confirmed`), vehicle match, and schedule window (`early_checkin_minutes`, `late_checkin_grace_minutes`).
   - On success: transitions `Reservation` -> `checked_in`, creates linked `ParkingSession` (with prepaid `parking_fee` stored in `discount_amount`), issues active exit `ParkingTicket`, and queues `OPEN_GATE`.
2. **ANPR Automatic Recognition (`GateControlService::handleAnprResult` / `AnprProcessingService::processCapture`)**:
   - After high-confidence plate normalization, backend searches `ReservationService::findConfirmedReservationForPlate()`.
   - Within schedule window -> automatically checks in reservation and opens barrier.
   - Outside schedule window -> obeys location `out_of_schedule_policy`:
     - `operator_review`: gate remains closed (`gate_opened = false`), recognition held for operator.
     - `regular_parking`: falls back to regular walk-in parking session.
     - `deny`: rejects entry cleanly.
3. **Authorized Operator Manual Check-In (`POST /api/v1/reservations/{id}/check-in`)**:
   - Requires `manage_parking_sessions` or `open_gate` for owning vendor; supports `force_override` for out-of-schedule arrivals.

## Exit Settlement Deduction
At exit, `ParkingPricingEngine::calculateFinal()` deducts `session.discount_amount` (populated from prepaid `reservation.parking_fee`) from `calculated_fee`. Additional overstay beyond the prepaid window remains payable before exit authorization. When exit completes, the linked reservation transitions `checked_in` -> `completed`.
