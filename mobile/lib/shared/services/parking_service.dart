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
}
