# Arsitektur Aplikasi Mobile — NusaPark Mobile (Phase 12)

## Ringkasan Sistem
**NusaPark Mobile** dibangun dengan **Flutter (`3.47.1`) & Dart (`3.13.1`)**, Material 3, dan state management `provider`, terpisah di direktori [`mobile/`](file:///c:/laragon/www/parkir_web/mobile/pubspec.yaml) dan terhubung langsung ke backend Laravel 13 melalui REST API V1 (`/api/v1/*`).

## Struktur Modular
```text
mobile/lib/
  core/
    config/app_config.dart          # Pemisahan Development & Production (HTTPS check)
    network/api_client.dart         # Centralized HTTP Client, Bearer interceptor, retry GET, offline detection
    security/token_storage.dart     # FlutterSecureStorage (Android Keystore)
    security/permission_guard.dart  # Matriks 8 role & permission backend
    theme/app_theme.dart            # Material 3 Light & Dark tema NusaPark
    utils/formatters.dart
  features/
    auth/                           # Splash, Login, ForgotPassword, AuthProvider, SettingsProvider
    dashboard/                      # HomeShell (role-based NavigationBar + Drawer), AdminDashboard, DriverDashboard
    devices/                        # DeviceListScreen, DeviceDetailScreen
    gates/                          # GateMonitoringScreen (konfirmasi + alasan manual)
    anpr/                           # AnprMonitoringScreen (verifikasi & koreksi plat)
    vehicles/                       # VehiclesScreen (CRUD & kendaraan utama)
    parking/                        # ParkingSessionsScreen (estimasi biaya dari backend)
    reservations/                   # LocationMapScreen (OpenStreetMap), ReservationsScreen + QR
    payments/                       # PaymentsScreen (status pending/paid/failed/expired dari server)
    notifications/                  # NotificationsScreen (9 kategori + FCM adapter)
    technician/                     # TechnicianModeScreen (diagnosa & catatan audit)
    profile/                        # ProfileScreen (role, tema, environment, logout)
  shared/
    models/models.dart
    services/                       # 11 service modular (AuthService .. TechnicianService)
    widgets/common_widgets.dart     # StatusPill, KpiCard, EmptyStateView, ErrorStateView, OfflineBanner
  main.dart
```
