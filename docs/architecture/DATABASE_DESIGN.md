# NUSAPARK — DATABASE DESIGN SPECIFICATION (SYNCHRONIZED PHASE 2)

> **Rancangan Skema Database Terpusat Multi-Tenant (MySQL 8+ / InnoDB / `utf8mb4_unicode_ci` & SQLite-compatible) yang telah disinkronkan 100% dengan implementasi Migration & Model Phase 2.**

---

## 1. Prinsip Desain Database

1. **Engine & Kompatibilitas**: MySQL 8.0+ / MariaDB (`utf8mb4_unicode_ci`, `strict = true`), dengan tipe kolom terstandar (`string(..., 32)` + PHP 8.3 backed `Enum` casts di Eloquent) agar portabel antara MySQL produksi dan SQLite `:memory:` pada automated test suite.
2. **Primary Keys & Public Identifiers**:
   - Internal PK memakai `BIGINT UNSIGNED AUTO_INCREMENT` (`id`).
   - Entitas publik/API/IoT dilengkapi kode publik unik (`code`, `slug`, `session_code`, `transaction_reference`, `device_code`, `command_uuid`).
3. **Multi-Tenant Discriminator**: Seluruh tabel milik tenant menyertakan `vendor_id` (`FOREIGN KEY -> vendors.id` cascade) dan composite index diawali `vendor_id`.
4. **Presisi Finansial**: Seluruh nominal rupiah disimpan dalam `UNSIGNED BIGINT` (integer rupiah bebas galat floating-point).
5. **Immutability Historis & Security**:
   - `parking_sessions` & `reservations` menyimpan `rate_snapshot_json` pada saat dibuat agar perubahan tarif di masa depan tidak mengubah histori transaksi.
   - `payments` mewajibkan `idempotency_key` unik dan flag `verified_by_webhook` + `webhook_verified_at` (klien frontend tidak boleh langsung melunasi transaksi).
   - `device_credentials` hanya menyimpan `secret_hash` (SHA-256), tidak pernah menyimpan plaintext secret.

---

## 2. Diagram Relasi Entitas (ERD Phase 2 Aktual)

```mermaid
erDiagram
    vendors ||--o{ vendor_user : "authorizes"
    users ||--o{ vendor_user : "member_of"
    roles ||--o{ role_permission : "grants"
    permissions ||--o{ role_permission : "assigned_to"
    users ||--o{ role_user : "holds"
    roles ||--o{ role_user : "scoped_role"

    vendors ||--o{ locations : "operates"
    vendors ||--o{ subscriptions : "subscribes"
    subscription_plans ||--o{ subscriptions : "defines"
    vendors ||--o{ vendor_billing : "billed"

    locations ||--o{ parking_areas : "contains"
    locations ||--o{ parking_gates : "controls"
    locations ||--o{ parking_rates : "defines"
    parking_areas ||--o{ parking_slots : "contains"

    users ||--o{ vehicles : "owns"
    users ||--o{ reservations : "books"
    locations ||--o{ reservations : "for_location"
    parking_slots ||--o{ reservations : "reserves"

    locations ||--o{ parking_sessions : "hosts"
    parking_gates ||--o{ parking_sessions : "entry_exit"
    parking_rates ||--o{ parking_sessions : "base_rate"
    vehicles ||--o{ parking_sessions : "parks"
    parking_sessions ||--|| parking_tickets : "issues"

    parking_sessions ||--o{ transactions : "generates"
    reservations ||--o{ transactions : "generates"
    payment_methods ||--o{ transactions : "paid_via"
    transactions ||--o{ payments : "settled_by"
    transactions ||--o| invoices : "documented_by"

    device_types ||--o{ iot_devices : "categorizes"
    locations ||--o{ iot_devices : "hosts"
    parking_gates ||--o{ iot_devices : "equipped_with"
    iot_devices ||--o{ device_credentials : "authenticates"
    iot_devices ||--o{ device_logs : "emits"
    iot_devices ||--o{ device_telemetry : "streams"
    parking_gates ||--o{ gate_commands : "receives"
    parking_gates ||--o{ gate_events : "records"

    vendors ||--o{ external_integrations : "connects"
    external_integrations ||--o{ integration_logs : "logs"
```

---

## 3. Daftar Tabel per Kelompok Modul (Sesuai Implementasi Aktual)

### A. Core, Users, RBAC & Multi-Tenancy (`2026_12_08_000001`)
- **`users`** *(evolusi non-destruktif)*: kolom eksisting + `primary_vendor_id` (FK -> `vendors.id` nullOnDelete), `national_id_number`, `notification_preferences` (`json`), `deleted_at`. Kolom lama `vendor_id` dipertahankan untuk backward compatibility.
- **`vehicles`** *(evolusi non-destruktif)*: kolom eksisting + `plate_normalized` (`varchar(20)` indexed), `deleted_at`.
- **`vendors`**: `id`, `code` (unique), `name`, `legal_name`, `slug` (unique), `tax_id`, `contact_email`, `contact_phone`, `address`, `city`, `province`, `status`, `platform_fee_bps`, `settings_json`, `timestamps`, `softDeletes`.
- **`roles`**: `id`, `slug` (unique), `name`, `scope` (`platform|vendor|driver`), `description`, `is_system`, `timestamps`.
- **`permissions`**: `id`, `slug` (unique), `module`, `name`, `description`, `timestamps`.
- **`role_permission`**: PK komposit `(role_id, permission_id)`.
- **`role_user`**: `id`, `user_id`, `role_id`, `vendor_id` (nullable FK -> `vendors.id`), `assigned_by`, `timestamps`.
- **`vendor_user`**: `id`, `vendor_id`, `user_id`, `role_id`, `role_slug`, `is_primary`, `status`, `assigned_location_ids`, `invited_at`, `joined_at`, `timestamps`.

### B. Parking Infrastructure (`2026_12_08_000002`)
- **`locations`**: milik `vendor_id`, koordinat `latitude`/`longitude`, kapabilitas (`supports_reservation`, `supports_anpr`, `supports_ev_charging`), `total_capacity`, `status`.
- **`parking_areas`**: milik `vendor_id` & `location_id`, `code` unik per lokasi, `floor_label`, `zone_type`, `map_layout_json`.
- **`parking_gates`**: milik `vendor_id` & `location_id` (opsional `parking_area_id`), `direction` (`entry|exit|bidirectional`), `barrier_state`, `operational_status`.
- **`parking_slots`**: milik `vendor_id`, `location_id`, `parking_area_id`, `slot_code` unik per area, `vehicle_type`, `occupancy_status`, `coord_x`/`coord_y`.
- **`parking_rates`**: milik `vendor_id`, `location_id` (opsional `parking_area_id`), `pricing_model`, `base_duration_minutes`, `base_fee`, `hourly_fee`, `daily_max_fee`, `grace_period_minutes`, `reservation_fee`, `rules_json`, `is_active`.

### C. Parking Operations (`2026_12_08_000003`)
- **`reservations`**: `reservation_code` (unique), `vendor_id`, `location_id`, `parking_area_id`, `parking_slot_id`, `user_id`, `vehicle_id`, `parking_rate_id`, `rate_snapshot_json`, `qr_checkin_code`, `status`.
- **`parking_sessions`**: `session_code` (unique), `vendor_id`, `location_id`, `parking_area_id`, `parking_slot_id`, `entry_gate_id`, `exit_gate_id`, `user_id`, `vehicle_id`, `parking_rate_id`, `reservation_id`, `rate_snapshot_json` (wajib saat pembuatan sesi), `calculated_fee`, `discount_amount`, `total_fee`, `status`, `payment_status`.
- **`parking_tickets`**: `vendor_id`, `location_id`, `parking_session_id`, `ticket_code` (unique), `qr_payload`, `barcode_value`, `status`, `issued_at`, `expires_at`, `scanned_at`.

### D. Subscriptions (`2026_12_08_000004`)
- **`subscription_plans`**: `code` (unique), `name`, `monthly_price`, `annual_price`, `max_locations`, `max_gates`, `max_devices`, `features_json`, `is_active`.
- **`subscriptions`**: `vendor_id`, `subscription_plan_id`, `status`, `auto_renew`, `trial_ends_at`, `starts_at`, `ends_at`, `cancelled_at`.

### E. Transactions, Payments & Billing (`2026_12_08_000005`)
- **`payment_methods`**: `vendor_id` (nullable = metode global platform), `code`, `name`, `provider`, `processing_type`, `is_active`, `config_json`.
- **`transactions`**: `transaction_reference` (unique), `idempotency_key` (unique nullable), `vendor_id`, `location_id`, `user_id`, `parking_session_id`, `reservation_id`, `payment_method_id`, `gross_amount`, `platform_fee_amount`, `vendor_net_amount`, `status`, `paid_at`, `reconciled_at`, `reconciled_by`.
- **`payments`**: `payment_reference` (unique), `idempotency_key` (unique), `vendor_id`, `transaction_id`, `payment_method_id`, `gateway_provider`, `external_payment_id`, `amount`, `status`, `qr_payload`, `verified_by_webhook`, `webhook_verified_at`, `webhook_payload_json`.
- **`invoices`**: `invoice_number` (unique), `vendor_id`, `user_id`, `transaction_id`, `subscription_id`, `invoice_type`, `subtotal`, `tax_amount`, `total_amount`, `status`.
- **`vendor_billing`**: `vendor_id`, `subscription_id`, `invoice_id`, `billing_cycle`, `period_start`, `period_end`, `subscription_amount`, `platform_commission_amount`, `tax_amount`, `total_due`, `paid_amount`, `status`.

### F. IoT Management (`2026_12_08_000006`)
- **`device_types`**: `code` (unique), `name`, `category`, `capabilities_json`, `is_active`.
- **`iot_devices`**: `vendor_id`, `location_id`, `gate_id`, `device_type_id`, `parent_device_id`, `device_code` (unique), `device_name`, `device_type`, `serial_number` (unique), `connection_status`, `operational_status`, `last_seen_at`, `firmware_version`.
- **`device_credentials`**: `vendor_id`, `iot_device_id`, `auth_type`, `identifier` (unique), `secret_hash` (SHA-256), `secret_prefix`, `scopes_json`, `is_active`, `rotated_at`, `expires_at`, `last_used_at`, `revoked_at`.
- **`device_logs`**: `vendor_id`, `location_id`, `iot_device_id`, `gate_id`, `log_level`, `event_type`, `message`, `context_json`, `logged_at`.
- **`device_telemetry`**: `vendor_id`, `location_id`, `iot_device_id`, `gate_id`, `cpu_temp`, `free_heap`, `rssi`, `voltage`, `sensor_state`, `servo_angle`, `payload_json`, `recorded_at`.
- **`gate_commands`**: `command_uuid` (unique), `vendor_id`, `location_id`, `gate_id`, `iot_device_id`, `issued_by_user_id`, `command_type`, `source`, `reason`, `status`, `ack_payload_json`, `issued_at`, `acknowledged_at`, `expires_at`.
- **`gate_events`**: `vendor_id`, `location_id`, `gate_id`, `iot_device_id`, `parking_session_id`, `event_type`, `plate_number`, `confidence_score`, `image_path`, `payload_json`, `occurred_at`.

### G. System Management & External Integrations (`2026_12_08_000007`)
- **`notifications`**: `user_id`, `vendor_id`, `portal_scope`, `category`, `title`, `message`, `reference_type`, `reference_id`, `action_url`, `is_read`, `read_at`.
- **`audit_logs`**: `vendor_id`, `actor_user_id`, `actor_role`, `action`, `auditable_type`, `auditable_id`, `old_values`, `new_values`, `ip_address`, `user_agent`, `request_id`, `created_at`.
- **`external_integrations`**: `vendor_id`, `location_id`, `integration_code` (unique), `name`, `provider_type`, `adapter_type`, `endpoint_url`, `credential_hash`, `config_json`, `status`, `last_synced_at`.
- **`integration_logs`**: `vendor_id`, `external_integration_id`, `direction`, `event_type`, `http_status`, `request_payload`, `response_payload`, `status`, `error_message`, `duration_ms`, `logged_at`.
