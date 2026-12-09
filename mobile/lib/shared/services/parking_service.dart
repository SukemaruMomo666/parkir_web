import '../../core/network/api_client.dart';
import '../models/models.dart';

class ParkingService {
  final ApiClient client;
  const ParkingService(this.client);

  Future<List<ParkingSessionModel>> listActiveSessions() async {
    final res = await client.get('/parking-sessions/active', query: {'per_page': 20});
    final rows = res['data'] as List<dynamic>? ?? const [];
    return rows
        .whereType<Map<String, dynamic>>()
        .map(ParkingSessionModel.fromJson)
        .toList();
  }

  Future<List<ParkingSessionModel>> listDriverSessionHistory() async {
    final res = await client.get('/driver/sessions');
    final rows = res['data'] as List<dynamic>? ?? const [];
    return rows
        .whereType<Map<String, dynamic>>()
        .map(ParkingSessionModel.fromJson)
        .toList();
  }

  /// Authoritative tariff estimation comes strictly from Laravel backend.
  Future<Map<String, dynamic>> estimateSessionFee(int sessionId) async {
    final res = await client.get('/parking-sessions/$sessionId/estimate');
    return (res['data'] as Map<String, dynamic>?) ?? const {};
  }

  Future<List<Map<String, dynamic>>> listLocationEntryGates(int locationId) async {
    final res = await client.get('/driver/locations/$locationId/gates');
    final rows = res['data'] as List<dynamic>? ?? const [];
    return rows.whereType<Map<String, dynamic>>().toList();
  }

  /// Driver self-service Tap-to-Open / QR entry: creates session, issues ticket,
  /// and queues OPEN_GATE command to the ESP32 gate controller.
  Future<Map<String, dynamic>> driverTapEntry({
    required int locationId,
    int? entryGateId,
    int? vehicleId,
    String? plateNumber,
    String entryMethod = 'qr',
  }) async {
    final body = <String, dynamic>{
      'location_id': locationId,
      'entry_method': entryMethod,
      'entry_gate_id': ?entryGateId,
      'vehicle_id': ?vehicleId,
      if (plateNumber != null && plateNumber.trim().isNotEmpty) 'plate_number': plateNumber.trim().toUpperCase(),
    };
    final res = await client.post('/driver/parking-sessions/entry', body: body);
    return (res['data'] as Map<String, dynamic>?) ?? const {};
  }
}
