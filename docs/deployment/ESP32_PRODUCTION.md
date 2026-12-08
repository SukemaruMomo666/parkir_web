# NusaPark ESP32-S3 CAM Production Connectivity & IoT Network Guide

## 1. Konektivitas HTTPS & Root CA Verification
- [`firmware/esp32/src/ApiClient.cpp`](file:///c:/laragon/www/parkir_web/firmware/esp32/src/ApiClient.cpp) menggunakan `WiFiClientSecure` dengan `secureClient.setCACert(NUSAPARK_ROOT_CA_PEM)` untuk seluruh request `https://` (`GET`, `POST` JSON, dan `POST` multipart capture OV5640).
- Jika URL memakai `https://` tetapi `NUSAPARK_ROOT_CA_PEM` kosong, klien **menolak fallback insecure** secara sengaja (`beginHttpTransport` mengembalikan `false`).
- Salin [`device_config.example.h`](file:///c:/laragon/www/parkir_web/firmware/esp32/include/device_config.example.h) menjadi `firmware/esp32/include/device_config.h` (di-ignore Git) dan isi:
  - `NUSAPARK_SERVER_BASE_URL` = `https://api.<domain-anda>/api/v1`
  - `NUSAPARK_ROOT_CA_PEM` = Root CA PEM (mis. Let's Encrypt ISRG Root X1)
  - `NUSAPARK_DEVICE_ID` & `NUSAPARK_DEVICE_SECRET` unik per perangkat
  - Pin GPIO terkalibrasi sesuai PCB lapangan.

## 2. Keterbatasan Memori & TLS pada ESP32-S3
- TLS handshake HTTPS (`WiFiClientSecure`) memakan sekitar 35–50 KB heap pada ESP32-S3; PSRAM disarankan aktif untuk buffer JPEG OV5640 saat koneksi HTTPS aktif.
- Batasi resolusi capture kamera pada ukuran wajar (mis. VGA/SVGA JPEG < 150 KB) agar malloc multipart tidak melebihi heap yang tersedia.
- Gunakan TLSv1.2/1.3 dengan sertifikat server yang rantai CA-nya ringkas (ISRG Root X1).

## 3. Keamanan & Idempotency Perangkat
- Header otorisasi `X-Device-Id` dan `X-Device-Secret` diverifikasi terhadap hash di tabel `device_credentials`; secret dapat di-rotate/revoke sewaktu-waktu via API/Portal.
- Perintah gerbang membawa `command_uuid`, `gate_id`, `expires_at_epoch`, dan `meta.server_epoch` (diperiksa oleh [`CommandHandler.cpp`](file:///c:/laragon/www/parkir_web/firmware/esp32/src/CommandHandler.cpp) & `CommandGuard`).
- Bila WiFi atau server terputus, ESP32 masuk mode `OFFLINE SAFE` — palang tetap tertutup sampai backend memvalidasi.

## 4. Segmentasi Jaringan Lokasi (MikroTik / Switch Terkelola)
- Pisahkan VLAN IoT, VLAN Manajemen Operator/Teknisi, dan VLAN Tamu.
- Jangan membuka port ESP32 ke internet atau mengizinkan akses publik ke Winbox/WebFig/API MikroTik; gunakan WireGuard/IPSec VPN terautentikasi untuk remote administrasi jaringan gerbang.
