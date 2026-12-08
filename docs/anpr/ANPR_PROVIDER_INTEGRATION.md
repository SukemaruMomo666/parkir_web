# NusaPark Pluggable ANPR Provider Integration

NusaPark memisahkan kontroler dari engine pengenalan karakter menggunakan `AnprProviderInterface` dan `AnprProviderManager`.

## 1. Provider yang Tersedia (`config/anpr.php`)

1. **`mock` / `simulated`** (`SimulatedAnprProvider`):
   - Digunakan untuk pengembangan lokal dan PHPUnit testing.
   - Selalu mengisi `is_simulated = true`. **Tidak boleh diklaim sebagai pengenalan gambar nyata.**
2. **`http_external`** (`HttpExternalAnprProvider`):
   - Mengirim file gambar capture ke endpoint layanan ANPR eksternal (`NUSAPARK_ANPR_EXTERNAL_URL`) dengan Bearer API key (`NUSAPARK_ANPR_EXTERNAL_KEY`) dan timeout `NUSAPARK_ANPR_TIMEOUT` detik (default 8 detik).
   - Mengembalikan `is_simulated = false`.

## 2. Penanganan Kegagalan Engine

Jika layanan ANPR eksternal timeout, gagal terhubung, atau mengembalikan HTTP non-2xx:
- `AnprProcessingService` mencatat `anpr_recognitions` dengan `processing_status = failed`, `review_status = pending_review`, dan `error_message`.
- Membuat `DeviceLog` level `error`.
- Mengirim perintah LCD `DISPLAY_MESSAGE` (`BUTUH VERIFIKASI`) dan **tidak pernah** membuka palang gerbang.

## 3. Threshold Confidence per Engine

Ambang kepercayaan dikonfigurasi di `config/anpr.php` per provider (`high` dan `medium`):
- `mock`: `high = 85.0`, `medium = 65.0`
- `http_external`: `high = 88.0`, `medium = 70.0`
- Jika berada di bawah `high` atau pola plat tidak valid, status otomatis menjadi `needs_review` + `pending_review`.
