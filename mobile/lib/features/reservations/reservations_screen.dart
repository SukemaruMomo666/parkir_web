import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:qr_flutter/qr_flutter.dart';

import '../../core/network/api_client.dart';
import '../../core/utils/formatters.dart';
import '../../shared/models/models.dart';
import '../../shared/services/reservation_service.dart';
import '../../shared/services/vehicle_service.dart';
import '../../shared/widgets/common_widgets.dart';

class ReservationsScreen extends StatefulWidget {
  const ReservationsScreen({super.key});

  @override
  State<ReservationsScreen> createState() => _ReservationsScreenState();
}

class _ReservationsScreenState extends State<ReservationsScreen> {
  List<ReservationModel> _reservations = const [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final list = await ReservationService(context.read<ApiClient>()).listReservations();
      if (mounted) setState(() => _reservations = list);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _showQrDialog(ReservationModel r) {
    showDialog<void>(
      context: context,
      builder: (_) => AlertDialog(
        title: Text('Tiket QR ${r.reservationCode}'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (r.qrPayload != null && r.qrPayload!.isNotEmpty)
              SizedBox(
                width: 200,
                height: 200,
                child: QrImageView(data: r.qrPayload!, version: QrVersions.auto),
              )
            else
              const Text(
                'QR Check-in diterbitkan setelah pembayaran terverifikasi oleh backend.',
                textAlign: TextAlign.center,
              ),
            const SizedBox(height: 10),
            Text('${r.locationName ?? "Lokasi"} • Plat: ${r.plateNumber}'),
            Text('Status: ${r.status.toUpperCase()}', style: const TextStyle(fontSize: 12, color: Colors.grey)),
          ],
        ),
        actions: [TextButton(onPressed: () => Navigator.pop(context), child: const Text('Tutup'))],
      ),
    );
  }

  Future<void> _openCreateDialog() async {
    final client = context.read<ApiClient>();
    List<ParkingLocationModel> locs = const [];
    List<VehicleModel> vehicles = const [];
    try {
      locs = await ReservationService(client).searchLocations(availableOnly: true);
      vehicles = await VehicleService(client).listVehicles();
    } catch (_) {}

    if (!mounted) return;
    if (locs.isEmpty || vehicles.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Pastikan Anda memiliki kendaraan terdaftar dan lokasi tersedia.')),
      );
      return;
    }

    int selectedLocId = locs.first.id;
    int selectedVehId = vehicles.first.id;
    int duration = 2;

    final created = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) => AlertDialog(
          title: const Text('Buat Reservasi Parkir'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<int>(
                initialValue: selectedLocId,
                decoration: const InputDecoration(labelText: 'Lokasi', border: OutlineInputBorder()),
                items: locs.map((l) => DropdownMenuItem(value: l.id, child: Text('${l.name} (${l.availableSlots} slot)'))).toList(),
                onChanged: (v) {
                  if (v != null) setModalState(() => selectedLocId = v);
                },
              ),
              const SizedBox(height: 10),
              DropdownButtonFormField<int>(
                initialValue: selectedVehId,
                decoration: const InputDecoration(labelText: 'Kendaraan', border: OutlineInputBorder()),
                items: vehicles.map((v) => DropdownMenuItem(value: v.id, child: Text(v.plateNumber))).toList(),
                onChanged: (v) {
                  if (v != null) setModalState(() => selectedVehId = v);
                },
              ),
              const SizedBox(height: 10),
              DropdownButtonFormField<int>(
                initialValue: duration,
                decoration: const InputDecoration(labelText: 'Durasi (Jam)', border: OutlineInputBorder()),
                items: const [1, 2, 3, 4, 6].map((h) => DropdownMenuItem(value: h, child: Text('$h Jam'))).toList(),
                onChanged: (v) {
                  if (v != null) setModalState(() => duration = v);
                },
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Batal')),
            FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Pesan')),
          ],
        ),
      ),
    );

    if (created != true || !mounted) return;
    final tomorrow = DateTime.now().add(const Duration(days: 1));
    final dateStr = '${tomorrow.year}-${tomorrow.month.toString().padLeft(2, "0")}-${tomorrow.day.toString().padLeft(2, "0")}';

    try {
      await ReservationService(client).createReservation(
        locationId: selectedLocId,
        vehicleId: selectedVehId,
        scheduledDate: dateStr,
        arrivalTime: '10:00',
        durationHours: duration,
      );
      await _load();
    } on ApiException catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: _loading && _reservations.isEmpty
          ? const Center(child: CircularProgressIndicator())
          : _error != null && _reservations.isEmpty
              ? ErrorStateView(message: _error!, onRetry: _load)
              : _reservations.isEmpty
                  ? const EmptyStateView(title: 'Belum Ada Reservasi', subtitle: 'Tekan tombol + untuk membuat reservasi slot parkir.')
                  : RefreshIndicator(
                      onRefresh: _load,
                      child: ListView.builder(
                        padding: const EdgeInsets.all(16),
                        itemCount: _reservations.length,
                        itemBuilder: (context, idx) {
                          final r = _reservations[idx];
                          return Card(
                            child: ListTile(
                              title: Text('${r.reservationCode} • ${r.plateNumber}', style: const TextStyle(fontWeight: FontWeight.w800)),
                              subtitle: Text(
                                '${r.locationName ?? "—"} ${r.slotCode != null ? "(Slot ${r.slotCode})" : ""}\n${Formatters.dateTime(r.scheduledStartAt)} • ${Formatters.currency(r.totalAmount)}',
                                style: const TextStyle(fontSize: 12),
                              ),
                              isThreeLine: true,
                              trailing: Column(
                                mainAxisAlignment: MainAxisAlignment.center,
                                children: [
                                  StatusPill(status: r.status),
                                  const SizedBox(height: 4),
                                  const Text('QR', style: TextStyle(fontSize: 11, color: Color(0xFF2563EB), fontWeight: FontWeight.bold)),
                                ],
                              ),
                              onTap: () => _showQrDialog(r),
                            ),
                          );
                        },
                      ),
                    ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _openCreateDialog,
        icon: const Icon(Icons.add),
        label: const Text('Reservasi'),
      ),
    );
  }
}
