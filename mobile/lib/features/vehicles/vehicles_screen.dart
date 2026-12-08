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
                decoration: const InputDecoration(labelText: 'Nomor Polisi', border: OutlineInputBorder()),
              ),
              const SizedBox(height: 10),
              DropdownButtonFormField<String>(
                initialValue: vType,
                decoration: const InputDecoration(labelText: 'Jenis Kendaraan', border: OutlineInputBorder()),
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
                decoration: const InputDecoration(labelText: 'Merek (Opsional)', border: OutlineInputBorder()),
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
    return Scaffold(
      body: _loading && _vehicles.isEmpty
          ? const Center(child: CircularProgressIndicator())
          : _error != null && _vehicles.isEmpty
              ? ErrorStateView(message: _error!, onRetry: _load)
              : _vehicles.isEmpty
                  ? const EmptyStateView(
                      title: 'Belum Ada Kendaraan Terdaftar',
                      subtitle: 'Tambahkan kendaraan untuk mempermudah reservasi & ANPR.',
                    )
                  : RefreshIndicator(
                      onRefresh: _load,
                      child: ListView.builder(
                        padding: const EdgeInsets.all(16),
                        itemCount: _vehicles.length,
                        itemBuilder: (context, idx) {
                          final v = _vehicles[idx];
                          return Card(
                            child: ListTile(
                              title: Text(v.plateNumber, style: const TextStyle(fontWeight: FontWeight.w800)),
                              subtitle: Text('${v.vehicleType.toUpperCase()} ${v.brand ?? ""} ${v.model ?? ""}'),
                              trailing: Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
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
