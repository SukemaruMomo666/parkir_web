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

  @override
  Widget build(BuildContext context) {
    if (_loading && _vehicles.isEmpty && _active.isEmpty) {
      return const Center(child: CircularProgressIndicator());
    }
    if (_error != null && _vehicles.isEmpty && _active.isEmpty) {
      return ErrorStateView(message: _error!, onRetry: _load);
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          GridView.count(
            crossAxisCount: 2,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            mainAxisSpacing: 10,
            crossAxisSpacing: 10,
            childAspectRatio: 1.55,
            children: [
              KpiCard(title: 'Parkir Aktif', value: '${_active.length}', icon: Icons.local_parking, accent: const Color(0xFF10B981)),
              KpiCard(title: 'Kendaraan Saya', value: '${_vehicles.length}', icon: Icons.directions_car),
              KpiCard(title: 'Reservasi', value: '${_reservations.length}', icon: Icons.event_available),
              KpiCard(title: 'Notifikasi Baru', value: '$_unreadCount', icon: Icons.notifications_active_outlined, accent: const Color(0xFFF59E0B)),
            ],
          ),
          const SizedBox(height: 16),
          Text('Status Parkir Aktif', style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: 8),
          if (_active.isEmpty)
            const Card(child: Padding(padding: EdgeInsets.all(14), child: Text('Tidak ada kendaraan sedang parkir saat ini.')))
          else
            ..._active.map((s) => Card(
                  child: ListTile(
                    title: Text('${s.plateNumber} — ${s.locationName ?? "Lokasi"}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                    subtitle: Text('Masuk: ${Formatters.dateTime(s.enteredAt)}', style: const TextStyle(fontSize: 12)),
                    trailing: StatusPill(status: s.status),
                  ),
                )),
          const SizedBox(height: 16),
          Text('Pembayaran & Riwayat (${_payments.length} Pembayaran • ${_history.length} Sesi)', style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: 8),
          if (_payments.isEmpty)
            const Card(child: Padding(padding: EdgeInsets.all(14), child: Text('Belum ada tagihan atau riwayat pembayaran.')))
          else
            ..._payments.take(4).map((p) => Card(
                  child: ListTile(
                    title: Text(p.paymentReference, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                    subtitle: Text(Formatters.currency(p.amount), style: const TextStyle(fontSize: 12)),
                    trailing: StatusPill(status: p.status),
                  ),
                )),
        ],
      ),
    );
  }
}
