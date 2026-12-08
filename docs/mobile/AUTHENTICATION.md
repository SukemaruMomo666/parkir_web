# Autentikasi, Role & Keamanan — NusaPark Mobile (Phase 12)

## Alur Autentikasi
1. **Splash Screen** memeriksa token di [`SecureTokenStorage`](file:///c:/laragon/www/parkir_web/mobile/lib/core/security/token_storage.dart) (`flutter_secure_storage` dengan Android EncryptedSharedPreferences / Keystore).
2. Jika token ada, `AuthProvider.bootstrap()` memanggil `GET /api/v1/auth/me` untuk memverifikasi keabsahan token dan menarik daftar `roles` serta `permissions` terbaru dari database Laravel.
3. **Login** mengirim `client_type: "flutter"` ke `POST /api/v1/auth/login`. Password tidak pernah disimpan di memori persisten maupun `SharedPreferences`.
4. **Token Expired (`401`)**: `ApiClient` langsung membersihkan token dari secure storage dan mengarahkan pengguna kembali ke layar Login dengan pesan sesi berakhir.
5. **Logout**: Memanggil `POST /api/v1/auth/logout` untuk mencabut token aktif di database Laravel, lalu menghapus token lokal.
6. **Forgot Password**: Memanggil `POST /api/v1/auth/forgot-password` (tanpa membocorkan apakah email terdaftar atau tidak).

## Catatan Penting Google OAuth Mobile
Alur OAuth web (`/auth/google/redirect` + session cookie browser) tidak digunakan mentah-mentah di Flutter. Integrasi Google Sign-In mobile aman memerlukan plugin `google_sign_in` + endpoint penukaran ID Token khusus di backend (`POST /api/v1/auth/google/mobile`).

## Dukungan 8 Role Backend
`PermissionGuard` memetakan semua role dari [`RoleRegistry.php`](file:///c:/laragon/www/parkir_web/app/Support/Auth/RoleRegistry.php):
`super_admin`, `admin_support`, `technical_admin`, `vendor_owner`, `vendor_manager`, `parking_operator`, `finance_staff`, dan `driver`.
Akses kontrol gerbang (`open_gate`) dan transaksi tetap divalidasi oleh Laravel Policies & dinonaktifkan saat mode offline.
