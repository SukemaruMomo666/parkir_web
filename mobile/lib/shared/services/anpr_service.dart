import '../../core/network/api_client.dart';
import '../models/models.dart';

class AnprService {
  final ApiClient client;
  const AnprService(this.client);

  Future<List<AnprRecognitionModel>> listRecognitions({
    String? reviewStatus,
    String? plate,
  }) async {
    final res = await client.get(
      '/anpr/recognitions',
      query: {
        'review_status': reviewStatus,
        'plate': plate,
        'per_page': 30,
      },
    );
    final rows = res['data'] as List<dynamic>? ?? const [];
    return rows
        .whereType<Map<String, dynamic>>()
        .map(AnprRecognitionModel.fromJson)
        .toList();
  }

  Future<AnprRecognitionModel> reviewRecognition({
    required int id,
    required String action,
    String? correctedPlate,
    required String reviewNotes,
  }) async {
    final res = await client.post(
      '/anpr/recognitions/$id/review',
      body: {
        'action': action,
        if (correctedPlate != null && correctedPlate.trim().isNotEmpty)
          'corrected_plate': correctedPlate.trim(),
        'review_notes': reviewNotes.trim(),
      },
    );
    final data = res['data'] as Map<String, dynamic>;
    return AnprRecognitionModel.fromJson(
      data['recognition'] as Map<String, dynamic>,
    );
  }
}
