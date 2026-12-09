import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../core/network/api_client.dart';
import '../../core/utils/formatters.dart';
import '../../shared/models/models.dart';
import '../../shared/services/notification_service.dart';
import '../../shared/services/parking_service.dart';
import '../../shared/services/payment_service.dart';
import '../../shared/services/reservation_service.dart';
import '../../shared/services/vehicle_service.dart';
import '../../shared/widgets/common_widgets.dart';
import '../auth/auth_provider.dart';
import '../parking/gate_qr_scanner_screen.dart';
import 'home_shell.dart';

class DriverDashboardScreen extends StatefulWidget {
  const DriverDashboardScreen({super.key});

  @override
  State<DriverDashboardScreen> createState() => _DriverDashboardScreenState();
}

class _DriverDashboardScreenState extends State<DriverDashboardScreen> {
  List<ParkingSessionModel> _active = const [];
  List<ParkingSessionModel> _history = const [];
  List<VehicleModel> _vehicles = const [];
  List<ReservationModel> _reservations = const [];
  List<PaymentModel> _payments = const [];
  int _unreadCount = 0;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final client = context.read<ApiClient>();
    setState(() {
      _loading = true;
      _error = null;
    });

    try {
      final results = await Future.wait([
        ParkingService(client).listActiveSessions(),
        ParkingService(client).listDriverSessionHistory(),
        VehicleService(client).listVehicles(),
        ReservationService(client).listReservations(),
        PaymentService(client).listPayments(),
        NotificationService(client).fetchUnreadCount(),
      ]);

      if (mounted) {
        setState(() {
          _active = results[0] as List<ParkingSessionModel>;
          _history = results[1] as List<ParkingSessionModel>;
          _vehicles = results[2] as List<VehicleModel>;
          _reservations = results[3] as List<ReservationModel>;
          _payments = results[4] as List<PaymentModel>;
          _unreadCount = results[5] as int;
        });
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _navigateTo(String id) {
    HomeShellScope.maybeOf(context)?.onSelectDestination(id);
  }

  @override
  Widget build(BuildContext context) {
    if (_loading && _vehicles.isEmpty && _active.isEmpty) {
      return const Center(
        child: NusaPark3DLoader(label: 'Menyiapkan dashboard parkir Anda...'),
      );
    }
    if (_error != null && _vehicles.isEmpty && _active.isEmpty) {
      return ErrorStateView(message: _error!, onRetry: _load);
    }

    final userName = context.watch<AuthProvider>().user?.name ?? 'Driver';
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final muted = isDark ? const Color(0xFF94A3B8) : const Color(0xFF475569);

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          StaggeredFadeSlide(
            index: 0,
            child: GlassHeroBanner(
              badge: _active.isNotEmpty ? 'SEDANG PARKIR (${_active.length})' : 'SIAP MASUK GATE IOT',
              title: 'Halo, $userName!',
              subtitle: _active.isNotEmpty
                  ? 'Anda memiliki ${_active.length} sesi parkir aktif. Pantau durasi atau buka tiket QR kapan saja.'
                  : 'Tap tombol di bawah untuk membuka palang gate ESP32 otomatis atau cek lokasi parkir terdekat.',
              imageAsset: 'assets/animations/splash/frame_12.png',
              actions: [
                FilledButton.icon(
                  style: FilledButton.styleFrom(
                    backgroundColor: const Color(0xFF10B981),
                    foregroundColor: Colors.white,
                    minimumSize: const Size(48, 40),
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                  ),
                  onPressed: () async {
                    await Navigator.of(context).push(
                      MaterialPageRoute(builder: (_) => const GateQrScannerScreen()),
                    );
                    if (mounted) _load();
                  },
                  icon: const Icon(Icons.qr_code_scanner, size: 18),
                  label: const Text('Scan QR Gate'),
                ),
                OutlinedButton.icon(
                  style: OutlinedButton.styleFrom(
                    foregroundColor: Colors.white,
                    side: BorderSide(color: Colors.white.withValues(alpha: 0.35)),
                    minimumSize: const Size(48, 40),
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                  ),
                  onPressed: () => _navigateTo('parking'),
                  icon: const Icon(Icons.sensor_door_outlined, size: 17),
                  label: const Text('Buka Manual'),
                ),
                OutlinedButton.icon(
                  style: OutlinedButton.styleFrom(
                    foregroundColor: Colors.white,
                    side: BorderSide(color: Colors.white.withValues(alpha: 0.35)),
                    minimumSize: const Size(48, 40),
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                  ),
                  onPressed: () => _navigateTo('locations'),
                  icon: const Icon(Icons.map_outlined, size: 17),
                  label: const Text('Peta Lokasi'),
                ),
                OutlinedButton.icon(
                  style: OutlinedButton.styleFrom(
                    foregroundColor: Colors.white,
                    side: BorderSide(color: Colors.white.withValues(alpha: 0.35)),
                    minimumSize: const Size(48, 40),
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                  ),
                  onPressed: () => _navigateTo('reservations'),
                  icon: const Icon(Icons.event_available_outlined, size: 17),
                  label: const Text('Reservasi'),
                ),
                OutlinedButton.icon(
                  style: OutlinedButton.styleFrom(
                    foregroundColor: Colors.white,
                    side: BorderSide(color: Colors.white.withValues(alpha: 0.35)),
                    minimumSize: const Size(48, 40),
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                  ),
                  onPressed: () => _navigateTo('payments'),
                  icon: const Icon(Icons.receipt_long_outlined, size: 17),
                  label: const Text('Tagihan'),
                ),
              ],
            ),
          ),
          GridView.count(
            crossAxisCount: MediaQuery.of(context).size.width > 640 ? 4 : 2,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            mainAxisSpacing: 8,
            crossAxisSpacing: 10,
            childAspectRatio: 1.45,
            children: [
              StaggeredFadeSlide(
                index: 1,
                child: KpiCard(
                  title: 'Parkir Aktif',
                  value: '${_active.length}',
                  icon: Icons.local_parking,
                  accent: const Color(0xFF10B981),
                  subtitle: 'Lihat sesi',
                  onTap: () => _navigateTo('parking'),
                ),
              ),
              StaggeredFadeSlide(
                index: 2,
                child: KpiCard(
                  title: 'Kendaraan Saya',
                  value: '${_vehicles.length}',
                  icon: Icons.directions_car,
                  subtitle: 'Kelola',
                  onTap: () => _navigateTo('vehicles'),
                ),
              ),
              StaggeredFadeSlide(
                index: 3,
                child: KpiCard(
                  title: 'Reservasi',
                  value: '${_reservations.length}',
                  icon: Icons.event_available,
                  subtitle: 'Lihat jadwal',
                  onTap: () => _navigateTo('reservations'),
                ),
              ),
              StaggeredFadeSlide(
                index: 4,
                child: KpiCard(
                  title: 'Notifikasi Baru',
                  value: '$_unreadCount',
                  icon: Icons.notifications_active_outlined,
                  accent: const Color(0xFFF59E0B),
                  subtitle: 'Buka inbox',
                  onTap: () => _navigateTo('notifications'),
                ),
              ),
            ],
          ),
          const SizedBox(height: 14),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(
                'Status Parkir Aktif',
                style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w800),
              ),
              TextButton(
                onPressed: () => _navigateTo('parking'),
                child: const Text('Buka Semua'),
              ),
            ],
          ),
          const SizedBox(height: 6),
          if (_active.isEmpty)
            StaggeredFadeSlide(
              index: 5,
              child: InteractiveGlassCard(
                onTap: () => _navigateTo('parking'),
                child: Row(
                  children: [
                    Container(
                      width: 42,
                      height: 42,
                      decoration: BoxDecoration(
                        color: const Color(0xFF10B981).withValues(alpha: 0.12),
                        borderRadius: BorderRadius.circular(12),
                      ),
                      alignment: Alignment.center,
                      child: const Icon(Icons.qr_code_2, color: Color(0xFF10B981)),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text(
                            'Tidak ada kendaraan sedang parkir saat ini.',
                            style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            'Ketuk di sini untuk membuka palang masuk parkir via aplikasi.',
                            style: TextStyle(fontSize: 12, color: muted),
                          ),
                        ],
                      ),
                    ),
                    const Icon(Icons.chevron_right),
                  ],
                ),
              ),
            )
          else
            ..._active.asMap().entries.map((entry) {
              final s = entry.value;
              return StaggeredFadeSlide(
                index: 5 + entry.key,
                child: InteractiveGlassCard(
                  accentColor: const Color(0xFF10B981),
                  onTap: () => _navigateTo('parking'),
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                  child: Row(
                    children: [
                      Container(
                        width: 42,
                        height: 42,
                        decoration: BoxDecoration(
                          color: const Color(0xFF10B981).withValues(alpha: 0.14),
                          borderRadius: BorderRadius.circular(12),
                        ),
                        alignment: Alignment.center,
                        child: const Icon(Icons.local_parking, color: Color(0xFF10B981)),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              '${s.plateNumber} — ${s.locationName ?? "Lokasi"}',
                              style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 13.5),
                            ),
                            const SizedBox(height: 3),
                            Text(
                              'Masuk: ${Formatters.dateTime(s.enteredAt)}',
                              style: TextStyle(fontSize: 12, color: muted),
                            ),
                          ],
                        ),
                      ),
                      StatusPill(status: s.status),
                    ],
                  ),
                ),
              );
            }),
          const SizedBox(height: 12),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Expanded(
                child: Text(
                  'Pembayaran & Riwayat (${_payments.length} Pembayaran • ${_history.length} Sesi)',
                  style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w800),
                ),
              ),
              TextButton(
                onPressed: () => _navigateTo('payments'),
                child: const Text('Tagihan'),
              ),
            ],
          ),
          const SizedBox(height: 6),
          if (_payments.isEmpty)
            InteractiveGlassCard(
              child: Text(
                'Belum ada tagihan atau riwayat pembayaran.',
                style: TextStyle(fontSize: 13, color: muted),
              ),
            )
          else
            ..._payments.take(4).toList().asMap().entries.map((entry) {
              final p = entry.value;
              return StaggeredFadeSlide(
                index: 6 + entry.key,
                child: InteractiveGlassCard(
                  onTap: () => _navigateTo('payments'),
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                  child: Row(
                    children: [
                      Container(
                        width: 40,
                        height: 40,
                        decoration: BoxDecoration(
                          color: const Color(0xFF2563EB).withValues(alpha: 0.12),
                          borderRadius: BorderRadius.circular(12),
                        ),
                        alignment: Alignment.center,
                        child: const Icon(Icons.receipt_long_outlined, color: Color(0xFF2563EB), size: 20),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(p.paymentReference, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                            Text(Formatters.currency(p.amount), style: TextStyle(fontSize: 12, color: muted)),
                          ],
                        ),
                      ),
                      StatusPill(status: p.status),
                    ],
                  ),
                ),
              );
            }),
        ],
      ),
    );
  }
}
