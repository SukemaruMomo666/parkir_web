# NusaPark ANPR & Camera Processing Architecture

Dokumen ini menjelaskan arsitektur pemrosesan kamera dan Automatic Number Plate Recognition (ANPR) pada NusaPark (Phase 8), yang memisahkan peran perangkat keras ESP32-S3 CAM OV5640 dari engine validasi backend Laravel.

## 1. Alur Sistem End-to-End

```
ESP32-S3 CAM OV5640 ──(Multipart JPEG + X-Device-Id / Secret)──▶ POST /api/v1/iot/anpr/captures
                                                                       │
                                           AnprImageCaptureService (Storage Private + SHA-256)
                                                                       │
                                              [Sync / ProcessAnprCaptureJob Queue]
                                                                       │
                                           AnprProcessingService ──▶ AnprProviderManager (Mock / HTTP)
                                                                       │
                                           PlateNormalizationService + Confidence Policy
                                                ├── High + Pattern Valid ──▶ ParkingSession + OPEN_GATE
                                                └── Medium/Low/Failed   ──▶ Needs Review + Hold Gate
```

## 2. Pembagian Tugas

- **ESP32-S3 CAM OV5640** (`firmware/esp32/`): mendeteksi kedatangan kendaraan melalui sensor lintasan, mengambil buffer JPEG, dan mengirim gambar ke backend via HTTPS/HTTP (`ApiClient::postMultipartImage`). ESP32 tidak menjalankan pengenalan karakter lokal atau mengambil keputusan buka palang.
- **Laravel Backend**: memvalidasi identitas perangkat, menyimpan gambar ke storage privat (`config('anpr.storage_disk', 'local')`), mendeteksi duplikasi SHA-256/idempotency, menjalankan engine ANPR (simulasi/eksternal), menormalisasi pelat, mengevaluasi kebijakan kepercayaan & kendaraan, mencatat riwayat (`anpr_captures`, `anpr_recognitions`, `gate_events`), serta mengantrekan perintah ke `GateCommandService`.

## 3. Struktur Tabel Database

Migration: `database/migrations/2026_12_08_000013_create_anpr_captures_and_recognitions_tables.php`.
- `anpr_captures`: metadata gambar (`capture_uuid`, `image_disk`, `image_path`, `image_mime`, `image_size_bytes`, `image_sha256`, `captured_at`, `received_at`, `processing_status`, `expires_at`, `deleted_file_at`).
- `anpr_recognitions`: hasil OCR mentah (`raw_plate`), hasil normalisasi (`normalized_plate`, `plate_key`, `pattern_valid`), `confidence_score`, `confidence_tier`, `provider_name`, `is_simulated`, status review, relasi ke `anpr_capture_id`, `gate_event_id`, `parking_session_id`, dan `vehicle_id`.
