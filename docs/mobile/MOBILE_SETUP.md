# Panduan Setup & Menjalankan NusaPark Mobile (Phase 12)

## Prasyarat
- **Flutter Stable SDK** (`3.47.1` / Dart `3.13.1` terverifikasi di host).
- **Android Studio / Android SDK & Emulator atau perangkat fisik via ADB**.
- **Backend Laravel 13 NusaPark** berjalan dan dapat dijangkau jaringan (`http://10.0.2.2:8000/api/v1` dari Android Emulator ke host localhost).

## Menjalankan Aplikasi di Mode Development
```bash
cd mobile
flutter pub get
flutter analyze
flutter test
flutter run
```

## Konfigurasi URL API per Lingkungan
- **Development (Android Emulator)**: `http://10.0.2.2:8000/api/v1` (default di [`app_config.dart`](file:///c:/laragon/www/parkir_web/mobile/lib/core/config/app_config.dart)).
- **Development (Perangkat Fisik di Wi-Fi yang sama)**: ubah sementara melalui layar **Login** atau **Profil → Environment Backend** ke IP LAN server Laravel.
- **Production**: wajib menggunakan `https://` (`AppConfig.isSecureProductionUrl` menolak skema HTTP non-TLS di mode production).
