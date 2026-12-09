import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:qr_flutter/qr_flutter.dart';

import '../../core/network/api_client.dart';
import '../../shared/services/reservation_service.dart';
import '../../shared/widgets/common_widgets.dart';

class ParkingFloorPlanScreen extends StatefulWidget {
  final Map<String, dynamic> entryData;

  const ParkingFloorPlanScreen({super.key, required this.entryData});

  @override
  State<ParkingFloorPlanScreen> createState() => _ParkingFloorPlanScreenState();
}

class _ParkingFloorPlanScreenState extends State<ParkingFloorPlanScreen> {
  Map<String, dynamic> _availability = const {};
  bool _loadingMap = true;

  Map<String, dynamic> get _session =>
      (widget.entryData['session'] as Map<String, dynamic>?) ?? const {};
  Map<String, dynamic> get _ticket =>
      (widget.entryData['ticket'] as Map<String, dynamic>?) ?? const {};
  Map<String, dynamic>? get _openCommand =>
      widget.entryData['open_command'] as Map<String, dynamic>?;

  @override
  void initState() {
    super.initState();
    _loadFloorPlan();
  }

  Future<void> _loadFloorPlan() async {
    final locationId = (_session['location_id'] as num?)?.toInt();
    if (locationId == null) {
      setState(() => _loadingMap = false);
      return;
    }
    try {
      final data = await ReservationService(context.read<ApiClient>())
          .getLocationAvailability(locationId);
      if (mounted) {
        setState(() {
          _availability = data;
          _loadingMap = false;
        });
      }
    } catch (_) {
      if (mounted) setState(() => _loadingMap = false);
    }
  }

  List<_SlotTileData> _buildSlots() {
    final assignedSlot = (_session['parking_slot'] as Map<String, dynamic>?)?['slot_code']?.toString();
    final areas = _availability['areas'] as List<dynamic>? ?? const [];
    final extracted = <_SlotTileData>[];

    for (final area in areas.whereType<Map<String, dynamic>>()) {
      final slots = area['slots'] as List<dynamic>? ?? const [];
      for (final s in slots.whereType<Map<String, dynamic>>()) {
        final code = (s['slot_code'] ?? s['code'] ?? 'S').toString();
        final status = (s['occupancy_status'] ?? 'available').toString().toLowerCase();
        extracted.add(_SlotTileData(
          code: code,
          isYours: assignedSlot != null && code == assignedSlot,
          isOccupied: status == 'occupied' && code != assignedSlot,
        ));
      }
    }

    if (extracted.isNotEmpty) return extracted.take(12).toList();

    // Fallback denah visual jika API availability hanya mengembalikan ringkasan angka
    final summary = _availability['summary'] as Map<String, dynamic>? ?? const {};
    final total = ((summary['total_slots'] as num?)?.toInt() ?? 8).clamp(4, 12);
    final available = ((summary['available_slots'] as num?)?.toInt() ?? 6).clamp(1, total);
    final occupiedCount = total - available;
    final targetCode = assignedSlot ?? 'A-01';

    return List.generate(total, (i) {
      final code = 'A-${(i + 1).toString().padLeft(2, '0')}';
      final isYours = code == targetCode || (assignedSlot == null && i == 0);
      final isOccupied = !isYours && i >= (total - occupiedCount);
      return _SlotTileData(code: code, isYours: isYours, isOccupied: isOccupied);
    });
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final muted = isDark ? const Color(0xFF94A3B8) : const Color(0xFF475569);
    final locationName = (_session['location'] as Map<String, dynamic>?)?['name']?.toString() ??
        'Lokasi Parkir';
    final areaName = (_session['parking_area'] as Map<String, dynamic>?)?['name']?.toString() ??
        'Area Utama';
    final assignedSlot = (_session['parking_slot'] as Map<String, dynamic>?)?['slot_code']?.toString() ??
        'A-01';
    final plate = _session['plate_number']?.toString() ?? '—';
    final qrPayload = (_ticket['qr_payload'] ??
            _ticket['ticket_number'] ??
            _session['session_code'] ??
            'NUSAPARK')
        .toString();
    final slots = _buildSlots();

    return Scaffold(
      appBar: AppBar(
        title: const Text('ACC Masuk & Denah Parkir', style: TextStyle(fontWeight: FontWeight.w800)),
      ),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          StaggeredFadeSlide(
            index: 0,
            child: GlassHeroBanner(
              badge: _openCommand != null
                  ? 'ESP32 COMMAND #${_openCommand!['id']} • TERKIRIM'
                  : 'SESI PARKIR AKTIF',
              title: 'Palang Terbuka (90°)!',
              subtitle: 'Silakan masuk ke $locationName ($areaName). Palang akan tertutup otomatis ke 0° setelah melewati sensor magnet.',
              imageAsset: 'assets/animations/splash/frame_15.png',
            ),
          ),
          StaggeredFadeSlide(
            index: 1,
            child: InteractiveGlassCard(
              accentColor: const Color(0xFF10B981),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Denah Slot Parkir ($areaName)',
                            style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            'Slot diarahkan untuk $plate: $assignedSlot',
                            style: const TextStyle(
                              fontSize: 12.5,
                              fontWeight: FontWeight.w700,
                              color: Color(0xFF10B981),
                            ),
                          ),
                        ],
                      ),
                      const StatusPill(status: 'active'),
                    ],
                  ),
                  const SizedBox(height: 14),
                  if (_loadingMap)
                    const Padding(
                      padding: EdgeInsets.symmetric(vertical: 20),
                      child: Center(child: NusaPark3DLoader(size: 64, label: 'Memuat denah slot...')),
                    )
                  else ...[
                    Container(
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: isDark ? const Color(0xFF020617) : const Color(0xFFF1F5F9),
                        borderRadius: BorderRadius.circular(16),
                        border: Border.all(
                          color: isDark ? const Color(0xFF1E293B) : const Color(0xFFCBD5E1),
                        ),
                      ),
                      child: Column(
                        children: [
                          GridView.builder(
                            shrinkWrap: true,
                            physics: const NeverScrollableScrollPhysics(),
                            itemCount: slots.length,
                            gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                              crossAxisCount: 4,
                              mainAxisSpacing: 8,
                              crossAxisSpacing: 8,
                              childAspectRatio: 1.05,
                            ),
                            itemBuilder: (_, idx) {
                              final s = slots[idx];
                              final bg = s.isYours
                                  ? const Color(0xFF10B981)
                                  : s.isOccupied
                                      ? const Color(0xFFEF4444).withValues(alpha: 0.16)
                                      : (isDark ? const Color(0xFF0F172A) : Colors.white);
                              final border = s.isYours
                                  ? const Color(0xFF34D399)
                                  : s.isOccupied
                                      ? const Color(0xFFEF4444).withValues(alpha: 0.45)
                                      : const Color(0xFF38BDF8).withValues(alpha: 0.45);
                              final fg = s.isYours
                                  ? Colors.white
                                  : s.isOccupied
                                      ? const Color(0xFFEF4444)
                                      : (isDark ? Colors.white : const Color(0xFF0F172A));

                              return Container(
                                decoration: BoxDecoration(
                                  color: bg,
                                  borderRadius: BorderRadius.circular(12),
                                  border: Border.all(color: border, width: s.isYours ? 2 : 1),
                                ),
                                child: Column(
                                  mainAxisAlignment: MainAxisAlignment.center,
                                  children: [
                                    Icon(
                                      s.isYours
                                          ? Icons.directions_car_filled
                                          : s.isOccupied
                                              ? Icons.block
                                              : Icons.local_parking,
                                      size: 18,
                                      color: fg,
                                    ),
                                    const SizedBox(height: 3),
                                    Text(
                                      s.code,
                                      style: TextStyle(
                                        fontSize: 11,
                                        fontWeight: FontWeight.w800,
                                        color: fg,
                                      ),
                                    ),
                                  ],
                                ),
                              );
                            },
                          ),
                          const SizedBox(height: 12),
                          Container(
                            width: double.infinity,
                            padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 12),
                            decoration: BoxDecoration(
                              color: const Color(0xFF2563EB).withValues(alpha: 0.12),
                              borderRadius: BorderRadius.circular(10),
                              border: Border.all(color: const Color(0xFF2563EB).withValues(alpha: 0.35)),
                            ),
                            child: const Row(
                              mainAxisAlignment: MainAxisAlignment.center,
                              children: [
                                Icon(Icons.arrow_upward_rounded, size: 16, color: Color(0xFF2563EB)),
                                SizedBox(width: 6),
                                Text(
                                  'JALUR MASUK DARI GERBANG (ESP32)',
                                  style: TextStyle(
                                    fontSize: 11,
                                    fontWeight: FontWeight.w800,
                                    color: Color(0xFF2563EB),
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 10),
                    Wrap(
                      spacing: 14,
                      runSpacing: 6,
                      children: [
                        _legendDot(const Color(0xFF10B981), 'Slot Anda ($assignedSlot)', muted),
                        _legendDot(const Color(0xFF38BDF8), 'Tersedia', muted),
                        _legendDot(const Color(0xFFEF4444), 'Terisi', muted),
                      ],
                    ),
                  ],
                ],
              ),
            ),
          ),
          StaggeredFadeSlide(
            index: 2,
            child: InteractiveGlassCard(
              child: Row(
                children: [
                  Container(
                    padding: const EdgeInsets.all(8),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: const Color(0xFFE2E8F0)),
                    ),
                    child: QrImageView(data: qrPayload, size: 92),
                  ),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text('Tiket Keluar Parkir', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 14)),
                        const SizedBox(height: 4),
                        Text('Kode: ${_ticket['ticket_number'] ?? _session['session_code'] ?? '—'}', style: TextStyle(fontSize: 12, color: muted)),
                        Text('Kendaraan: $plate', style: TextStyle(fontSize: 12, color: muted)),
                        const SizedBox(height: 6),
                        Text('Simpan QR ini untuk proses keluar/pembayaran.', style: TextStyle(fontSize: 11, color: muted)),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 8),
          FilledButton.icon(
            onPressed: () => Navigator.of(context).pop(true),
            icon: const Icon(Icons.check_circle_outline),
            label: const Text('Selesai & Kembali'),
          ),
        ],
      ),
    );
  }

  Widget _legendDot(Color color, String label, Color textColor) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(width: 10, height: 10, decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(3))),
        const SizedBox(width: 5),
        Text(label, style: TextStyle(fontSize: 11.5, color: textColor, fontWeight: FontWeight.w600)),
      ],
    );
  }
}

class _SlotTileData {
  final String code;
  final bool isYours;
  final bool isOccupied;
  const _SlotTileData({required this.code, required this.isYours, required this.isOccupied});
}
