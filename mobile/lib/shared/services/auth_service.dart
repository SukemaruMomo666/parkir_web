import '../../core/network/api_client.dart';
import '../models/models.dart';

class AuthService {
  final ApiClient client;
  const AuthService(this.client);

  Future<AuthUser> login(String identifier, String password) async {
    final res = await client.post(
      '/auth/login',
      skipAuth: true,
      body: {
        'login': identifier.trim(),
        'password': password,
        'client_type': 'flutter',
        'token_name': 'nusapark-mobile',
        'device_name': 'NusaPark Mobile App',
      },
    );

    final data = res['data'] as Map<String, dynamic>;
    final token = (data['token'] as String?) ?? '';
    await client.tokenStorage.saveToken(token);
    return AuthUser.fromJson(data['user'] as Map<String, dynamic>);
  }

  Future<AuthUser> fetchProfile() async {
    final res = await client.get('/auth/me');
    final data = res['data'] as Map<String, dynamic>;
    return AuthUser.fromJson(data['user'] as Map<String, dynamic>);
  }

  Future<String> requestPasswordReset(String email) async {
    final res = await client.post(
      '/auth/forgot-password',
      skipAuth: true,
      body: {'email': email.trim()},
    );
    return (res['message'] as String?) ??
        'Jika email terdaftar, tautan reset password telah dikirim.';
  }

  Future<void> logout() async {
    try {
      await client.post('/auth/logout', body: const {});
    } finally {
      await client.tokenStorage.clearToken();
    }
  }
}
