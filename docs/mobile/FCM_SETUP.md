# Panduan Setup Firebase Cloud Messaging (FCM) — NusaPark Mobile (Phase 12)

## Status Saat Ini
Repository ini belum menyertakan kredensial Firebase (`google-services.json`, Service Account JSON, maupun paket `firebase_messaging`). Oleh karena itu, [`NotificationService`](file:///c:/laragon/www/parkir_web/mobile/lib/shared/services/notification_service.dart) menggunakan `UnconfiguredFcmAdapter` secara jujur dan menyinkronkan notifikasi menggunakan **HTTP Polling (`15s`)** melalui `/api/v1/notifications`.

## Langkah Aktivasi FCM di Lingkungan Produksi
1. **Firebase Console**: Buat project Firebase dan daftarkan Android Application ID `id.nusapark.mobile`. Unduh `google-services.json` ke `mobile/android/app/google-services.json` (jangan commit kredensial privat ke repo publik).
2. **Tambahkan Dependency Flutter**:
   - Tambahkan `firebase_core` & `firebase_messaging` di `mobile/pubspec.yaml`.
   - Aktifkan Google Services Gradle plugin di `mobile/android/`.
3. **Backend Laravel**:
   - Buat endpoint registrasi FCM device token (`POST /api/v1/notifications/devices`) serta channel driver `NotificationPreference::push_enabled` pada `NotificationEngineService`.
4. **Implementasi Adapter**:
   - Implementasikan `PushNotificationAdapter` nyata dengan `FirebaseMessaging.instance.getToken()` dan handler `onMessage` / `onMessageOpenedApp`.
