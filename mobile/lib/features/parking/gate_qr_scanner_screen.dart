import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import 'package:provider/provider.dart';

import '../../core/network/api_client.dart';
import '../../shared/models/models.dart';
import '../../shared/services/parking_service.dart';
import '../../shared/services/vehicle_service.dart';
import '../../shared/widgets/common_widgets.dart';
import 'parking_floor_plan_screen.dart';

class GateQrScannerScreen extends StatefulWidget {
  const GateQrScannerScreen({super.key});

  @override
  State<GateQrScannerScreen> createState() => _GateQrScannerScreenState();
}

class _GateQrScannerScreenState extends State<GateQrScannerScreen> {
  final MobileScannerController _scannerController = MobileScannerController();
  bool _processing = false;
  String? _statusMessage;

  @override
  void dispose() {
    _scannerController.dispose();
    super.dispose();
  }

  ({int locationId, int? gateId})? _parseGateQr(String raw) {
    final trimmed = raw.trim();
    if (trimmed.isEmpty) return null;

    // Format 1: NUSAPARK:GATE:<locationId>:<gateId>
    if (trimmed.toUpperCase().startsWith('NUSAPARK:GATE:')) {
      final parts = trimmed.split(':');
      if (parts.length >= 3) {
        final locId = int.tryParse(parts[2]);
        final gateId = parts.length >= 4 ? int.tryParse(parts[3]) : null;
        if (locId != null) return (locationId: locId, gateId: gateId);
      }
    }

    // Format 2: JSON {"location_id": 1, "entry_gate_id": 1}
    if (trimmed.startsWith('{')) {
      try {
        final map = jsonDecode(trimmed) as Map<String, dynamic>;
        final locId = (map['location_id'] as num?)?.toInt();
        final gateId = (map['entry_gate_id'] as num?)?.toInt() ??
            (map['gate_id'] as num?)?.toInt();
        if (locId != null) return (locationId: locId, gateId: gateId);
      } catch (_) {}
    }

    return null;
  }

  Future<void> _handleQrCode(String raw) async {
    if (_processing) return;
    final parsed = _parseGateQr(raw);
    if (parsed == null) {
      setState(() => _statusMessage = 'QR tidak dikenali: "$raw"');
      return;
    }

    setState(() {
      _processing = true;
      _statusMessage = 'QR Terbaca! Mengirim perintah buka palang ke ESP32...';
    });

    final client = context.read<ApiClient>();
    try {
      final vehicles = await VehicleService(client).listVehicles();
      VehicleModel? defaultVeh;
      if (vehicles.isNotEmpty) {
        defaultVeh = vehicles.firstWhere((v) => v.isDefault, orElse: () => vehicles.first);
      }

      String? manualPlate;
      if (defaultVeh == null && mounted) {
        manualPlate = await _askPlateNumber();
        if (manualPlate == null || manualPlate.trim().isEmpty) {
          if (mounted) setState(() => _processing = false);
          return;
        }
      }

      final data = await ParkingService(client).driverTapEntry(
        locationId: parsed.locationId,
        entryGateId: parsed.gateId,
        vehicleId: defaultVeh?.id,
        plateNumber: manualPlate,
        entryMethod: 'qr',
      );

      if (!mounted) return;
      await Navigator.of(context).pushReplacement(
        MaterialPageRoute(
          builder: (_) => ParkingFloorPlanScreen(entryData: data),
        ),
      );
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _processing = false;
          _statusMessage = e.message;
        });
      }
    } catch (_) {
      if (mounted) {
        setState(() {
          _processing = false;
          _statusMessage = 'Gagal memproses QR Gate.';
        });
      }
    }
  }

  Future<String?> _askPlateNumber() async {
    final ctrl = TextEditingController();
    return showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Masukkan Nomor Plat'),
        content: TextField(
          controller: ctrl,
          textCapitalization: TextCapitalization.characters,
          decoration: const InputDecoration(
            labelText: 'Nomor Polisi',
            hintText: 'Contoh: B 1234 XYZ',
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Batal')),
          FilledButton(
            onPressed: () => Navigator.pop(ctx, ctrl.text),
            child: const Text('Lanjut & Buka Palang'),
          ),
        ],
      ),
    );
  }

  Future<void> _openManualQrDialog() async {
    final ctrl = TextEditingController(text: 'NUSAPARK:GATE:1:1');
    final code = await showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Input / Simulasi QR LCD ESP32'),
        content: TextField(
          controller: ctrl,
          decoration: const InputDecoration(
            labelText: 'Kode QR dari LCD ST7789',
            hintText: 'NUSAPARK:GATE:1:1',
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Batal')),
          FilledButton(
            onPressed: () => Navigator.pop(ctx, ctrl.text),
            child: const Text('Scan & Buka Palang'),
          ),
        ],
      ),
    );
    if (code != null && code.trim().isNotEmpty) {
      await _handleQrCode(code);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: const Color(0xFF020617),
      appBar: AppBar(
        backgroundColor: const Color(0xFF0F172A),
        foregroundColor: Colors.white,
        title: const Text('Scan QR di LCD Gate', style: TextStyle(fontWeight: FontWeight.w800)),
        actions: [
          IconButton(
            tooltip: 'Input Manual / Simulasi',
            onPressed: _processing ? null : _openManualQrDialog,
            icon: const Icon(Icons.keyboard_alt_outlined),
          ),
        ],
      ),
      body: Stack(
        children: [
          MobileScanner(
            controller: _scannerController,
            onDetect: (capture) {
              for (final barcode in capture.barcodes) {
                final val = barcode.rawValue;
                if (val != null && val.isNotEmpty) {
                  _handleQrCode(val);
                  break;
                }
              }
            },
            errorBuilder: (context, error, _) {
              return Center(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      const Icon(Icons.videocam_off_outlined, size: 52, color: Color(0xFF38BDF8)),
                      const SizedBox(height: 12),
                      const Text(
                        'Kamera tidak tersedia atau izin kamera belum diberikan.',
                        textAlign: TextAlign.center,
                        style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700),
                      ),
                      const SizedBox(height: 6),
                      Text(
                        'Anda tetap bisa menguji alur scan dengan tombol Simulasi Kode QR di bawah.',
                        textAlign: TextAlign.center,
                        style: TextStyle(color: Colors.white.withValues(alpha: 0.7), fontSize: 12.5),
                      ),
                    ],
                  ),
                ),
              );
            },
          ),
          Center(
            child: Container(
              width: 240,
              height: 240,
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(24),
                border: Border.all(
                  color: _processing ? const Color(0xFF10B981) : const Color(0xFF38BDF8),
                  width: 3,
                ),
              ),
            ),
          ),
          if (_processing)
            Container(
              color: Colors.black.withValues(alpha: 0.72),
              child: const Center(
                child: NusaPark3DLoader(label: 'ACC Masuk & Membuka Palang ESP32...'),
              ),
            ),
          Positioned(
            left: 16,
            right: 16,
            bottom: 24,
            child: Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: const Color(0xFF0F172A).withValues(alpha: 0.92),
                borderRadius: BorderRadius.circular(18),
                border: Border.all(color: Colors.white.withValues(alpha: 0.14)),
              ),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    _statusMessage ?? 'Arahkan kamera ke QR Code pada layar LCD ESP32.',
                    textAlign: TextAlign.center,
                    style: const TextStyle(color: Colors.white, fontSize: 12.5, fontWeight: FontWeight.w600),
                  ),
                  const SizedBox(height: 10),
                  SizedBox(
                    width: double.infinity,
                    child: OutlinedButton.icon(
                      style: OutlinedButton.styleFrom(
                        foregroundColor: Colors.white,
                        side: BorderSide(color: Colors.white.withValues(alpha: 0.35)),
                      ),
                      onPressed: _processing ? null : _openManualQrDialog,
                      icon: const Icon(Icons.qr_code_2),
                      label: const Text('Input / Simulasi QR (NUSAPARK:GATE:1:1)'),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
