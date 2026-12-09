import 'package:flutter/foundation.dart';

import '../../core/network/api_client.dart';
import '../../shared/models/models.dart';
import '../../shared/services/auth_service.dart';

class AuthProvider extends ChangeNotifier {
  final ApiClient apiClient;
  final AuthService authService;

  AuthUser? _user;
  bool _initializing = true;
  bool _isOffline = false;
  String? _sessionNotice;

  AuthProvider({
    required this.apiClient,
    required this.authService,
  }) {
    apiClient.onUnauthorized = _handleTokenExpired;
    apiClient.onConnectivityChanged = (online) {
      if (_isOffline != !online) {
        _isOffline = !online;
        notifyListeners();
      }
    };
  }

  AuthUser? get user => _user;
  bool get initializing => _initializing;
  bool get isAuthenticated => _user != null;
  bool get isOffline => _isOffline;
  String? get sessionNotice => _sessionNotice;

  void _handleTokenExpired() {
    _user = null;
    _sessionNotice = 'Sesi berakhir atau token kedaluwarsa. Silakan login kembali.';
    notifyListeners();
  }

  void clearSessionNotice() {
    _sessionNotice = null;
    notifyListeners();
  }

  Future<void> bootstrap({Duration minSplash = Duration.zero}) async {
    _initializing = true;
    notifyListeners();
    final started = DateTime.now();
    try {
      final token = await apiClient.tokenStorage.loadToken();
      if (token != null && token.isNotEmpty) {
        _user = await authService.fetchProfile();
        _isOffline = false;
      }
    } on ApiException catch (e) {
      if (e.isOffline) {
        _isOffline = true;
      }
    } finally {
      final elapsed = DateTime.now().difference(started);
      if (elapsed < minSplash) {
        await Future<void>.delayed(minSplash - elapsed);
      }
      _initializing = false;
      notifyListeners();
    }
  }

  Future<void> login(String identifier, String password) async {
    _sessionNotice = null;
    final loggedIn = await authService.login(identifier, password);
    _user = loggedIn;
    _isOffline = false;
    notifyListeners();
  }

  Future<void> logout() async {
    try {
      await authService.logout();
    } finally {
      _user = null;
      _sessionNotice = null;
      notifyListeners();
    }
  }
}
