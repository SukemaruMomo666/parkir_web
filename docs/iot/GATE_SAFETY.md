# NusaPark Gate Safety, Interlocks & Fail-Safe Policy

Dokumen ini menjelaskan kontrol keselamatan fisik, keamanan API, serta keterbatasan sistem yang wajib diperhatikan sebelum deployment lapangan.

## 1. Kontrol Keselamatan Anti-Crush (Sensor Lintasan)

- **Larangan Penutupan Saat Kendaraan Terdeteksi**:
  - Baik backend (`GateCommandService::issueCommand`) maupun firmware (`ServoController::closeBarrier` & `CommandGuard::validateExecution`) **menolak** eksekusi `CLOSE_GATE` selama status `vehicle_present == true`.
  - Upaya operator mengirim penutupan paksa dari API/UI saat `vehicle_present == true` ditolak dengan HTTP `409` (`VEHICLE_PRESENT_SAFETY_INTERLOCK`).
- **Sensor Timeout Recovery**:
  - Bila kendaraan tidak melewati sensor dalam `NUSAPARK_SENSOR_PASS_TIMEOUT_MS` (default 45 detik), ESP32 mengirim `sensor_timeout_recovery` untuk ditindaklanjuti operator tanpa memaksa palang turun menimpa objek.

## 2. Keamanan Otorisasi & Jaringan

1. Tidak ada endpoint publik untuk membuka palang (`open_gate`).
2. Setiap perintah memiliki `command_uuid` unik, `expires_at` (default 30 detik), dan validasi `gate_id` serta kepemilikan `vendor_id`/`location_id`.
3. Perintah duplikat `OPEN_GATE` diblokir oleh backend (`idempotency_key` + cek sesi aktif & `409 COMMAND_ALREADY_EXECUTED`) serta `CommandGuard` pada sisi ESP32.
4. Kendali manual operator melalui web/API wajib memiliki permission `open_gate`, melewati validasi checklist keselamatan (`safety_acknowledged`), mengisi alasan operasional, dan tercatat ke `audit_logs`.

## 3. Perilaku Saat Jaringan / Backend Terputus (Offline Safe)

- ESP32 **tidak boleh** mengizinkan kendaraan masuk secara otomatis saat komunikasi ke backend terputus.
- Perintah lama yang melewati TTL kedaluwarsa ditolak.
- LCD menampilkan status `OFFLINE SAFE / HUBUNGI OPERATOR` dan gerbang mengikuti prosedur darurat lokasi (pencatatan manual terotorisasi).

## 4. Keterbatasan & Kebutuhan Sensor Tambahan Sebelum Operasi Tanpa Pengawasan

> **PERHATIAN KESELAMATAN FISIK**: Sistem saat ini hanya memodelkan satu sensor magnetik/lintasan (`magnetic_sensor`). Untuk operasi palang otomatis **tanpa pengawasan operator penuh**, instalasi lapangan WAJIB dilengkapi minimal:
> - **Dual-Sensor Interlock**: Loop detector / sensor magnetik **ditambah** sensor optik *infrared safety beam* (fotoelektrik) tepat di garis jatuh palang agar pejalan kaki, sepeda motor, atau bodi belakang mobil tetap terdeteksi.
> - **Hardware Torque Limiter / Clutch** pada motor palang & tombol *Emergency Stop* fisik di pos gerbang.
> - Hingga perangkat keras fisik terpasang dan lolos uji lapangan, sistem **belum diklaim aman untuk operasi gerbang fisik tanpa pengawasan**.
