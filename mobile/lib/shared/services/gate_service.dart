import '../../core/network/api_client.dart';
import '../models/models.dart';

class GateService {
  final ApiClient client;
  const GateService(this.client);

  Future<List<GateControlModel>> listGates() async {
    final res = await client.get('/control-center/gates');
    final rows = res['data'] as List<dynamic>? ?? const [];
    return rows
        .whereType<Map<String, dynamic>>()
        .map(GateControlModel.fromJson)
        .toList();
  }

  Future<GateCommandModel> issueManualCommand({
    required int gateId,
    required String command,
    required String reason,
    required bool safetyAcknowledged,
  }) async {
    final res = await client.post(
      '/gates/$gateId/commands',
      body: {
        'command': command,
        'reason': reason.trim(),
        'safety_acknowledged': safetyAcknowledged,
      },
    );
    final data = res['data'] as Map<String, dynamic>;
    final cmdMap = data['command'] is Map<String, dynamic>
        ? data['command'] as Map<String, dynamic>
        : data;
    return GateCommandModel.fromJson(cmdMap);
  }
}
