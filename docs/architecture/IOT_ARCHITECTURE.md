# NUSAPARK — IOT PLATFORM ARCHITECTURE

> **Arsitektur Komunikasi, Hardware Pipeline, Keamanan Edge, dan Offline Resilience untuk Perangkat Parkir Cerdas NusaPark.**

---

## 1. Inventaris Perangkat IoT & Peran Teknis

Setiap **Gate Parkir** (Entry atau Exit) dikendalikan oleh satu unit controller edge berbasis **ESP32-S3** yang mengorkestrasi 4 komponen perangkat keras utama:

| No | Perangkat | Antarmuka Hardware | Fungsi Spesifik di NusaPark |
|---|---|---|---|
| 1 | **ESP32-S3 CAM OV5640** | DVP Camera + PSRAM + Wi-Fi/Ethernet | • Deteksi kehadiran kendaraan di jalur.<br/>• Pengambilan snapshot gambar resolusi optimal (OV5640).<br/>• Identifikasi plat nomor (ANPR — pengiriman gambar ke Gateway/Cloud OCR atau pre-crop lokal).<br/>• Membaca tiket QR/barcode (pada gate keluar atau reservasi check-in). |
| 2 | **Servo SG90** | PWM (50Hz, GPIO) / Driver Relay-Servo | • Menggerakkan lengan palang parkir (`0°` tertutup, `90°` terbuka).<br/>• Dikendalikan hanya oleh command terotorisasi dari controller setelah validasi entry/exit/manual override.<br/>• Memiliki *safety auto-close timer* & *anti-crush interlock*. |
| 3 | **LCD ST7789** | SPI (TFT IPS 240x240 / 240x320) | • Idle screen: Nama lokasi, status gate, tarif singkat.<br/>• Entry screen: Menampilkan pelat terdeteksi / "Silakan Masuk".<br/>• Exit payment screen: Merender **QRIS pembayaran dinamis** yang diterima dari Backend/Gateway + nominal rupiah + countdown.<br/>• Confirmation screen: "Pembayaran Lunas — Silakan Keluar". |
| 4 | **Magnetic Sensor** *(Loop / Hall / Reed)* | Digital GPIO Interrupt + Debounce | • Mendeteksi kendaraan berada tepat di bawah palang.<br/>• **Safety Interlock**: Mencegah Servo SG90 menutup selama kendaraan masih berada di zona palang.<br/>• Mengirim event `vehicle_passed` (transisi *present -> clear*) untuk memastikan kendaraan benar-benar sudah melewati palang sebelum gate ditutup dan status sesi diupdate. |

---

## 2. Topologi Jaringan & Protokol Komunikasi

```mermaid
flowchart LR
    subgraph GateHardware["Node Hardware Gate (VLAN 30 - IoT Isolated)"]
        CAM["ESP32-S3 CAM OV5640<br/>(MQTT Client + HTTPS Upload)"]
        MAG["Magnetic Sensor<br/>(GPIO Interrupt)"]
        SERVO["Servo SG90<br/>(PWM Actuator)"]
        LCD["LCD ST7789<br/>(SPI Display)"]
        MAG -->|"Presence / Passed"| CAM
        CAM -->|"PWM Open/Close"| SERVO
        CAM -->|"SPI Frame/QR"| LCD
    end

    subgraph SiteInfra["Infrastruktur Site (MikroTik + Desktop Gateway)"]
        MK["MikroTik RouterOS<br/>• VLAN 10: Admin/Desktop<br/>• VLAN 30: IoT Devices (No Internet Direct)<br/>• WireGuard VPN Tunnel ke Cloud"]
        GW["Desktop App — Local Gateway<br/>• Local MQTT Broker (Mosquitto)<br/>• Local ANPR / OCR Worker (opsional)<br/>• SQLite Offline Buffer<br/>• External System Adapter"]
    end

    subgraph Cloud["NusaPark Cloud Backend"]
        CMQTT["Cloud MQTT Broker<br/>(TLS + ACL per Vendor/Location)"]
        API["Laravel 13 Backend<br/>REST API V1 + Queue + Reverb"]
    end

    CAM <-->|"MQTTS / MQTT LAN (VLAN 30 -> Gateway)"| MK
    MK <-->|"LAN Firewall Allowed Port 1883/8883"| GW
    GW <-->|"MQTT Bridge + HTTPS over WireGuard"| MK
    MK <-->|"WireGuard Encrypted Tunnel"| CMQTT
    MK <-->|"WireGuard Encrypted Tunnel"| API
    CMQTT <-->|"Internal Listener"| API
```

### Mengapa Hybrid **MQTT + HTTPS REST**?
- **MQTT (QoS 1)** digunakan untuk sinyal latensi rendah (< 200ms): heartbeat, status sensor magnetik, perintah buka/tutup palang (`commands`), ACK eksekusi, dan push payload string QRIS ke LCD ST7789.
- **HTTPS REST (`/api/v1/iot/detections`)** digunakan untuk payload biner besar (*multipart JPEG snapshot* dari kamera OV5640) ke backend/gateway agar broker MQTT tidak terbebani payload gambar besar.
- **Keamanan Jaringan**: Melalui router **MikroTik**, perangkat ESP32-S3 ditempatkan di VLAN IoT terisolasi yang hanya boleh berkomunikasi ke IP Desktop Local Gateway / Cloud MQTT Endpoint (tidak bisa mengakses jaringan publik atau subnet kasir/admin).

---

## 3. Struktur Topic MQTT

Format standar multi-tenant yang mencegah tabrakan dan akses lintas vendor:

```text
nusapark/v1/{vendor_code}/{location_code}/{gate_code}/{device_uid}/{channel}
```

| Channel | Arah | QoS | Retain | Payload Ringkas |
|---|---|---|---|---|
| `status` | Device -> Broker | 1 | `true` | `{"online":true,"rssi":-58,"fw":"1.2.0","ts":1765162200}` (LWT otomatis kirim `online:false` saat putus). |
| `telemetry` | Device -> Broker | 0 | `false` | Status Servo (`closed/open`), Magnetic Sensor (`clear/occupied`), suhu chip, free heap. |
| `events` | Device -> Broker | 1 | `false` | `vehicle_detected`, `qr_scanned`, `vehicle_passed`, `tamper_alert`. |
| `commands` | Backend/GW -> Device | 1 | `false` | `{"cmd_id":"uuid","action":"open_gate","display_qr":"000201...","amount":12000,"exp":1765162500,"sig":"hmac"}` |
| `ack` | Device -> Broker | 1 | `false` | `{"cmd_id":"uuid","status":"executed","servo_state":"open","ts":1765162201}` |

**ACL Broker MQTT**: Kredensial tiap `device_uid` hanya diizinkan `publish` pada `.../status|telemetry|events|ack` milik `device_uid`-nya sendiri, dan `subscribe` hanya pada `.../commands` miliknya.

---

## 4. Alur Operasional End-to-End

### A. Alur Kendaraan Masuk (Entry Gate)

```mermaid
sequenceDiagram
    autonumber
    participant Car as Kendaraan
    participant Mag as Magnetic Sensor
    participant ESP as ESP32-S3 CAM OV5640
    participant GW as Local Gateway / Laravel API
    participant LCD as LCD ST7789
    participant Servo as Servo SG90

    Car->>ESP: Mendekati gerbang masuk (deteksi trigger/motion)
    ESP->>ESP: Capture gambar OV5640
    ESP->>GW: POST /api/v1/iot/detections (image + device_uid + sig)
    GW->>GW: Ekstraksi ANPR plat nomor + cocokkan reservasi/kendaraan
    GW-->>ESP: Buat ParkingSession (status: active) + kirim command OPEN
    ESP->>LCD: Tampilkan "Selamat Datang - B 1234 XYZ"
    ESP->>Servo: Gerakkan palang ke 90° (OPEN)
    ESP-->>GW: Publish MQTT ack (cmd_id: executed)
    Car->>Mag: Melewati palang (Sensor: PRESENT -> CLEAR)
    Mag-->>ESP: Interrupt vehicle_passed
    ESP->>Servo: Gerakkan palang ke 0° (CLOSED) [hanya setelah Mag CLEAR]
    ESP-->>GW: Publish MQTT event vehicle_passed (session confirmed)
```

### B. Alur Kendaraan Keluar & Pembayaran QRIS pada LCD ST7789 (Exit Gate)

```mermaid
sequenceDiagram
    autonumber
    participant Car as Kendaraan
    participant ESP as ESP32-S3 CAM OV5640
    participant API as Laravel Backend (+ Payment GW)
    participant LCD as LCD ST7789
    participant Driver as HP Driver (Scan QRIS)
    participant Servo as Servo SG90
    participant Mag as Magnetic Sensor

    Car->>ESP: Tiba di gerbang keluar
    ESP->>ESP: Scan Tiket QR/Barcode atau Capture ANPR Keluar
    ESP->>API: POST /api/v1/iot/exit/verify-qr (atau detections)
    alt Sudah Lunas / Auto-Pay Aktif
        API-->>ESP: status: paid_ready_exit -> command OPEN
        ESP->>LCD: Tampilkan "Lunas - Terima Kasih"
        ESP->>Servo: Buka palang (90°)
    else Belum Lunas (Bayar di Gate)
        API->>API: Hitung tarif akhir + buat QRIS Payment Intent
        API-->>ESP: Publish command render_qr (qr_payload, amount, trx_ref)
        ESP->>LCD: Render QR Code QRIS + Nominal Rp 12.000
        Driver->>Driver: Scan QRIS di LCD ST7789 & Bayar
        Driver->>API: Payment Gateway Webhook (settled)
        API->>API: Lunasi Transaction + ParkingSession + Kirim command OPEN
        API-->>ESP: MQTT command open_gate (terverifikasi HMAC)
        ESP->>LCD: Tampilkan "Pembayaran Berhasil!"
        ESP->>Servo: Buka palang (90°)
    end
    Car->>Mag: Melewati palang (PRESENT -> CLEAR)
    Mag-->>ESP: vehicle_passed
    ESP->>Servo: Tutup palang (0°)
    ESP-->>API: Event vehicle_passed -> Session status = completed
```

### C. Kontrol Palang Terotorisasi dari Flutter Mobile App / Desktop / Vendor Portal

1. Petugas/Teknisi menekan tombol **Buka Palang** di aplikasi Flutter atau Desktop, wajib memilih/mengisi **alasan** (mis. *"ANPR gagal baca / kendaraan darurat"*).
2. Aplikasi mengirim `POST /api/v1/ops/gates/{gateCode}/open` dengan `Authorization: Bearer <token>` dan `Idempotency-Key`.
3. Laravel memvalidasi:
   - Role & permission `gate.command.open`.
   - User memiliki akses ke `vendor_id` dan `location_id` gate tersebut.
   - Gate tidak dalam status `locked`.
4. Backend membuat record `gate_commands` (`status = queued`), mencatat ke `audit_logs`, lalu mempublikasikan command ke MQTT (`commands` topic) yang ditandatangani HMAC-SHA256 + `exp` timestamp (maks 30 detik agar tidak bisa di-replay).
5. ESP32-S3 memverifikasi signature & timestamp, menggerakkan Servo SG90, mengirim `ack`, dan backend mendorong status real-time ke Flutter & Web via **Laravel Reverb**.

---

## 5. Ketahanan Offline (*Offline-First Edge Resilience*)

Jika koneksi internet di lokasi terputus:
1. Router **MikroTik** tetap menjaga konektivitas LAN antara **ESP32-S3** (VLAN IoT) dan **Desktop Local Gateway**.
2. Desktop Local Gateway otomatis beralih ke **Local Edge Mode**:
   - Menerima deteksi/QR dari ESP32-S3 lewat local MQTT broker.
   - Menghitung tarif memakai salinan `tariff_rules` terbaru yang di-cache di SQLite lokal.
   - Mengeluarkan tiket/sesi lokal sementara dengan UUID unik (`local_offline = true`) dan membuka gate untuk mode emergency/tunai/prepaid card lokal.
3. Ketika internet/WireGuard pulih, Desktop Local Gateway mengirim antrian transaksi offline ke `POST /api/v1/gateway/sync` secara berurutan dan *idempotent* agar tidak terjadi duplikasi sesi atau transaksi di database pusat.

---

## 6. Keamanan & Siklus Hidup Perangkat IoT

- **Provisioning**: Setiap ESP32-S3 didaftarkan di Vendor Portal / Desktop App untuk mendapatkan `device_uid` unik dan `device_secret` (disimpan sebagai hash di `iot_devices.secret_hash`, tidak pernah hardcoded global di source code firmware).
- **Anti-Replay & Integritas Command**: Setiap perintah buka palang membawa `cmd_id` (UUID), `issued_at`, `expires_at` (TTL 30 detik), dan `HMAC-SHA256(cmd_id|gate_code|action|expires_at, device_secret)`.
- **Watchdog & Heartbeat**: Device mengirim heartbeat tiap 30 detik. Jika tidak ada heartbeat selama 90 detik (atau LWT MQTT diterima), Scheduler/Listener menandai `iot_devices.status = offline`, membuat record di tabel `alerts`, dan mengirim push notification ke aplikasi Flutter teknisi.
- **Physical Safety Interlock**: Firmware ESP32-S3 **menolak perintah tutup palang** apabila `Magnetic Sensor` masih membaca status `vehicle_present` (kecuali `emergency_force_close` khusus yang diaudit ketat).
