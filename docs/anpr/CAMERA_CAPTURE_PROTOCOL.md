# NusaPark Camera Capture Upload Protocol (ESP32-S3 CAM OV5640)

Dokumen ini menjelaskan protokol pengiriman gambar kendaraan dari kamera ESP32-S3 CAM OV5640 ke backend NusaPark.

## 1. Endpoint Capture

- **URL**: `POST /api/v1/iot/anpr/captures`
- **Autentikasi**: `X-Device-Id` dan `X-Device-Secret` (`auth.device`, `throttle:iot-device`: 180 req/menit)
- **Content-Type**: `multipart/form-data`
- **Validasi File** (`config/anpr.php`):
  - `image`: wajib file, tipe `jpeg`, `jpg`, `png`, `webp`, ukuran maksimal `2048` KB (dapat dikonfigurasi via `NUSAPARK_ANPR_MAX_KB`).
  - `gate_id` (opsional, divalidasi harus sesuai kepemilikan perangkat/vendor).
  - `idempotency_key` (opsional, hingga 100 karakter).
  - `async` (opsional `0`/`1`, mengantrekan `ProcessAnprCaptureJob`).

## 2. Contoh Response Sukses (`201 Created`)

```json
{
  "status": "success",
  "message": "ANPR capture processed and verified.",
  "duplicate": false,
  "data": {
    "capture": {
      "id": 1,
      "capture_uuid": "8d4c910a-...",
      "image_mime": "image/jpeg",
      "image_size_bytes": 48210,
      "processing_status": "completed"
    },
    "recognition": {
      "id": 1,
      "recognition_uuid": "a1b2c3d4-...",
      "raw_plate": "b  1892   krf",
      "normalized_plate": "B 1892 KRF",
      "plate_key": "B1892KRF",
      "pattern_valid": true,
      "confidence_score": 93.4,
      "confidence_tier": "high",
      "processing_status": "completed",
      "provider_name": "simulated",
      "is_simulated": true,
      "review_status": "auto_verified",
      "image_url": "https://host.example/api/v1/anpr/recognitions/1/image"
    }
  }
}
```

## 3. Keamanan Penyimpanan & Retensi

- Gambar disimpan di disk privat (`storage/app/private/anpr/{vendor_id}/{location_id}/{tanggal}/{uuid}.{ext}`), tidak di disk publik, dan tidak dalam Base64 di database.
- Akses file hanya melalui endpoint berotorisasi (`/api/v1/anpr/recognitions/{id}/image` dan `/vendor/anpr/recognitions/{id}/image`) menggunakan `AnprRecognitionPolicy::view`.
- Pembersihan berkas kedaluwarsa (`expires_at <= now()`) dijalankan dengan `php artisan anpr:prune-captures`.

## 4. Menghubungkan ESP32-S3 CAM OV5640

Pada `firmware/esp32/`:
- `CameraManager::captureJpegBuffer()` mengambil frame JPEG OV5640 (setelah pin kamera board diverifikasi di `CameraManager.cpp`).
- `ApiClient::postMultipartImage("/iot/anpr/captures", jpgBuf, jpgLen, NUSAPARK_GATE_ID)` mengirim gambar dengan header `X-Device-Id` dan `X-Device-Secret`.
