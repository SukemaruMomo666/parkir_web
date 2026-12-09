import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../core/network/api_client.dart';
import '../../shared/models/models.dart';
import '../../shared/services/vehicle_service.dart';
import '../../shared/widgets/common_widgets.dart';

class VehiclesScreen extends StatefulWidget {
  const VehiclesScreen({super.key});

  @override
  State<VehiclesScreen> createState() => _VehiclesScreenState();
}

class _VehiclesScreenState extends State<VehiclesScreen> {
  List<VehicleModel> _vehicles = const [];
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
      final list = await VehicleService(client).listVehicles();
      if (mounted) setState(() => _vehicles = list);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _openForm({VehicleModel? existing}) async {
    final plateCtrl = TextEditingController(text: existing?.plateNumber ?? '');
    final brandCtrl = TextEditingController(text: existing?.brand ?? '');
    String vType = existing?.vehicleType ?? 'car';

    final saved = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) => AlertDialog(
          title: Text(existing == null ? 'Tambah Kendaraan' : 'Edit Kendaraan'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(
                controller: plateCtrl,
                textCapitalization: TextCapitalization.characters,
                decoration: const InputDecoration(labelText: 'Nomor Polisi'),
              ),
              const SizedBox(height: 10),
              DropdownButtonFormField<String>(
                initialValue: vType,
                decoration: const InputDecoration(labelText: 'Jenis Kendaraan'),
                items: const [
                  DropdownMenuItem(value: 'car', child: Text('Mobil')),
                  DropdownMenuItem(value: 'motorcycle', child: Text('Motor')),
                ],
                onChanged: (v) {
                  if (v != null) setModalState(() => vType = v);
                },
              ),
              const SizedBox(height: 10),
              TextField(
                controller: brandCtrl,
                decoration: const InputDecoration(labelText: 'Merek (Opsional)'),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: const Text('Batal')),
            FilledButton(
              onPressed: () {
                if (plateCtrl.text.trim().length < 3) return;
                Navigator.of(ctx).pop(true);
              },
              child: const Text('Simpan'),
            ),
          ],
        ),
      ),
    );

    if (saved != true || !mounted) return;
    final svc = VehicleService(context.read<ApiClient>());
    try {
      if (existing == null) {
        await svc.createVehicle(plateNumber: plateCtrl.text, vehicleType: vType, brand: brandCtrl.text);
      } else {
        await svc.updateVehicle(existing.id, plateNumber: plateCtrl.text, vehicleType: vType, brand: brandCtrl.text);
      }
      await _load();
    } on ApiException catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final muted = isDark ? const Color(0xFF94A3B8) : const Color(0xFF475569);

    return Scaffold(
      body: _loading && _vehicles.isEmpty
          ? const Center(child: NusaPark3DLoader(label: 'Memuat daftar kendaraan...'))
          : _error != null && _vehicles.isEmpty
              ? ErrorStateView(message: _error!, onRetry: _load)
              : _vehicles.isEmpty
                  ? EmptyStateView(
                      title: 'Belum Ada Kendaraan Terdaftar',
                      subtitle: 'Tambahkan kendaraan agar proses Tap-to-Open gate, reservasi, dan ANPR lebih cepat.',
                      icon: Icons.directions_car_outlined,
                      actionLabel: 'Tambah Kendaraan',
                      actionIcon: Icons.add,
                      onAction: () => _openForm(),
                    )
                  : RefreshIndicator(
                      onRefresh: _load,
                      child: ListView.builder(
                        padding: const EdgeInsets.fromLTRB(16, 16, 16, 88),
                        itemCount: _vehicles.length,
                        itemBuilder: (context, idx) {
                          final v = _vehicles[idx];
                          final isMoto = v.vehicleType.toLowerCase() == 'motorcycle';
                          return StaggeredFadeSlide(
                            index: idx,
                            child: InteractiveGlassCard(
                              accentColor: v.isDefault ? const Color(0xFF10B981) : null,
                              onTap: () => _openForm(existing: v),
                              child: Row(
                                children: [
                                  Container(
                                    width: 44,
                                    height: 44,
                                    decoration: BoxDecoration(
                                      color: Theme.of(context).colorScheme.primary.withValues(alpha: 0.12),
                                      borderRadius: BorderRadius.circular(12),
                                    ),
                                    alignment: Alignment.center,
                                    child: Icon(
                                      isMoto ? Icons.two_wheeler : Icons.directions_car_filled_outlined,
                                      color: Theme.of(context).colorScheme.primary,
                                    ),
                                  ),
                                  const SizedBox(width: 12),
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(v.plateNumber, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 14.5)),
                                        const SizedBox(height: 2),
                                        Text(
                                          '${v.vehicleType.toUpperCase()} ${v.brand ?? ""} ${v.model ?? ""}'.trim(),
                                          style: TextStyle(fontSize: 12, color: muted),
                                        ),
                                      ],
                                    ),
                                  ),
                                  if (v.isDefault)
                                    const StatusPill(status: 'active')
                                  else
                                    TextButton(
                                      onPressed: () async {
                                        await VehicleService(context.read<ApiClient>()).setDefaultVehicle(v.id);
                                        await _load();
                                      },
                                      child: const Text('Jadikan Utama'),
                                    ),
                                  IconButton(
                                    tooltip: 'Edit kendaraan',
                                    icon: const Icon(Icons.edit_outlined, size: 18),
                                    onPressed: () => _openForm(existing: v),
                                  ),
                                ],
                              ),
                            ),
                          );
                        },
                      ),
                    ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _openForm(),
        icon: const Icon(Icons.add),
        label: const Text('Tambah'),
      ),
    );
  }
}
