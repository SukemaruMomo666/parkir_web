# NusaPark Mobile Application Release Guide (Flutter Android)

## 1. Konfigurasi Signing & Keamanan
- [`mobile/android/app/build.gradle.kts`](file:///c:/laragon/www/parkir_web/mobile/android/app/build.gradle.kts) sudah mendukung **release keystore signing kondisional** melalui file `mobile/android/key.properties` (lihat template [`mobile/android/key.properties.example`](file:///c:/laragon/www/parkir_web/mobile/android/key.properties.example)).
- `.gitignore` melindungi `*.jks`, `*.keystore`, `/mobile/android/key.properties`, dan `/mobile/android/app/google-services.json` agar **tidak pernah masuk ke repository Git**.
- Aplikasi wajib dibuild dengan `APP_ENV=production` dan `API_BASE_URL=https://api.<domain-anda>/api/v1` (HTTP cleartext ditolak pada profil production di [app_config.dart](file:///c:/laragon/www/parkir_web/mobile/lib/core/config/app_config.dart)).
- Token disimpan menggunakan `FlutterSecureStorage` (Android Keystore).

## 2. Pembuatan Upload Keystore (Satu Kali di Mesin Build Aman)
```powershell
keytool -genkey -v -keystore nusapark-release.jks -keyalg RSA -keysize 2048 -validity 10000 -alias nusapark_release
```
Simpan keystore di luar folder Git atau di path yang aman, lalu salin `key.properties.example` menjadi `mobile/android/key.properties`.

## 3. Build APK Testing & AAB Play Store
*Catatan Infrastruktur Build*: Android SDK harus berada pada path tanpa spasi (mis. `C:\Android\Sdk`) dan mesin build memerlukan akses jaringan Maven/Google (`dl.google.com`).
```powershell
cd mobile
flutter pub get
flutter analyze
flutter test

# APK Pengujian Internal (Staging/Prod)
flutter build apk --release `
  --dart-define=APP_ENV=production `
  --dart-define=API_BASE_URL=https://api.<domain-anda>/api/v1

# Android App Bundle (.aab) untuk Google Play Console
flutter build appbundle --release `
  --dart-define=APP_ENV=production `
  --dart-define=API_BASE_URL=https://api.<domain-anda>/api/v1
```
- Jika FCM push diaktifkan di masa depan, tambahkan `google-services.json` resmi Firebase ke `mobile/android/app/` dan selesaikan endpoint `POST /api/v1/notifications/devices` pada Laravel.
