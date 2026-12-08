import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;

import '../config/app_config.dart';
import '../security/token_storage.dart';

class ApiException implements Exception {
  final String message;
  final int statusCode;
  final String? errorCode;
  final bool isOffline;
  final bool isUnauthorized;
  final Map<String, List<String>>? validationErrors;

  const ApiException(
    this.message, {
    this.statusCode = 0,
    this.errorCode,
    this.isOffline = false,
    this.isUnauthorized = false,
    this.validationErrors,
  });

  @override
  String toString() => message;
}

class ApiResponse<T> {
  final T data;
  final String? message;
  final Map<String, dynamic> meta;

  const ApiResponse({
    required this.data,
    this.message,
    this.meta = const {},
  });
}

class ApiClient {
  final http.Client _httpClient;
  final TokenStorage tokenStorage;
  AppConfig _config;
  VoidCallback? onUnauthorized;
  void Function(bool online)? onConnectivityChanged;

  ApiClient({
    required this.tokenStorage,
    AppConfig? config,
    http.Client? httpClient,
    this.onUnauthorized,
    this.onConnectivityChanged,
  })  : _config = config ?? const AppConfig(),
        _httpClient = httpClient ?? http.Client();

  AppConfig get config => _config;

  void updateConfig(AppConfig next) {
    _config = next;
  }

  Future<Map<String, String>> authorizedHeaders({bool jsonBody = false}) async {
    final headers = <String, String>{
      'Accept': 'application/json',
    };
    if (jsonBody) {
      headers['Content-Type'] = 'application/json';
    }
    final token = await tokenStorage.loadToken();
    if (token != null && token.isNotEmpty) {
      headers['Authorization'] = 'Bearer $token';
    }
    return headers;
  }

  Future<Map<String, dynamic>> get(
    String path, {
    Map<String, dynamic>? query,
  }) {
    return _request('GET', path, query: query);
  }

  Future<Map<String, dynamic>> post(
    String path, {
    Map<String, dynamic>? body,
    bool skipAuth = false,
  }) {
    return _request('POST', path, body: body, skipAuth: skipAuth);
  }

  Future<Map<String, dynamic>> put(
    String path, {
    Map<String, dynamic>? body,
  }) {
    return _request('PUT', path, body: body);
  }

  Future<Map<String, dynamic>> patch(
    String path, {
    Map<String, dynamic>? body,
  }) {
    return _request('PATCH', path, body: body);
  }

  Future<Map<String, dynamic>> delete(String path) {
    return _request('DELETE', path);
  }

  Uri buildUri(String path, [Map<String, dynamic>? query]) {
    final normalizedPath = path.startsWith('/') ? path : '/$path';
    final base = Uri.parse('${_config.activeApiBaseUrl}$normalizedPath');
    if (query == null || query.isEmpty) return base;

    final filtered = <String, String>{};
    query.forEach((key, value) {
      if (value != null && value.toString().isNotEmpty && value.toString() != 'all') {
        filtered[key] = value.toString();
      }
    });
    return base.replace(queryParameters: filtered.isEmpty ? null : filtered);
  }

  Future<Map<String, dynamic>> _request(
    String method,
    String path, {
    Map<String, dynamic>? query,
    Map<String, dynamic>? body,
    bool skipAuth = false,
    int retryAttempt = 0,
  }) async {
    if (!_config.isSecureProductionUrl) {
      throw const ApiException(
        'Konfigurasi tidak aman: Production API URL wajib menggunakan HTTPS.',
      );
    }

    final uri = buildUri(path, query);
    final headers = <String, String>{'Accept': 'application/json'};
    if (body != null) {
      headers['Content-Type'] = 'application/json';
    }
    if (!skipAuth) {
      final token = await tokenStorage.loadToken();
      if (token != null && token.isNotEmpty) {
        headers['Authorization'] = 'Bearer $token';
      }
    }

    try {
      late http.Response response;
      final encoded = body != null ? jsonEncode(body) : null;

      switch (method) {
        case 'GET':
          response = await _httpClient.get(uri, headers: headers).timeout(_config.timeout);
          break;
        case 'POST':
          response = await _httpClient.post(uri, headers: headers, body: encoded).timeout(_config.timeout);
          break;
        case 'PUT':
          response = await _httpClient.put(uri, headers: headers, body: encoded).timeout(_config.timeout);
          break;
        case 'PATCH':
          response = await _httpClient.patch(uri, headers: headers, body: encoded).timeout(_config.timeout);
          break;
        case 'DELETE':
          response = await _httpClient.delete(uri, headers: headers).timeout(_config.timeout);
          break;
        default:
          throw ApiException('HTTP method tidak didukung: $method');
      }

      onConnectivityChanged?.call(true);

      Map<String, dynamic> decoded = {};
      if (response.body.isNotEmpty) {
        final raw = jsonDecode(response.body);
        if (raw is Map<String, dynamic>) {
          decoded = raw;
        }
      }

      if (response.statusCode == 401 && !skipAuth) {
        await tokenStorage.clearToken();
        onUnauthorized?.call();
        throw ApiException(
          (decoded['message'] as String?) ?? 'Sesi berakhir atau token kedaluwarsa.',
          statusCode: 401,
          isUnauthorized: true,
        );
      }

      if (response.statusCode < 200 || response.statusCode >= 300) {
        Map<String, List<String>>? errors;
        if (decoded['errors'] is Map) {
          errors = (decoded['errors'] as Map).map(
            (k, v) => MapEntry(
              k.toString(),
              (v is List) ? v.map((e) => e.toString()).toList() : [v.toString()],
            ),
          );
        }
        throw ApiException(
          (decoded['message'] as String?) ?? 'Permintaan gagal (HTTP ${response.statusCode}).',
          statusCode: response.statusCode,
          errorCode: decoded['error_code'] as String?,
          validationErrors: errors,
        );
      }

      return decoded;
    } on ApiException {
      rethrow;
    } on TimeoutException {
      if (method == 'GET' && retryAttempt < 1) {
        return _request(method, path, query: query, skipAuth: skipAuth, retryAttempt: retryAttempt + 1);
      }
      onConnectivityChanged?.call(false);
      throw const ApiException(
        'Koneksi ke server Laravel melebihi batas waktu.',
        isOffline: true,
      );
    } on SocketException {
      if (method == 'GET' && retryAttempt < 1) {
        return _request(method, path, query: query, skipAuth: skipAuth, retryAttempt: retryAttempt + 1);
      }
      onConnectivityChanged?.call(false);
      throw const ApiException(
        'Perangkat offline atau server tidak dapat dijangkau.',
        isOffline: true,
      );
    } on http.ClientException {
      if (method == 'GET' && retryAttempt < 1) {
        return _request(method, path, query: query, skipAuth: skipAuth, retryAttempt: retryAttempt + 1);
      }
      onConnectivityChanged?.call(false);
      throw const ApiException(
        'Gangguan jaringan saat menghubungi server NusaPark.',
        isOffline: true,
      );
    } catch (_) {
      throw const ApiException('Terjadi kesalahan memproses respons dari server.');
    }
  }
}
