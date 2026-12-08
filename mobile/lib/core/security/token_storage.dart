import 'package:flutter_secure_storage/flutter_secure_storage.dart';

abstract class TokenStorage {
  Future<void> saveToken(String token);
  Future<String?> loadToken();
  Future<void> clearToken();
  String get backendLabel;
}

/// Encrypted Android Keystore / Keychain token storage.
class SecureTokenStorage implements TokenStorage {
  static const String _tokenKey = 'nusapark_mobile_bearer_token';
  final FlutterSecureStorage _storage;

  SecureTokenStorage([FlutterSecureStorage? storage])
      : _storage = storage ??
            const FlutterSecureStorage(
              aOptions: AndroidOptions(encryptedSharedPreferences: true),
            );

  @override
  Future<void> saveToken(String token) async {
    final clean = token.trim();
    if (clean.isEmpty) {
      throw ArgumentError('Token tidak boleh kosong.');
    }
    await _storage.write(key: _tokenKey, value: clean);
  }

  @override
  Future<String?> loadToken() => _storage.read(key: _tokenKey);

  @override
  Future<void> clearToken() => _storage.delete(key: _tokenKey);

  @override
  String get backendLabel => 'Flutter Secure Storage (Encrypted)';
}

/// Volatile memory storage used cleanly inside isolated widget/unit tests.
class InMemoryTokenStorage implements TokenStorage {
  String? _token;

  @override
  Future<void> saveToken(String token) async {
    _token = token.trim();
  }

  @override
  Future<String?> loadToken() async => _token;

  @override
  Future<void> clearToken() async {
    _token = null;
  }

  @override
  String get backendLabel => 'Volatile Memory Storage (Test)';
}
