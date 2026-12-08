# NUSAPARK — TARGET SYSTEM ARCHITECTURE

> **Arsitektur Final Platform Smart Parking Multi-Tenant Terpusat untuk Website, Desktop Local Gateway, Flutter Mobile App, Perangkat IoT, dan Sistem Parkir Eksternal.**

---

## 1. Visi & Prinsip Arsitektur

NusaPark berevolusi dari prototipe monokultur berbasis Cache menjadi **Modular Monolith Terpusat di atas Laravel 13 + PHP 8.3+** dengan 10 pilar arsitektur berikut:

1. **Centralized Backend**: Seluruh sumber kebenaran (*Single Source of Truth*) bisnis, autentikasi, otorisasi, tarif, sesi parkir, transaksi, dan konfigurasi IoT berada di backend Laravel terpusat.
2. **Multi-Tenant Architecture**: Isolasi data ketat berbasis `vendor_id` untuk banyak operator parkir (Vendor A, Vendor B, Vendor C) dengan hierarki `Vendor -> Location -> Parking Area -> Parking Slot / Gate / IoT Device`.
3. **Role-Based Access Control (RBAC)**: Pemisahan hak akses granular untuk Global Super Admin, Vendor Admin/Staff, Field Technician, dan Driver lintas seluruh aplikasi.
4. **REST API V1**: Kontrak API stateless terstandar (`/api/v1/*`) dengan autentikasi Laravel Sanctum Bearer Token untuk Website (AJAX), Desktop App, Flutter App, dan integrasi pihak ketiga.
5. **Event-Driven Architecture**: Peristiwa kritis (kendaraan masuk/keluar, ANPR terdeteksi, QRIS lunas, perintah gate, perangkat offline) dipublikasikan melalui Laravel Domain Events & Queue Workers (Redis/Database Queue) secara asinkron dan *idempotent*.
6. **Real-Time Monitoring**: Push telemetry dan status gate/slot/sensor secara live menggunakan **Laravel Reverb (WebSocket)** untuk browser/Desktop/Flutter serta **MQTT Broker** untuk perangkat IoT.
7. **IoT Communication Layer**: Lapisan komunikasi terenkripsi untuk **ESP32-S3 CAM OV5640**, **Servo SG90**, **LCD ST7789**, dan **Magnetic Sensor** melalui MQTT + Local Gateway + REST fallback.
8. **Desktop Local Gateway**: Aplikasi desktop on-site untuk admin/teknisi yang berfungsi sebagai edge gateway lokal, manajemen jaringan **MikroTik**, sinkronisasi offline (*store-and-forward*), dan jembatan sistem parkir eksternal.
9. **External System Integration**: Pola *Adapter/Connector* terstandar untuk menghubungkan mesin parkir pihak ketiga (*legacy barrier/dispenser*), payment gateway (QRIS/Midtrans/Xendit), dan layanan peta OpenStreetMap.
10. **Centralized Logging & Observability**: Structured JSON logs, `request_id` / `correlation_id` end-to-end, *immutable audit logs* untuk aksi sensitif (buka palang manual, rekonsiliasi keuangan, perubahan RBAC), serta telemetry kesehatan sistem nyata.

---

## 2. Diagram Ekosistem & Hubungan Antar Komponen

```mermaid
flowchart TB
    subgraph Clients["1. Aplikasi Klien (User & Operator)"]
        WEB["Website Portal (Blade + Tailwind v4 + Vite 8)<br/>• Global Super Admin (/admin/*)<br/>• Vendor Portal (/vendor/*)<br/>• Driver & Public Portal (/, /dashboard)"]
        FLUTTER["Flutter Mobile Application<br/>• Monitoring IoT, ESP32, Gate, Magnetic Sensor<br/>• Hasil Deteksi ANPR & Notifikasi<br/>• Kontrol Palang Terotorisasi"]
        DESKTOP["Desktop Application (Admin & Teknisi)<br/>• Local Gateway & Offline Buffer (SQLite)<br/>• Konfigurasi MikroTik (RouterOS API)<br/>• Device Mgmt, API Monitor & System Logs"]
    end

    subgraph EdgeSite["2. Infrastruktur Site Lokasi Parkir (Per Lokasi)"]
        MIKROTIK["Router MikroTik Site<br/>• Segmentasi VLAN IoT & Admin<br/>• WireGuard VPN ke Cloud<br/>• Failover WAN"]
        ESP["ESP32-S3 CAM OV5640<br/>Deteksi Kendaraan, Capture,<br/>ANPR & Scan QR Keluar"]
        SERVO["Servo SG90<br/>Aktuator Palang Parkir"]
        LCD["LCD ST7789<br/>Tampil QRIS Pembayaran"]
        MAG["Magnetic Sensor<br/>Konfirmasi Kendaraan Lewat"]
        EXT_SYS["External Parking System<br/>(Legacy POS / Gate Controller / Barrier Pihak Ketiga)"]
    end

    subgraph CloudBackend["3. NusaPark Centralized Cloud Platform"]
        GW_API["Laravel 13 Backend<br/>• Web Controllers + Modular Domains<br/>• REST API V1 (/api/v1/*) + Sanctum<br/>• RBAC, Tenant Scope & Audit Trail"]
        REVERB["Laravel Reverb<br/>(WebSocket Real-Time)"]
        QUEUE["Queue Workers + Scheduler<br/>(ANPR, Billing, Webhook, Alerting)"]
        MQTT["Managed MQTT Broker<br/>(EMQX / Mosquitto TLS)"]
        DB[("MySQL 8+<br/>Central Multi-Tenant DB")]
        REDIS[("Redis<br/>Cache, Queue, Locks, Rate Limit")]
        OBJ[("Object Storage (S3/MinIO)<br/>Snapshot ANPR & Struk PDF")]
    end

    subgraph External["4. Layanan Eksternal"]
        PG["Payment Gateway (QRIS / Bank)"]
        OAUTH["Google OAuth 2.0"]
        OSM["OpenStreetMap / Nominatim"]
        FCM["Push Notification (FCM / APNs)"]
    end

    WEB <-->|"HTTPS Session / API V1"| GW_API
    WEB <-->|"WSS"| REVERB
    FLUTTER <-->|"HTTPS REST API V1 (Bearer)"| GW_API
    FLUTTER <-->|"WSS"| REVERB
    DESKTOP <-->|"HTTPS REST API V1 (Gateway Token)"| GW_API
    DESKTOP <-->|"WSS"| REVERB

    ESP <-->|"MQTT over TLS / Local LAN"| MIKROTIK
    MIKROTIK <-->|"LAN VLAN IoT"| DESKTOP
    ESP -->|"GPIO/PWM"| SERVO
    ESP -->|"SPI"| LCD
    MAG -->|"GPIO Interrupt"| ESP
    DESKTOP <-->|"RouterOS API / SSH"| MIKROTIK
    DESKTOP <-->|"Serial / TCP / Local API Adapter"| EXT_SYS
    MIKROTIK <-->|"WireGuard / MQTTS / HTTPS"| MQTT
    MIKROTIK <-->|"WireGuard / HTTPS"| GW_API

    MQTT <-->|"Bridge / Worker"| GW_API
    GW_API --> DB
    GW_API --> REDIS
    GW_API --> QUEUE
    QUEUE --> REVERB
    QUEUE --> DB
    QUEUE --> OBJ
    QUEUE --> FCM
    GW_API <-->|"QRIS Webhook & Intent"| PG
    GW_API <--> OAUTH
    WEB <-->|"Leaflet Tiles"| OSM
```

---

## 3. Arsitektur Multi-Tenant (Isolasi Vendor & Cross-Vendor Driver)

Platform melayani banyak vendor dalam satu central database (*Shared Database, Discriminator Column `vendor_id`* + Eloquent Global Scope + Policy Enforcement).

```mermaid
flowchart TD
    NP["NusaPark Platform<br/>(Global Super Admin — Akses Lintas Tenant + Audit)"]

    NP --> VA["Vendor A (tenant_id = 1)<br/>PT Parkir Cipta Nusantara"]
    NP --> VB["Vendor B (tenant_id = 2)<br/>PT Metro Parkir Indonesia"]
    NP --> VC["Vendor C (tenant_id = 3)<br/>PT Bali Smart Mobility"]

    VA --> LA1["Location A1: Mall XYZ Jakarta"]
    VA --> LA2["Location A2: Menara Sudirman"]
    VB --> LB1["Location B1: Grand Mall Bandung"]
    VB --> LB2["Location B2: Stasiun Hall"]
    VC --> LC1["Location C1: Beachwalk Area"]

    LA1 --> AA1["Parking Areas (B1, B2) -> Slots, Gates, ESP32-S3, Servo, LCD, MagSensor"]
    LB1 --> AB1["Parking Areas -> Slots, Gates, Devices"]

    DRV["Driver (User Global, vendor_id = NULL)<br/>• Punya Vehicles, Sessions, Reservations, Payments milik user_id sendiri<br/>• Bisa parkir & bayar di Location A1, B1, C1<br/>• TIDAK punya akses ke data internal Vendor A/B/C"]

    DRV -.->|"Public Read-Only Projection + Sesi Milik Sendiri"| LA1
    DRV -.->|"Public Read-Only Projection + Sesi Milik Sendiri"| LB1
    DRV -.->|"Public Read-Only Projection + Sesi Milik Sendiri"| LC1
```

### Aturan Pembatasan Data Multi-Tenant

1. **Global Super Admin (`account_type = Super Admin`, `vendor_id = NULL`)**:
   - Dapat melihat agregat lintas vendor dan melakukan manajemen tenant/platform.
   - Setiap akses cross-tenant ke data operasional sensitif atau *impersonation/support mode* wajib memakai mekanisme eksplisit (`withoutVendorScope()`) dan dicatat ke `audit_logs`.
2. **Vendor & Staff (`vendor_id = <id vendor>`)**:
   - Seluruh resource operasional (`locations`, `parking_areas`, `parking_slots`, `gates`, `iot_devices`, `anpr_events`, `parking_sessions`, `transactions`, `vendor_staff`, `billing_invoices`, `local_gateways`, `mikrotik_routers`, `external_systems`) wajib memiliki `vendor_id`.
   - Middleware `ResolveTenantContext` mengikat `vendor_id` aktif dari user/token yang terautentikasi ke container `TenantContext`.
   - Trait `BelongsToVendor` memasang **Global Scope** otomatis `WHERE vendor_id = ?` pada seluruh query Eloquent dan mengisi `vendor_id` otomatis saat create, sehingga mustahil terjadi kebocoran lintas vendor walau controller lupa memfilter.
   - **Validasi Relasi Bersarang**: Ketika membuat `parking_area` dengan `location_id`, FormRequest/Policy wajib memverifikasi `location.vendor_id === current_vendor_id` untuk mencegah *Cross-Tenant IDOR*.
3. **Driver (`vendor_id = NULL`)**:
   - Driver adalah entitas global lintas vendor. Kendaraan (`vehicles`), riwayat sesi (`parking_sessions`), reservasi (`reservations`), pembayaran (`payments`), dan notifikasi (`notifications`) milik driver diikat ke `user_id` driver.
   - Driver hanya dapat membaca proyeksi publik lokasi parkir (`status = active`, alamat, koordinat, tarif publik, jumlah slot tersedia), dan hanya dapat melihat detail `parking_sessions` / `transactions` yang `user_id`-nya sama dengan dirinya (atau `vehicle_id` terverifikasi miliknya). Driver **tidak pernah** mendapat akses ke margin komisi vendor, daftar staf, log perangkat IoT, atau sesi driver lain.

---

## 4. Struktur Modular Monolith Laravel 13 yang Direkomendasikan

Untuk mengeliminasi *God Controllers* (`AdminController` 3.590L, `VendorController` 2.979L) dan *God Services* (`AdminService` 14.298L, `VendorService` 10.421L), backend dipecah menjadi modul domain di dalam satu repositori Laravel (*Modular Monolith*):

```text
app/
├── Core/
│   ├── Tenancy/         # TenantContext, BelongsToVendor trait, VendorScope, ResolveTenantContext
│   ├── Auth/            # Sanctum helpers, RBAC permission evaluator, OAuth policy
│   ├── Api/             # Base ApiResponse trait, Idempotency middleware, RequestId middleware
│   └── Audit/           # AuditLogger service, Auditable trait
├── Domains/
│   ├── Identity/        # Users, Roles, Permissions, Staff Invitations, Profile
│   ├── Vehicle/         # Driver Vehicles, ANPR Plate Normalization
│   ├── Facility/        # Vendors, Locations, ParkingAreas, ParkingSlots, TariffRules
│   ├── GateAndIoT/      # Gates, GateCommands, IoTDevices, DeviceLogs, ANPREvents, MQTT Dispatcher
│   ├── Parking/         # ParkingSessions, Reservations, Entry/Exit State Machine
│   ├── Billing/         # Transactions, Payments, QRIS/Gateway Adapters, Refunds, SaaS Subscriptions, Invoices
│   ├── Gateway/         # Desktop LocalGateways, MikroTikRouters, OfflineSyncBatches, ExternalSystems
│   └── Observability/   # Alerts, Incidents, SystemHealth, ApiClients, AuditLogs, Notifications
├── Http/
│   ├── Controllers/
│   │   ├── Web/         # Public, Auth, Driver/*, Vendor/*, Admin/* (tipis, render Blade + panggil Domain)
│   │   └── Api/V1/      # Auth, Driver/*, Vendor/*, Admin/*, Mobile/*, Gateway/*, IoT/*, Webhooks/*
│   ├── Middleware/
│   ├── Requests/        # FormRequests terpisah per domain
│   └── Resources/       # API JsonResources terpisah per domain
├── Events/              # Domain Events (VehicleDetected, GateOpened, PaymentSettled, DeviceOffline)
├── Listeners/           # Event Listeners -> Reverb Broadcast, Notification, Alerting, Webhook
├── Jobs/                # Async Queue Jobs (ProcessAnprImage, SyncExternalGate, GenerateInvoice)
└── Policies/            # Authorization Policies per Model (Anti-IDOR + RBAC + Tenant check)
```

---

## 5. Rincian 10 Pilar Arsitektur

### Pillar 1–4: Centralized Backend, Multi-Tenant, RBAC & REST API V1
- Seluruh business rule (kalkulasi tarif progresif, validasi reservasi, state machine sesi parkir, komisi platform) ditulis sekali di lapisan `App\Domains\*` dan dipakai bersama oleh Web Controllers dan API V1 Controllers.
- Tidak ada logika bisnis di Blade maupun duplikasi logic antara Web (`VehicleController`) dan API (`VehicleApiController`).

### Pillar 5: Event-Driven Architecture
- Alur sinkron tetap cepat untuk aksi real-time kritis (mis. verifikasi QR/ANPR untuk buka gate < 500ms).
- Side effects dipicu lewat Laravel Events + Queued Listeners (Redis Queue):
  - `ParkingSessionStarted` -> Update counter slot tersedia, kirim notifikasi ke Driver, broadcast ke Vendor & Flutter Dashboard.
  - `PaymentSettled` -> Lunasi sesi, terbitkan perintah buka palang keluar ke Gate/IoT, buat receipt, catat transaksi & fee platform.
  - `DeviceHeartbeatMissed` -> Tandai device `offline`, buat record `alerts`, kirim push notification ke teknisi & vendor.

### Pillar 6: Real-Time Monitoring (Laravel Reverb + MQTT)
- **Cloud -> Klien (Web, Desktop, Flutter)**: Laravel Reverb (WebSocket) menggunakan Private & Presence Channels terotorisasi:
  - `private-vendor.{vendor_id}.gates` — status palang, sensor magnetik, event ANPR live.
  - `private-vendor.{vendor_id}.location.{location_id}` — perubahan okupansi slot real-time.
  - `private-driver.{user_id}` — status sesi aktif, konfirmasi QRIS, notifikasi masuk.
  - `private-admin.telemetry` — ringkasan kesehatan node & alert kritis nasional.

### Pillar 7 & 8: IoT Layer & Desktop Local Gateway
- **Desktop Application** berjalan di pos/server lokal tiap lokasi (atau kantor admin) dengan dua peran:
  1. **Management Console**: Konfigurasi jaringan MikroTik (VLAN IoT, firewall, WireGuard tunnel status, bandwidth limit), kelola perangkat lokal, pantau API & System Logs.
  2. **Local Edge Gateway**: Menjalankan local MQTT broker / bridge & cache SQLite lokal agar gate **tetap dapat memproses entry/exit dasar saat koneksi internet ke cloud terputus sementara**, lalu melakukan *batch sync* ke `POST /api/v1/gateway/sync` saat koneksi pulih.

### Pillar 9: External System Integration
- Antarmuka `ExternalParkingAdapterInterface` memungkinkan Desktop Gateway atau Cloud Backend berintegrasi dengan sistem parkir eksternal (mis. sistem manless eksisting, dispenser tiket lama, atau ERP gedung) melalui Webhook masuk terautentikasi HMAC, polling REST adapter, atau bridge lokal di Desktop Gateway.

### Pillar 10: Centralized Logging & Observability
- Setiap request API/Web membawa `X-Request-Id` yang disisipkan ke channel log JSON (`storage/logs/` + aggregator opsional seperti Loki/ELK).
- Aksi kritikal dicatat di tabel `audit_logs` (siapa, role, vendor_id, entitas, nilai sebelum/sesudah, IP, user agent, timestamp).
- Health check `/api/v1/health` (dan `/admin/system-health`) memverifikasi koneksi aktual MySQL, Redis, Queue depth, Reverb, dan status MQTT broker.
