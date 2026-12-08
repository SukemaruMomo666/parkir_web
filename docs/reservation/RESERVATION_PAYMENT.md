# NusaPark Reservation Payment Integration

## End-to-End Flow (Phase 5 Payment Engine)
1. Driver/operator creates a reservation (`POST /api/v1/reservations`).
2. `ReservationService` calculates `parking_fee + reservation_fee = total_amount` from `ParkingPricingEngine` using an immutable `rate_snapshot_json` and sets `status = awaiting_payment` + `payment_expires_at`.
3. Calling `POST /api/v1/payments` with `reservation_id` (or passing `initiate_payment: true` on reservation creation, or opening `/payment?type=reservation&ref={reservation_code}`) creates a pending `Transaction` (`transaction_type = reservation`) and `Payment` attempt via `PaymentGatewayManager`.
4. **No Client-Side Settlement**: Neither frontend UI nor driver API requests can mark a reservation or payment as `paid`. Only `POST /api/v1/webhooks/payments/{provider}` validated by HMAC-SHA256 signature (`X-NusaPark-Signature`) inside `ParkingPaymentService::handleWebhook()` can settle payment and transition `Reservation` -> `confirmed`.
5. **Failed / Expired Attempts**:
   - Failed payment webhooks mark the `Payment` attempt `failed` and `reservation.payment_status = failed` while preserving retry history (`POST /api/v1/payments` creates a new attempt row).
   - Expired payment webhooks or elapsed `payment_expires_at` transition the reservation to `expired` and restore unused slot capacity.

## Payment Gateway Adapter Mode
When live production credentials are not configured, NusaPark uses `SandboxPaymentGatewayAdapter` (`NUSAPARK_PAYMENT_GATEWAY=sandbox`), explicitly flagged as sandbox (`isSandbox() === true`) and signed with HMAC-SHA256 (`NUSAPARK_SANDBOX_WEBHOOK_SECRET`).

## Example Payment Initiation Request
```json
POST /api/v1/payments
{
  "reservation_id": 12,
  "payment_method_code": "qris",
  "idempotency_key": "rsv-pay-20261208-001"
}
```

## Example Webhook Settlement Payload (`X-NusaPark-Signature: <hmac_sha256>`)
```json
POST /api/v1/webhooks/payments/sandbox
{
  "event_id": "sbx-evt-9001",
  "payment_reference": "PAY-20261208100000-ABC123",
  "external_payment_id": "SBX-1234567890AB",
  "vendor_id": 1,
  "amount": 15000,
  "status": "paid"
}
```
