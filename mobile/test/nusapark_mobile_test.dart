import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:provider/provider.dart';

import 'package:nusapark_mobile/core/config/app_config.dart';
import 'package:nusapark_mobile/core/network/api_client.dart';
import 'package:nusapark_mobile/core/security/token_storage.dart';
import 'package:nusapark_mobile/features/auth/auth_provider.dart';
import 'package:nusapark_mobile/features/auth/settings_provider.dart';
import 'package:nusapark_mobile/features/dashboard/home_shell.dart';
import 'package:nusapark_mobile/main.dart';
import 'package:nusapark_mobile/shared/models/models.dart';
import 'package:nusapark_mobile/shared/services/auth_service.dart';
import 'package:nusapark_mobile/shared/services/device_service.dart';
import 'package:nusapark_mobile/shared/services/notification_service.dart';
import 'package:nusapark_mobile/shared/services/parking_service.dart';
import 'package:nusapark_mobile/shared/services/payment_service.dart';
import 'package:nusapark_mobile/shared/services/reservation_service.dart';

http.Response _json(Object body, [int status = 200]) {
  return http.Response(
    jsonEncode(body),
    status,
    headers: {'content-type': 'application/json'},
  );
}

Map<String, dynamic> get _adminUserJson => {
      'id': 1,
      'name': 'Raka Super Admin',
      'email': 'admin@nusapark.id',
      'role': 'Super Admin',
      'roles': ['super_admin'],
      'permissions': [
        'view_platform_dashboard',
        'manage_platform_iot',
        'manage_iot_devices',
        'manage_gates',
        'open_gate',
        'manage_parking_sessions',
        'view_transactions',
      ],
      'active_vendor_id': null,
    };

Map<String, dynamic> get _driverUserJson => {
      'id': 10,
      'name': 'Budi Driver',
      'email': 'driver@nusapark.id',
      'role': 'Driver',
      'roles': ['driver'],
      'permissions': [
        'manage_own_vehicles',
        'search_locations',
        'create_reservations',
        'view_own_sessions',
        'view_own_transactions',
        'make_payments',
        'view_own_notifications',
      ],
      'active_vendor_id': null,
    };

Widget _wrapShell({
  required ApiClient client,
  required AuthUser user,
  String? initialSection,
}) {
  final settings = SettingsProvider();
  final auth = AuthProvider(apiClient: client, authService: AuthService(client));
  // Bootstrap synchronously with mocked /auth/me by pre-saving token and calling bootstrap in test or logging in
  return MultiProvider(
    providers: [
      ChangeNotifierProvider<SettingsProvider>.value(value: settings),
      Provider<ApiClient>.value(value: client),
      ChangeNotifierProvider<AuthProvider>.value(value: auth),
    ],
    child: MaterialApp(
      home: FutureBuilder(
        future: auth.bootstrap(),
        builder: (ctx, snap) {
          if (snap.connectionState != ConnectionState.done) {
            return const Scaffold(body: Center(child: CircularProgressIndicator()));
          }
          return HomeShell(initialDestinationId: initialSection);
        },
      ),
    ),
  );
}

void main() {
  testWidgets('01. Login saves token to secure storage and routes Admin to AdminDashboard', (tester) async {
    final storage = InMemoryTokenStorage();
    final mockHttp = MockClient((req) async {
      if (req.url.path.endsWith('/auth/login')) {
        return _json({
          'status': 'success',
          'data': {'user': _adminUserJson, 'token': 'mob-token-abc'},
        });
      }
      if (req.url.path.endsWith('/control-center/overview')) {
        return _json({
          'status': 'success',
          'data': {
            'kpis': {
              'total_locations': 8,
              'total_gates': 16,
              'total_devices': 20,
              'devices_online': 18,
              'devices_offline': 2,
              'devices_maintenance': 0,
              'gates_active': 15,
              'gates_faulty': 1,
              'active_vehicles_parked': 64,
              'transactions_today': 210,
              'revenue_today': 3200000,
              'system_errors_24h': 1,
            },
            'recent_activities': [],
          },
        });
      }
      return _json({'status': 'success', 'data': []});
    });

    final client = ApiClient(tokenStorage: storage, httpClient: mockHttp);
    await tester.pumpWidget(NusaParkMobileApp(tokenStorage: storage, apiClientOverride: client));
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('login-identifier-field')), 'admin@nusapark.id');
    await tester.enterText(find.byKey(const Key('login-password-field')), 'password123');
    await tester.tap(find.byKey(const Key('login-submit-button')));
    await tester.pumpAndSettle();

    expect(await storage.loadToken(), 'mob-token-abc');
    expect(find.text('Perangkat Online'), findsOneWidget);
    expect(find.text('64'), findsOneWidget);
  });

  testWidgets('02. Logout revokes backend token and clears secure storage', (tester) async {
    final storage = InMemoryTokenStorage();
    await storage.saveToken('token-to-revoke');
    bool logoutCalled = false;

    final mockHttp = MockClient((req) async {
      if (req.url.path.endsWith('/auth/me')) {
        return _json({'status': 'success', 'data': {'user': _driverUserJson}});
      }
      if (req.url.path.endsWith('/auth/logout')) {
        logoutCalled = true;
        return _json({'status': 'success', 'message': 'Logged out'});
      }
      if (req.url.path.endsWith('/notifications/unread-count')) {
        return _json({'status': 'success', 'data': {'unread_count': 0}});
      }
      return _json({'status': 'success', 'data': []});
    });

    final client = ApiClient(tokenStorage: storage, httpClient: mockHttp);
    await tester.pumpWidget(NusaParkMobileApp(tokenStorage: storage, apiClientOverride: client));
    await tester.pumpAndSettle();

    // Open Drawer and tap Profil
    await tester.tap(find.byIcon(Icons.menu));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Profil'));
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('logout-button')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Logout').last);
    await tester.pumpAndSettle();

    expect(logoutCalled, isTrue);
    expect(await storage.loadToken(), isNull);
    expect(find.byKey(const Key('login-submit-button')), findsOneWidget);
  });

  testWidgets('03. Expired token (401) returns user to Login with clear message', (tester) async {
    final storage = InMemoryTokenStorage();
    await storage.saveToken('expired-tok');

    final mockHttp = MockClient((req) async {
      return _json({'status': 'error', 'message': 'Token kedaluwarsa'}, 401);
    });

    final client = ApiClient(tokenStorage: storage, httpClient: mockHttp);
    await tester.pumpWidget(NusaParkMobileApp(tokenStorage: storage, apiClientOverride: client));
    await tester.pumpAndSettle();

    expect(await storage.loadToken(), isNull);
    expect(find.textContaining('Sesi berakhir'), findsOneWidget);
  });

  testWidgets('04. Role-based navigation hides admin IoT menus from Driver and shows Vehicle/Reservation', (tester) async {
    final storage = InMemoryTokenStorage();
    await storage.saveToken('drv-tok');

    final mockHttp = MockClient((req) async {
      if (req.url.path.endsWith('/auth/me')) {
        return _json({'status': 'success', 'data': {'user': _driverUserJson}});
      }
      if (req.url.path.endsWith('/notifications/unread-count')) {
        return _json({'status': 'success', 'data': {'unread_count': 2}});
      }
      return _json({'status': 'success', 'data': []});
    });

    final client = ApiClient(tokenStorage: storage, httpClient: mockHttp);
    await tester.pumpWidget(NusaParkMobileApp(tokenStorage: storage, apiClientOverride: client));
    await tester.pumpAndSettle();

    expect(find.text('Parkir Aktif'), findsOneWidget);
    expect(find.text('Kendaraan Saya'), findsOneWidget);
    expect(find.text('Perangkat IoT'), findsNothing);
    expect(find.text('Mode Teknisi'), findsNothing);
  });

  testWidgets('05. Gate command requires confirmation dialog + reason and displays pending status', (tester) async {
    final storage = InMemoryTokenStorage();
    await storage.saveToken('adm-tok');

    final mockHttp = MockClient((req) async {
      if (req.url.path.endsWith('/auth/me')) {
        return _json({'status': 'success', 'data': {'user': _adminUserJson}});
      }
      if (req.url.path.endsWith('/control-center/gates')) {
        return _json({
          'status': 'success',
          'data': [
            {
              'id': 7,
              'gate_code': 'GT-07',
              'gate_name': 'Gate Selatan 07',
              'direction': 'entry',
              'operational_status': 'operational',
              'location_name': 'Sudirman Hub',
              'components': {
                'esp32_status': 'online',
                'servo_status': 'closed',
                'camera_status': 'online',
                'sensor_status': 'reported',
              },
              'latest_command': null,
              'recent_sessions': [],
            }
          ],
        });
      }
      if (req.url.path.endsWith('/gates/7/commands')) {
        return _json({
          'status': 'success',
          'data': {
            'id': 55,
            'command_type': 'OPEN_GATE',
            'status': 'pending',
            'reason': 'Darurat ambulans',
          },
        });
      }
      return _json({'status': 'success', 'data': []});
    });

    final client = ApiClient(tokenStorage: storage, httpClient: mockHttp);
    await tester.pumpWidget(_wrapShell(
      client: client,
      user: AuthUser.fromJson(_adminUserJson),
      initialSection: 'gates',
    ));
    await tester.pumpAndSettle();

    expect(find.text('Gate Selatan 07 (GT-07)'), findsOneWidget);
    await tester.tap(find.text('Open Gate'));
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('gate-reason-input')), 'Darurat ambulans');
    await tester.tap(find.byType(CheckboxListTile));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('gate-confirm-submit')));
    await tester.pumpAndSettle();

    expect(find.textContaining('status: pending'), findsOneWidget);
  });

  testWidgets('06. Offline SocketException displays OfflineBanner cleanly without crashing', (tester) async {
    final storage = InMemoryTokenStorage();
    await storage.saveToken('off-tok');

    final mockHttp = MockClient((req) async {
      if (req.url.path.endsWith('/auth/me')) {
        return _json({'status': 'success', 'data': {'user': _adminUserJson}});
      }
      throw const SocketException('No route to host');
    });

    final client = ApiClient(tokenStorage: storage, httpClient: mockHttp);
    await tester.pumpWidget(NusaParkMobileApp(tokenStorage: storage, apiClientOverride: client));
    await tester.pumpAndSettle();

    expect(find.textContaining('Mode Offline'), findsOneWidget);
  });

  test('07. API integration covers Bearer header, Device detail, Parking session, Reservation, Payment & Notification', () async {
    final storage = InMemoryTokenStorage();
    await storage.saveToken('unit-tok-xyz');

    final mockHttp = MockClient((req) async {
      expect(req.headers['Authorization'], 'Bearer unit-tok-xyz');
      if (req.url.path.endsWith('/iot/devices')) {
        return _json({
          'status': 'success',
          'data': [
            {
              'id': 3,
              'device_code': 'ESP32-CAM-03',
              'device_name': 'Gate Cam 3',
              'device_type': 'anpr_camera',
              'serial_number': 'SN-03',
              'connection_status': 'online',
              'operational_status': 'active',
            }
          ],
        });
      }
      if (req.url.path.endsWith('/iot/devices/3')) {
        return _json({
          'status': 'success',
          'data': {
            'device': {
              'id': 3,
              'device_code': 'ESP32-CAM-03',
              'device_name': 'Gate Cam 3',
              'device_type': 'anpr_camera',
              'serial_number': 'SN-03',
              'connection_status': 'online',
              'operational_status': 'active',
            },
            'latest_telemetry': [],
            'recent_logs': [],
          },
        });
      }
      if (req.url.path.endsWith('/control-center/devices/3/commands')) {
        return _json({'status': 'success', 'data': []});
      }
      if (req.url.path.endsWith('/driver/sessions')) {
        return _json({
          'status': 'success',
          'data': [
            {
              'id': 12,
              'session_code': 'SES-012',
              'plate_number': 'B 1234 MOB',
              'vehicle_type': 'car',
              'status': 'completed',
              'payment_status': 'paid',
              'total_fee': 15000,
            }
          ],
        });
      }
      if (req.url.path.endsWith('/reservations')) {
        return _json({
          'status': 'success',
          'data': [
            {
              'id': 8,
              'reservation_code': 'RSV-008',
              'status': 'confirmed',
              'payment_status': 'paid',
              'plate_number': 'B 1234 MOB',
              'total_amount': 12000,
              'qr_payload': 'nusapark://reservation/signed.token',
            }
          ],
        });
      }
      if (req.url.path.endsWith('/payments')) {
        return _json({
          'status': 'success',
          'data': [
            {
              'id': 20,
              'payment_reference': 'PAY-020',
              'amount': 15000,
              'status': 'pending',
              'gateway_provider': 'sandbox',
              'verified_by_webhook': false,
            }
          ],
        });
      }
      if (req.url.path.endsWith('/notifications')) {
        return _json({
          'status': 'success',
          'data': [
            {
              'id': 41,
              'category': 'iot',
              'priority': 'warning',
              'title': 'IoT Device Offline',
              'message': 'ESP32 offline',
              'is_read': false,
            }
          ],
        });
      }
      if (req.url.path.endsWith('/notifications/41/read')) {
        return _json({'status': 'success'});
      }
      if (req.url.path.endsWith('/notifications/read-all')) {
        return _json({'status': 'success'});
      }
      return _json({'status': 'error', 'message': 'Server failure'}, 500);
    });

    final client = ApiClient(
      tokenStorage: storage,
      httpClient: mockHttp,
      config: const AppConfig(environment: AppEnvironment.production, prodApiBaseUrl: 'https://api.nusapark.id/api/v1'),
    );

    final devices = await DeviceService(client).listDevices();
    expect(devices.single.deviceCode, 'ESP32-CAM-03');
    final detail = await DeviceService(client).getDeviceDetail(3);
    expect(detail.device.id, 3);

    final sessions = await ParkingService(client).listDriverSessionHistory();
    expect(sessions.single.totalFee, 15000);

    final reservations = await ReservationService(client).listReservations();
    expect(reservations.single.qrPayload, 'nusapark://reservation/signed.token');

    final payments = await PaymentService(client).listPayments();
    expect(payments.single.status, 'pending');
    expect(payments.single.verifiedByWebhook, isFalse);

    final notifSvc = NotificationService(client);
    expect(notifSvc.pushAdapter.isConfigured, isFalse);
    final notifs = await notifSvc.listNotifications(category: 'iot');
    expect(notifs.single.title, 'IoT Device Offline');
    await notifSvc.markAsRead(41);
    await notifSvc.markAllRead();

    // Verify 500 error propagation cleanly throws ApiException
    await expectLater(() => client.get('/unknown-endpoint'), throwsA(isA<ApiException>()));
  });
}
