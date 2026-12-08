# NusaPark Reservation & Availability API V1 Reference

All authenticated user endpoints require `Authorization: Bearer <token>` and `X-Tenant-Id` (or user tenant scope). Cross-vendor and cross-driver access returns `403 Forbidden`.

## 1. Search Operational Locations
`GET /api/v1/parking/locations?q=Mall&city=Jakarta&vehicle_category=car&available_only=1&lat=-6.23&lng=106.82&sort=nearest`

Response (`200 OK`):
```json
{
  "status": "success",
  "data": [
    {
      "id": 1,
      "code": "MXY-JKT",
      "name": "Mall XYZ",
      "address": "Jl. Sudirman No. 10",
      "city": "Jakarta Selatan",
      "distance_km": 0.56,
      "is_open_now": true,
      "operating_hours": "24 Hours",
      "facilities": ["ANPR Gate", "Reservation", "24 Hours"],
      "starting_rate": 5000,
      "formatted_starting_rate": "Rp 5.000",
      "available_slots": 12
    }
  ],
  "meta": {
    "current_page": 1,
    "total": 1,
    "refresh_mode": "polling",
    "polling_interval_seconds": 15,
    "updated_at": "2026-12-08T07:00:00+00:00"
  }
}
```

## 2. Location Detailed Availability (All 5 Slot States)
`GET /api/v1/parking/locations/{id}/availability?start_at=2026-12-09T10:00:00+07:00&end_at=2026-12-09T12:00:00+07:00`

Response (`200 OK`):
```json
{
  "status": "success",
  "data": {
    "location_id": 1,
    "supports_reservation": true,
    "summary": {
      "managed_slots": 10,
      "available_slots": 7,
      "occupied_slots": 1,
      "reserved_slots": 1,
      "maintenance_slots": 1,
      "disabled_slots": 0,
      "window_bookable_slots": 7
    },
    "refresh_mode": "polling",
    "polling_interval_seconds": 15
  }
}
```

## 3. Location Active Rates
`GET /api/v1/parking/locations/{id}/rates`

## 4. Create Reservation
`POST /api/v1/reservations`
```json
{
  "location_id": 1,
  "parking_area_id": 2,
  "parking_slot_id": 5,
  "vehicle_id": 3,
  "scheduled_start_at": "2026-12-09T10:00:00+07:00",
  "scheduled_end_at": "2026-12-09T12:00:00+07:00",
  "idempotency_key": "book-slot5-001"
}
```

## 5. List / Show Reservations
- `GET /api/v1/reservations?status=confirmed&date=2026-12-09`
- `GET /api/v1/reservations/{id}`

## 6. Reservation QR Ticket
`GET /api/v1/reservations/{id}/ticket`
```json
{
  "status": "success",
  "data": {
    "reservation_id": 12,
    "reservation_code": "RSV-20261208-ABC123",
    "status": "confirmed",
    "qr_token": "8e4f...9a12",
    "qr_payload": "nusapark://reservation/8e4f...9a12",
    "qr_usable": true
  }
}
```

## 7. Check-In & Cancellation
- `POST /api/v1/reservations/{id}/check-in` (`{ "entry_gate_id": 1, "force_override": false }`)
- `POST /api/v1/reservations/{id}/cancel` (`{ "cancellation_reason": "Schedule changed" }`)
- `POST /api/v1/iot/gates/scan-reservation` (ESP32 / Gate Device endpoint using `auth.device`)
