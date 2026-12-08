# Panduan Build & Rilis Android APK/AAB — NusaPark Mobile (Phase 12)

## Verifikasi Build Android
Perintah verifikasi sebelum merilis APK:
```bash
cd mobile
flutter pub get
flutter analyze
flutter test
flutter build apk --debug
```

## Build Release APK / App Bundle (Production)
1. Pastikan [`app_config.dart`](file:///c:/laragon/www/parkir_web/mobile/lib/core/config/app_config.dart) menggunakan `AppEnvironment.production` dan endpoint `https://...` yang valid.
2. Konfigurasikan signing key Android (`android/key.properties` dan keystore `.jks` — jangan pernah commit file `.jks` atau password keystore ke Git).
3. Jalankan build rilis:
   ```bash
   flutter build apk --release
   flutter build appbundle --release
   ```
   Artefak hasil build berada di:
   - `mobile/build/app/outputs/flutter-apk/app-release.apk`
   - `mobile/build/app/outputs/bundle/release/app-release.aab`
