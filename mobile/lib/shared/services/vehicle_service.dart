import '../../core/network/api_client.dart';
import '../models/models.dart';

class VehicleService {
  final ApiClient client;
  const VehicleService(this.client);

  Future<List<VehicleModel>> listVehicles() async {
    final res = await client.get('/vehicles', query: {'per_page': 50});
    final rows = res['data'] as List<dynamic>? ?? const [];
    return rows
        .whereType<Map<String, dynamic>>()
        .map(VehicleModel.fromJson)
        .toList();
  }

  Future<VehicleModel> createVehicle({
    required String plateNumber,
    required String vehicleType,
    String? brand,
    String? model,
    String? color,
    bool isDefault = false,
  }) async {
    final res = await client.post(
      '/vehicles',
      body: {
        'plate_number': plateNumber.trim().toUpperCase(),
        'vehicle_type': vehicleType,
        if (brand != null && brand.isNotEmpty) 'brand': brand.trim(),
        if (model != null && model.isNotEmpty) 'model': model.trim(),
        if (color != null && color.isNotEmpty) 'color': color.trim(),
        'is_default': isDefault,
      },
    );
    return VehicleModel.fromJson(res['data'] as Map<String, dynamic>);
  }

  Future<VehicleModel> updateVehicle(
    int id, {
    required String plateNumber,
    required String vehicleType,
    String? brand,
    String? model,
  }) async {
    final res = await client.put(
      '/vehicles/$id',
      body: {
        'plate_number': plateNumber.trim().toUpperCase(),
        'vehicle_type': vehicleType,
        if (brand != null && brand.isNotEmpty) 'brand': brand.trim(),
        if (model != null && model.isNotEmpty) 'model': model.trim(),
      },
    );
    return VehicleModel.fromJson(res['data'] as Map<String, dynamic>);
  }

  Future<void> setDefaultVehicle(int id) async {
    await client.patch('/vehicles/$id/default');
  }

  Future<void> deleteVehicle(int id) async {
    await client.delete('/vehicles/$id');
  }
}
