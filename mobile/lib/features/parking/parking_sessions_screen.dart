import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../core/network/api_client.dart';
import '../../core/utils/formatters.dart';
import '../../shared/models/models.dart';
import '../../shared/services/parking_service.dart';
import '../../shared/services/reservation_service.dart';
import '../../shared/services/vehicle_service.dart';
import '../../shared/widgets/common_widgets.dart';
import 'gate_qr_scanner_screen.dart';
import 'parking_floor_plan_screen.dart';

class ParkingSessionsScreen extends StatefulWidget {
  const ParkingSessionsScreen({super.key});

  @override
  State<ParkingSessionsScreen> createState() => _ParkingSessionsScreenState();
}

class _ParkingSessionsScreenState extends State<ParkingSessionsScreen> {
  List<ParkingSessionModel> _active = const [];
  List<ParkingSessionModel> _history = const [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final svc = ParkingService(context.read<ApiClient>());
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final active = await svc.listActiveSessions();
      final history = await svc.listDriverSessionHistory();
      if (mounted) {
        setState(() {
          _active = active;
          _history = history;
        });
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _openTapEntrySheet() async {
    final client = context.read<ApiClient>();
    List<ParkingLocationModel> locations = const [];
    List<VehicleModel> vehicles = const [];

    try {
      final res = await Future.wait([
        ReservationService(client).searchLocations(availableOnly: true),
        VehicleService(client).listVehicles(),
      ]);
      locations = res[0] as List<ParkingLocationModel>;
      vehicles = res[1] as List<VehicleModel>;
    } on ApiException catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
      }
      return;
    }

    if (!mounted) return;
    if (locations.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Belum ada lokasi parkir yang tersedia.')),
      );
      return;
    }

    ParkingLocationModel selectedLoc = locations.first;
    VehicleModel? selectedVehicle = vehicles.isNotEmpty
        ? vehicles.firstWhere((v) => v.isDefault, orElse: () => vehicles.first)
        : null;
    final plateController = TextEditingController(text: selectedVehicle?.plateNumber ?? '');
    List<Map<String, dynamic>> gates = const [];
    int? selectedGateId;
    bool loadingGates = true;
    bool submitting = false;

    Future<void> fetchGates(int locId, StateSetter setModal) async {
      setModal(() => loadingGates = true);
      try {
        final g = await ParkingService(client).listLocationEntryGates(locId);
        setModal(() {
          gates = g;
          selectedGateId = g.isNotEmpty ? (g.first['id'] as num).toInt() : null;
          loadingGates = false;
        });
      } catch (_) {
        setModal(() {
          gates = const [];
          selectedGateId = null;
          loadingGates = false;
        });
      }
    }

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModal) {
          if (loadingGates && gates.isEmpty) {
            Future.microtask(() => fetchGates(selectedLoc.id, setModal));
          }
          return Padding(
            padding: EdgeInsets.only(
              left: 20,
              right: 20,
              bottom: MediaQuery.of(ctx).viewInsets.bottom + 24,
              top: 8,
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Text(
                  'Masuk Parkir & Buka Palang',
                  style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800),
                ),
                const SizedBox(height: 4),
                const Text(
                  'Pilih lokasi & gate untuk mengirim perintah buka palang 90° ke IoT ESP32.',
                  style: TextStyle(fontSize: 12.5, color: Colors.grey),
                ),
                const SizedBox(height: 16),
                DropdownButtonFormField<int>(
                  initialValue: selectedLoc.id,
                  decoration: const InputDecoration(
                    labelText: 'Lokasi Parkir',
                  ),
                  items: locations
                      .map((l) => DropdownMenuItem(
                            value: l.id,
                            child: Text('${l.name} (${l.availableSlots} slot)'),
                          ))
                      .toList(),
                  onChanged: (val) {
                    if (val == null) return;
                    final loc = locations.firstWhere((l) => l.id == val);
                    setModal(() => selectedLoc = loc);
                    fetchGates(loc.id, setModal);
                  },
                ),
                const SizedBox(height: 12),
                if (loadingGates)
                  const LinearProgressIndicator()
                else if (gates.isNotEmpty)
                  DropdownButtonFormField<int>(
                    initialValue: selectedGateId,
                    decoration: const InputDecoration(
                      labelText: 'Gate Masuk',
                    ),
                    items: gates
                        .map((g) => DropdownMenuItem(
                              value: (g['id'] as num).toInt(),
                              child: Text('${g['name'] ?? g['code']} (${g['code']})'),
                            ))
                        .toList(),
                    onChanged: (val) => setModal(() => selectedGateId = val),
                  ),
                const SizedBox(height: 12),
                if (vehicles.isNotEmpty)
                  DropdownButtonFormField<int>(
                    initialValue: selectedVehicle?.id,
                    decoration: const InputDecoration(
                      labelText: 'Kendaraan Terdaftar',
                    ),
                    items: vehicles
                        .map((v) => DropdownMenuItem(
                              value: v.id,
                              child: Text('${v.plateNumber} (${v.vehicleType})'),
                            ))
                        .toList(),
                    onChanged: (val) {
                      final v = vehicles.firstWhere((e) => e.id == val);
                      setModal(() {
                        selectedVehicle = v;
                        plateController.text = v.plateNumber;
                      });
                    },
                  )
                else
                  TextField(
                    controller: plateController,
                    textCapitalization: TextCapitalization.characters,
                    decoration: const InputDecoration(
                      labelText: 'Nomor Plat Kendaraan',
                      hintText: 'Contoh: B 1234 XYZ',
                    ),
                  ),
                const SizedBox(height: 18),
                FilledButton.icon(
                  onPressed: submitting
                      ? null
                      : () async {
                          setModal(() => submitting = true);
                          try {
                            final data = await ParkingService(client).driverTapEntry(
                              locationId: selectedLoc.id,
                              entryGateId: selectedGateId,
                              vehicleId: selectedVehicle?.id,
                              plateNumber: selectedVehicle == null ? plateController.text : null,
                            );
                            if (!ctx.mounted) return;
                            Navigator.pop(ctx);
                            await Navigator.of(context).push(
                              MaterialPageRoute(
                                builder: (_) => ParkingFloorPlanScreen(entryData: data),
                              ),
                            );
                            if (mounted) _load();
                          } on ApiException catch (e) {
                            setModal(() => submitting = false);
                            if (ctx.mounted) {
                              ScaffoldMessenger.of(ctx).showSnackBar(
                                SnackBar(content: Text(e.message)),
                              );
                            }
                          }
                        },
                  icon: submitting
                      ? const SizedBox(
                          width: 18,
                          height: 18,
                          child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                        )
                      : const Icon(Icons.qr_code_2),
                  label: Text(submitting ? 'Mengirim Perintah...' : 'Tap-to-Open & Ambil Tiket'),
                ),
              ],
            ),
          );
        },
      ),
    );
  }

  Future<void> _openQrScanner() async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => const GateQrScannerScreen()),
    );
    if (mounted) _load();
  }

  Future<void> _showEstimate(ParkingSessionModel session) async {
    try {
      final est = await ParkingService(context.read<ApiClient>()).estimateSessionFee(session.id);
      if (!mounted) return;
      showDialog<void>(
        context: context,
        builder: (_) => AlertDialog(
          title: Text('Detail Sesi ${session.sessionCode}'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('Plat: ${session.plateNumber}', style: const TextStyle(fontWeight: FontWeight.w700)),
              const SizedBox(height: 4),
              Text('Lokasi: ${session.locationName ?? "—"}'),
              Text('Masuk: ${Formatters.dateTime(session.enteredAt)}'),
              const SizedBox(height: 6),
              Text(
                'Estimasi Tarif Backend: ${Formatters.currency((est["total_fee"] as num?) ?? session.totalFee)}',
                style: const TextStyle(fontWeight: FontWeight.w700, color: Color(0xFF2563EB)),
              ),
              const SizedBox(height: 8),
              const Text(
                'Catatan: Perhitungan tarif final ditentukan sepenuhnya oleh Laravel Pricing Engine.',
                style: TextStyle(fontSize: 11, color: Colors.grey),
              ),
            ],
          ),
          actions: [TextButton(onPressed: () => Navigator.pop(context), child: const Text('Tutup'))],
        ),
      );
    } on ApiException catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading && _active.isEmpty && _history.isEmpty) {
      return const Center(
        child: NusaPark3DLoader(label: 'Memuat sesi & gerbang IoT...'),
      );
    }
    if (_error != null && _active.isEmpty && _history.isEmpty) {
      return ErrorStateView(message: _error!, onRetry: _load);
    }

    final isDark = Theme.of(context).brightness == Brightness.dark;
    final muted = isDark ? const Color(0xFF94A3B8) : const Color(0xFF475569);

    return Scaffold(
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _openQrScanner,
        icon: const Icon(Icons.qr_code_scanner),
        label: const Text('Scan QR Gate'),
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 92),
          children: [
            StaggeredFadeSlide(
              index: 0,
              child: GlassHeroBanner(
                badge: 'SCAN QR LCD • SERVO 90° • DENAH PARKIR',
                title: 'Scan QR di LCD Gate ESP32',
                subtitle: '1. Scan QR di layar LCD  →  2. ACC & Denah Slot muncul  →  3. Palang 90° terbuka & tutup otomatis.',
                imageAsset: 'assets/animations/splash/frame_08.png',
                actions: [
                  FilledButton.icon(
                    style: FilledButton.styleFrom(
                      backgroundColor: const Color(0xFF10B981),
                      foregroundColor: Colors.white,
                      minimumSize: const Size(48, 42),
                    ),
                    onPressed: _openQrScanner,
                    icon: const Icon(Icons.qr_code_scanner, size: 18),
                    label: const Text('Scan QR Gate'),
                  ),
                  OutlinedButton.icon(
                    style: OutlinedButton.styleFrom(
                      foregroundColor: Colors.white,
                      side: BorderSide(color: Colors.white.withValues(alpha: 0.35)),
                      minimumSize: const Size(48, 42),
                    ),
                    onPressed: _openTapEntrySheet,
                    icon: const Icon(Icons.sensor_door_outlined, size: 18),
                    label: const Text('Pilih Manual'),
                  ),
                ],
              ),
            ),
            if (_active.isEmpty && _history.isEmpty)
              EmptyStateView(
                title: 'Belum Ada Sesi Parkir',
                subtitle: 'Scan QR Code pada layar LCD gate ESP32 untuk masuk parkir dan melihat denah slot.',
                icon: Icons.qr_code_scanner,
                actionLabel: 'Scan QR Gate Sekarang',
                actionIcon: Icons.qr_code_scanner,
                onAction: _openQrScanner,
              )
            else ...[
              if (_active.isNotEmpty) ...[
                const Text('Sesi Parkir Aktif', style: TextStyle(fontWeight: FontWeight.w800)),
                const SizedBox(height: 8),
                ..._active.asMap().entries.map((entry) {
                  final s = entry.value;
                  return StaggeredFadeSlide(
                    index: 1 + entry.key,
                    child: InteractiveGlassCard(
                      accentColor: const Color(0xFF10B981),
                      onTap: () => _showEstimate(s),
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
                            child: const Icon(Icons.directions_car_filled, color: Color(0xFF10B981)),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text('${s.plateNumber} • ${s.sessionCode}', style: const TextStyle(fontWeight: FontWeight.w800)),
                                const SizedBox(height: 3),
                                Text(
                                  '${s.locationName ?? "—"} • Masuk: ${Formatters.dateTime(s.enteredAt)}',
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
              ],
              const Text('Riwayat Parkir', style: TextStyle(fontWeight: FontWeight.w800)),
              const SizedBox(height: 8),
              if (_history.isEmpty)
                InteractiveGlassCard(
                  child: Text('Belum ada riwayat sesi selesai.', style: TextStyle(color: muted)),
                )
              else
                ..._history.asMap().entries.map((entry) {
                  final s = entry.value;
                  return StaggeredFadeSlide(
                    index: 2 + entry.key,
                    child: InteractiveGlassCard(
                      onTap: () => _showEstimate(s),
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
                            child: const Icon(Icons.history, color: Color(0xFF2563EB)),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text('${s.plateNumber} • ${Formatters.currency(s.totalFee)}', style: const TextStyle(fontWeight: FontWeight.w800)),
                                const SizedBox(height: 2),
                                Text(
                                  '${s.locationName ?? "—"} • ${Formatters.dateTime(s.enteredAt)}',
                                  style: TextStyle(fontSize: 12, color: muted),
                                ),
                              ],
                            ),
                          ),
                          StatusPill(status: s.paymentStatus),
                        ],
                      ),
                    ),
                  );
                }),
            ],
          ],
        ),
      ),
    );
  }
}
