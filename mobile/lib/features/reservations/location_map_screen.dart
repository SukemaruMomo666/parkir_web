import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/network/api_client.dart';
import '../../core/utils/formatters.dart';
import '../../shared/models/models.dart';
import '../../shared/services/reservation_service.dart';
import '../../shared/widgets/common_widgets.dart';

class LocationMapScreen extends StatefulWidget {
  const LocationMapScreen({super.key});

  @override
  State<LocationMapScreen> createState() => _LocationMapScreenState();
}

class _LocationMapScreenState extends State<LocationMapScreen> {
  List<ParkingLocationModel> _locations = const [];
  String _query = '';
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
      final list = await ReservationService(context.read<ApiClient>()).searchLocations(
        q: _query.trim().isEmpty ? null : _query.trim(),
      );
      if (mounted) setState(() => _locations = list);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _navigateToLocation(ParkingLocationModel loc) async {
    if (loc.latitude == null || loc.longitude == null) return;
    final uri = Uri.parse(
      'https://www.openstreetmap.org/?mlat=${loc.latitude}&mlon=${loc.longitude}#map=17/${loc.latitude}/${loc.longitude}',
    );
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }

  @override
  Widget build(BuildContext context) {
    final firstWithCoords = _locations.where((l) => l.latitude != null && l.longitude != null).firstOrNull;
    final center = firstWithCoords != null
        ? LatLng(firstWithCoords.latitude!, firstWithCoords.longitude!)
        : const LatLng(-6.2088, 106.8456);

    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.all(12),
          child: TextField(
            decoration: const InputDecoration(
              hintText: 'Cari lokasi atau kota parkir...',
              isDense: true,
              prefixIcon: Icon(Icons.search),
              border: OutlineInputBorder(),
            ),
            onSubmitted: (v) {
              _query = v;
              _load();
            },
          ),
        ),
        SizedBox(
          height: 190,
          child: FlutterMap(
            options: MapOptions(initialCenter: center, initialZoom: 12),
            children: [
              TileLayer(
                urlTemplate: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
                userAgentPackageName: 'id.nusapark.mobile',
              ),
              MarkerLayer(
                markers: _locations
                    .where((l) => l.latitude != null && l.longitude != null)
                    .map((l) => Marker(
                          point: LatLng(l.latitude!, l.longitude!),
                          width: 36,
                          height: 36,
                          child: Tooltip(
                            message: '${l.name} (${l.availableSlots} tersedia)',
                            child: const Icon(Icons.location_pin, color: Color(0xFF2563EB), size: 32),
                          ),
                        ))
                    .toList(),
              ),
            ],
          ),
        ),
        Expanded(
          child: _loading && _locations.isEmpty
              ? const Center(child: CircularProgressIndicator())
              : _error != null && _locations.isEmpty
                  ? ErrorStateView(message: _error!, onRetry: _load)
                  : _locations.isEmpty
                      ? const EmptyStateView(title: 'Lokasi Tidak Ditemukan', subtitle: 'Coba kata kunci kota atau nama lokasi lain.')
                      : RefreshIndicator(
                          onRefresh: _load,
                          child: ListView.builder(
                            padding: const EdgeInsets.all(12),
                            itemCount: _locations.length,
                            itemBuilder: (context, idx) {
                              final loc = _locations[idx];
                              return Card(
                                child: ListTile(
                                  title: Text(loc.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                                  subtitle: Text(
                                    '${loc.address}, ${loc.city}\nSlot Tersedia: ${loc.availableSlots}/${loc.totalCapacity} • Mulai ${Formatters.currency(loc.baseFee)}',
                                    style: const TextStyle(fontSize: 12),
                                  ),
                                  isThreeLine: true,
                                  trailing: loc.latitude != null
                                      ? IconButton(
                                          icon: const Icon(Icons.directions_outlined, color: Color(0xFF2563EB)),
                                          onPressed: () => _navigateToLocation(loc),
                                        )
                                      : null,
                                ),
                              );
                            },
                          ),
                        ),
        ),
      ],
    );
  }
}
