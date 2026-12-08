enum AppEnvironment { development, production }

class AppConfig {
  final AppEnvironment environment;
  final String devApiBaseUrl;
  final String prodApiBaseUrl;
  final Duration timeout;
  final int pollingIntervalSeconds;

  const AppConfig({
    this.environment = AppEnvironment.development,
    this.devApiBaseUrl = 'http://10.0.2.2:8000/api/v1',
    this.prodApiBaseUrl = 'https://api.nusapark.id/api/v1',
    this.timeout = const Duration(seconds: 12),
    this.pollingIntervalSeconds = 15,
  });

  String get activeApiBaseUrl {
    final raw = environment == AppEnvironment.production
        ? prodApiBaseUrl
        : devApiBaseUrl;
    return raw.replaceAll(RegExp(r'/+$'), '');
  }

  /// Production builds MUST communicate over HTTPS only.
  bool get isSecureProductionUrl {
    if (environment != AppEnvironment.production) return true;
    final uri = Uri.tryParse(prodApiBaseUrl);
    return uri != null && uri.scheme.toLowerCase() == 'https';
  }

  AppConfig copyWith({
    AppEnvironment? environment,
    String? devApiBaseUrl,
    String? prodApiBaseUrl,
    Duration? timeout,
    int? pollingIntervalSeconds,
  }) {
    return AppConfig(
      environment: environment ?? this.environment,
      devApiBaseUrl: devApiBaseUrl ?? this.devApiBaseUrl,
      prodApiBaseUrl: prodApiBaseUrl ?? this.prodApiBaseUrl,
      timeout: timeout ?? this.timeout,
      pollingIntervalSeconds: pollingIntervalSeconds ?? this.pollingIntervalSeconds,
    );
  }
}
