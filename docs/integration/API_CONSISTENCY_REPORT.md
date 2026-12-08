# API Consistency Report (Phase 13)

All REST API V1 routes follow consistent JSON envelopes (`status`, `message`, `data`, `meta`), validation structures (`422` `errors`), and HTTP semantics across Parking, Payment, Reservation, IoT, Notification, and Event Center endpoints.

## Verified Conventions
- **Authentication**:
  - User API clients: `Authorization: Bearer <token>` via `auth.api` middleware (SHA-256 hashed personal access tokens in `api_tokens`).
  - IoT Edge Devices: Header-only `X-Device-Id` + `X-Device-Secret` via `auth.device` middleware; credentials in URL query strings explicitly rejected (`400`).
- **Tenant & Authorization Enforcement**:
  - `BelongsToVendor` global scope combined with `withoutVendorScope()` + explicit `Gate::forUser($actor)->authorize(...)` policy evaluation ensures missing/foreign tenant records return `403 Forbidden` (no tenant enumeration).
- **Polling Metadata**:
  - Live discovery (`/api/v1/parking/locations`, availability endpoints) and notification feeds (`/api/v1/notifications`, `/api/v1/notifications/unread-count`, `/api/v1/events`) return explicit `refresh_mode: "polling"` metadata.
- **Idempotency & Signed Webhooks**:
  - Payment initiation supports `idempotency_key`; payment settlement requires verified HMAC webhook signatures (`X-Webhook-Signature`).
