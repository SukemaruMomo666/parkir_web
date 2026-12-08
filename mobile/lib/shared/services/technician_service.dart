import '../../core/network/api_client.dart';
import '../models/models.dart';

class TechnicianService {
  final ApiClient client;
  const TechnicianService(this.client);

  Future<RemoteSupportPayload> getDeviceDiagnostics(int deviceId) async {
    final res = await client.get('/control-center/remote-support/devices/$deviceId');
    final data = res['data'] as Map<String, dynamic>;
    return RemoteSupportPayload(
      device: IoTDeviceModel.fromJson(data['device'] as Map<String, dynamic>),
      errorHistory: (data['error_history'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .toList(),
      commandHistory: (data['command_history'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(GateCommandModel.fromJson)
          .toList(),
      technicianNotes: (data['technician_notes'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .toList(),
    );
  }

  Future<void> addInspectionNote({
    required int deviceId,
    required String note,
    required String resolutionStatus,
  }) async {
    await client.post(
      '/control-center/remote-support/devices/$deviceId/notes',
      body: {
        'note': note.trim(),
        'resolution_status': resolutionStatus,
      },
    );
  }
}
