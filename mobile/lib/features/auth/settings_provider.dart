import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../core/config/app_config.dart';

class SettingsProvider extends ChangeNotifier {
  static const _envKey = 'np_mob_env';
  static const _devUrlKey = 'np_mob_dev_url';
  static const _prodUrlKey = 'np_mob_prod_url';
  static const _darkKey = 'np_mob_dark_mode';

  AppConfig _config = const AppConfig();
  bool _isDarkMode = false;

  AppConfig get config => _config;
  bool get isDarkMode => _isDarkMode;
  ThemeMode get themeMode => _isDarkMode ? ThemeMode.dark : ThemeMode.light;

  Future<void> loadFromPrefs() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final env = prefs.getString(_envKey) == 'production'
          ? AppEnvironment.production
          : AppEnvironment.development;
      final devUrl = prefs.getString(_devUrlKey) ?? _config.devApiBaseUrl;
      final prodUrl = prefs.getString(_prodUrlKey) ?? _config.prodApiBaseUrl;
      _isDarkMode = prefs.getBool(_darkKey) ?? false;
      _config = _config.copyWith(
        environment: env,
        devApiBaseUrl: devUrl,
        prodApiBaseUrl: prodUrl,
      );
      notifyListeners();
    } catch (_) {
      // Non-fatal in test/restricted environments
    }
  }

  Future<void> setEnvironment(AppEnvironment env) async {
    _config = _config.copyWith(environment: env);
    notifyListeners();
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(_envKey, env.name);
    } catch (_) {}
  }

  Future<void> setApiUrls({required String devUrl, required String prodUrl}) async {
    _config = _config.copyWith(
      devApiBaseUrl: devUrl.trim(),
      prodApiBaseUrl: prodUrl.trim(),
    );
    notifyListeners();
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(_devUrlKey, devUrl.trim());
      await prefs.setString(_prodUrlKey, prodUrl.trim());
    } catch (_) {}
  }

  Future<void> toggleTheme(bool dark) async {
    _isDarkMode = dark;
    notifyListeners();
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setBool(_darkKey, dark);
    } catch (_) {}
  }
}
